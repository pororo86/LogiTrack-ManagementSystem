#!/usr/bin/env bash
# Menyiapkan server Ubuntu 24.04 untuk LogiTrack. Jalankan SEKALI sebagai root; aman diulang.
#   sudo PROFILE=standard bash provision.sh     # server 4 GB
#   sudo PROFILE=small    bash provision.sh     # server 2 GB (proses lebih sedikit, swap 2 GB)
# Opsional: DEPLOY_USER=deploy, HARDEN_SSH=1 (matikan login sandi dan root; aktifkan HANYA setelah login
# sebagai pengguna deploy terbukti berhasil).
set -Eeuo pipefail

PROFILE="${PROFILE:-standard}"
DEPLOY_USER="${DEPLOY_USER:-deploy}"
HARDEN_SSH="${HARDEN_SSH:-0}"
PHP_VER="8.4"
APP_ROOT="/var/www/logitrack"
PHOTO_ROOT="/var/lib/logitrack/shared"
SECRETS_FILE="/root/logitrack-secrets.env"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

log() { printf '\n==> %s\n' "$*"; }
die() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Jalankan sebagai root (sudo)."
. /etc/os-release
{ [ "${ID:-}" = "ubuntu" ] && [ "${VERSION_ID:-}" = "24.04" ]; } || die "Skrip ini untuk Ubuntu 24.04 (terdeteksi: ${PRETTY_NAME:-?})."
case "$PROFILE" in small | standard) ;; *) die "PROFILE harus small atau standard." ;; esac
for f in nginx/logitrack.conf php-fpm/logitrack-a.conf php-fpm/logitrack-b.conf supervisor/logitrack.conf \
  cron/logitrack redis/logitrack-redis.conf "postgres/logitrack-$PROFILE.conf"; do
  [ -f "$HERE/$f" ] || die "Berkas $HERE/$f tidak ditemukan. Salin seluruh folder deploy/ ke server."
done

log "Paket dasar"
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y software-properties-common ca-certificates curl git unzip acl openssl ufw fail2ban \
  unattended-upgrades supervisor nginx redis-server postgresql postgresql-contrib certbot
add-apt-repository -y ppa:ondrej/php
apt-get update -y
apt-get install -y "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-pgsql" "php${PHP_VER}-redis" \
  "php${PHP_VER}-mbstring" "php${PHP_VER}-xml" "php${PHP_VER}-curl" "php${PHP_VER}-zip" "php${PHP_VER}-gd" \
  "php${PHP_VER}-bcmath" "php${PHP_VER}-intl" "php${PHP_VER}-opcache"

if ! command -v composer >/dev/null 2>&1; then
  log "Composer"
  EXPECTED_SIG="$(curl -fsSL https://composer.github.io/installer.sig)"
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  ACTUAL_SIG="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
  [ "$EXPECTED_SIG" = "$ACTUAL_SIG" ] || die "Tanda tangan installer Composer tidak cocok."
  php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi

log "Rahasia (disimpan di $SECRETS_FILE, hanya root)"
if [ ! -f "$SECRETS_FILE" ]; then
  (
    umask 077
    {
      echo "DB_PASSWORD=$(openssl rand -hex 24)"
      echo "REDIS_PASSWORD=$(openssl rand -hex 24)"
    } >"$SECRETS_FILE"
  )
fi
chmod 600 "$SECRETS_FILE"
# shellcheck disable=SC1090
. "$SECRETS_FILE"

if [ "$PROFILE" = "small" ] && ! swapon --show | grep -q .; then
  log "Swap 2 GB"
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile >/dev/null
  swapon /swapfile
  grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
fi

log "Pengguna $DEPLOY_USER"
id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
usermod -aG www-data "$DEPLOY_USER"
install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"
if [ -s /root/.ssh/authorized_keys ] && [ ! -s "/home/$DEPLOY_USER/.ssh/authorized_keys" ]; then
  install -m 600 -o "$DEPLOY_USER" -g "$DEPLOY_USER" /root/.ssh/authorized_keys "/home/$DEPLOY_USER/.ssh/authorized_keys"
fi

SUDOERS_TMP="$(mktemp)"
cat >"$SUDOERS_TMP" <<EOF
$DEPLOY_USER ALL=(www-data) NOPASSWD: /usr/bin/php
$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php${PHP_VER}-fpm, /usr/bin/systemctl reload nginx, /usr/bin/supervisorctl reread, /usr/bin/supervisorctl update, /usr/bin/supervisorctl status, /usr/bin/supervisorctl start logitrack\:*, /usr/bin/supervisorctl restart logitrack\:*
EOF
visudo -cf "$SUDOERS_TMP" >/dev/null || die "Aturan sudo tidak valid."
install -m 440 "$SUDOERS_TMP" /etc/sudoers.d/logitrack-deploy
rm -f "$SUDOERS_TMP"

log "Folder aplikasi"
install -d -m 2750 -o "$DEPLOY_USER" -g www-data "$APP_ROOT" "$APP_ROOT/releases"
install -d -m 2775 -o www-data -g www-data "$APP_ROOT/shared" "$APP_ROOT/shared/storage"
for d in app app/private framework framework/cache framework/cache/data framework/sessions framework/views logs; do
  install -d -m 2775 -o www-data -g www-data "$APP_ROOT/shared/storage/$d"
done
install -d -m 750 -o www-data -g www-data /var/lib/logitrack "$PHOTO_ROOT"

log "PostgreSQL"
PGVER="$(ls /etc/postgresql | sort -V | tail -n1)"
[ -n "$PGVER" ] || die "PostgreSQL tidak terpasang."
install -m 644 "$HERE/postgres/logitrack-$PROFILE.conf" "/etc/postgresql/$PGVER/main/conf.d/90-logitrack.conf"
systemctl restart postgresql
sudo -u postgres psql -v ON_ERROR_STOP=1 <<SQL
\set pw '$DB_PASSWORD'
SELECT format('CREATE ROLE logitrack_app LOGIN PASSWORD %L', :'pw') WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'logitrack_app') \gexec
SELECT format('ALTER ROLE logitrack_app WITH LOGIN PASSWORD %L', :'pw') \gexec
SQL
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname = 'logitrack'" | grep -q 1 \
  || sudo -u postgres createdb -O logitrack_app logitrack
sudo -u postgres psql -v ON_ERROR_STOP=1 -c "REVOKE ALL ON DATABASE logitrack FROM PUBLIC; GRANT ALL ON DATABASE logitrack TO logitrack_app;"

log "Redis"
REDIS_MAX="256mb"
[ "$PROFILE" = "small" ] && REDIS_MAX="128mb"
sed -i '/^# >>> logitrack >>>$/,/^# <<< logitrack <<<$/d' /etc/redis/redis.conf
{
  echo "# >>> logitrack >>>"
  sed -e "s|__REDIS_PASSWORD__|$REDIS_PASSWORD|" -e "s|__REDIS_MAXMEMORY__|$REDIS_MAX|" "$HERE/redis/logitrack-redis.conf"
  echo "# <<< logitrack <<<"
} >>/etc/redis/redis.conf
systemctl restart redis-server
REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli ping | grep -q PONG || die "Redis tidak menjawab dengan kata sandi."

log "PHP-FPM (dua pool)"
install -m 644 "$HERE/php-fpm/logitrack-a.conf" "/etc/php/$PHP_VER/fpm/pool.d/logitrack-a.conf"
install -m 644 "$HERE/php-fpm/logitrack-b.conf" "/etc/php/$PHP_VER/fpm/pool.d/logitrack-b.conf"
[ -f "/etc/php/$PHP_VER/fpm/pool.d/www.conf" ] && mv "/etc/php/$PHP_VER/fpm/pool.d/www.conf" "/etc/php/$PHP_VER/fpm/pool.d/www.conf.disabled"
if [ "$PROFILE" = "small" ]; then
  sed -i 's/^pm.max_children = 4/pm.max_children = 3/' "/etc/php/$PHP_VER/fpm/pool.d/logitrack-a.conf" "/etc/php/$PHP_VER/fpm/pool.d/logitrack-b.conf"
fi
cat >"/etc/php/$PHP_VER/fpm/conf.d/90-logitrack.ini" <<'EOF'
expose_php = Off
opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
realpath_cache_size = 4096K
realpath_cache_ttl = 600
EOF
"php-fpm${PHP_VER}" -t
systemctl enable --now "php${PHP_VER}-fpm"
systemctl restart "php${PHP_VER}-fpm"

log "Nginx (situs belum diaktifkan sebelum ada sertifikat: lihat enable-https.sh)"
rm -f /etc/nginx/sites-enabled/default
install -m 644 "$HERE/nginx/logitrack.conf" /etc/nginx/sites-available/logitrack
install -d /var/www/certbot
nginx -t
systemctl enable --now nginx

log "Supervisor dan penjadwal"
WORKER_PROCS=2
[ "$PROFILE" = "small" ] && WORKER_PROCS=1
sed "s|__WORKER_PROCS__|$WORKER_PROCS|" "$HERE/supervisor/logitrack.conf" >/etc/supervisor/conf.d/logitrack.conf
chmod 644 /etc/supervisor/conf.d/logitrack.conf
install -m 644 "$HERE/cron/logitrack" /etc/cron.d/logitrack
systemctl enable --now supervisor
supervisorctl reread >/dev/null || true
supervisorctl update >/dev/null || true

log "Firewall dan perlindungan"
SSH_PORT="$(sshd -T 2>/dev/null | awk '/^port /{print $2; exit}')"
SSH_PORT="${SSH_PORT:-22}"
ufw default deny incoming
ufw default allow outgoing
ufw allow "${SSH_PORT}/tcp"
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
cat >/etc/fail2ban/jail.d/logitrack.local <<EOF
[sshd]
enabled = true
port = $SSH_PORT
maxretry = 5
findtime = 10m
bantime = 1h
EOF
systemctl enable --now fail2ban
systemctl restart fail2ban
dpkg-reconfigure -f noninteractive unattended-upgrades
timedatectl set-ntp true || true

if [ "$HARDEN_SSH" = "1" ]; then
  log "Mengeraskan SSH"
  [ -s "/home/$DEPLOY_USER/.ssh/authorized_keys" ] || die "Pengguna $DEPLOY_USER belum punya kunci SSH: Anda akan terkunci."
  cat >/etc/ssh/sshd_config.d/00-logitrack.conf <<'EOF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
EOF
  sshd -t || die "Konfigurasi SSH tidak valid. Hapus /etc/ssh/sshd_config.d/00-logitrack.conf lalu periksa."
  systemctl reload ssh
  echo "SSH dikeraskan. JANGAN tutup sesi ini sebelum membuka sesi baru: ssh $DEPLOY_USER@IP-SERVER"
else
  echo "SSH belum dikeraskan. Setelah 'ssh $DEPLOY_USER@IP-SERVER' terbukti berhasil, ulangi dengan HARDEN_SSH=1."
fi

cat <<EOF

SELESAI. Langkah berikutnya:
  1. Rahasia ada di $SECRETS_FILE (jangan dibagikan).
  2. Pastikan 'ssh $DEPLOY_USER@IP-SERVER' berhasil dari komputer Anda.
  3. Setelah domain mengarah ke server: bash make-env.sh DOMAIN, lalu enable-https.sh DOMAIN EMAIL.
  4. Deploy pertama: lihat deploy.sh.
EOF
