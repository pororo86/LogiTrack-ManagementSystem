#!/usr/bin/env bash
# Rilis LogiTrack: rilis baru di releases/<waktu>, diperiksa, lalu dialihkan secara atomik ke "current".
# Jalankan sebagai pengguna deploy (bukan root):
#   REPO_URL=git@github.com:AKUN/logitrack.git APP_DOMAIN=logitrack.contoh.com bash deploy.sh
#   bash deploy.sh --check              # hanya memeriksa prasyarat
#   bash deploy.sh --ref=v1.0.0         # cabang atau tag tertentu (bawaan: main)
# Variabel: KEEP (jumlah rilis disimpan, bawaan 5), SKIP_SECURITY_GATE=1 (HANYA rilis pertama, sebelum admin dibuat).
#
# Migrasi basis data berjalan SEBELUM pengalihan, saat rilis lama masih melayani. Karena itu migrasi harus
# kompatibel dengan kode lama (tambah kolom dulu, hapus kolom di rilis berikutnya). Pemulihan kode tidak
# membatalkan migrasi.
set -Eeuo pipefail

APP_ROOT="${APP_ROOT:-/var/www/logitrack}"
REF="${REF:-main}"
KEEP="${KEEP:-5}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICE="${FPM_SERVICE:-php8.4-fpm}"
APP_DOMAIN="${APP_DOMAIN:-}"
SKIP_SECURITY_GATE="${SKIP_SECURITY_GATE:-0}"
CHECK_ONLY=0

for arg in "$@"; do
  case "$arg" in
    --check) CHECK_ONLY=1 ;;
    --ref=*) REF="${arg#--ref=}" ;;
    *)
      echo "Argumen tidak dikenal: $arg" >&2
      exit 2
      ;;
  esac
done

log() { printf '\n==> %s\n' "$*"; }
fail() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

# ---- prasyarat ----
[ "$(id -u)" -ne 0 ] || fail "Jangan jalankan sebagai root. Jangan jalankan sebagai root: pakai pengguna deploy."
for cmd in git composer curl flock; do
  command -v "$cmd" >/dev/null 2>&1 || fail "Perintah '$cmd' tidak ada."
done
[ -x "$PHP_BIN" ] || fail "PHP tidak ditemukan di $PHP_BIN."
[ -d "$APP_ROOT/releases" ] || fail "$APP_ROOT/releases tidak ada. Jalankan provision.sh dulu."
[ -f "$APP_ROOT/shared/.env" ] || fail "$APP_ROOT/shared/.env belum ada. Buat dengan make-env.sh."
sudo -n -u www-data "$PHP_BIN" -v >/dev/null 2>&1 || fail "sudo -u www-data php tidak diizinkan (periksa /etc/sudoers.d/logitrack-deploy)."
AVAIL_KB="$(df --output=avail "$APP_ROOT" | tail -n1 | tr -d ' ')"
[ "${AVAIL_KB:-0}" -ge 1048576 ] || fail "Ruang disk kurang dari 1 GB."

if [ "$CHECK_ONLY" -eq 1 ]; then
  echo "Prasyarat terpenuhi."
  exit 0
fi

: "${REPO_URL:?Isi REPO_URL, mis. REPO_URL=git@github.com:AKUN/logitrack.git}"
case "$KEEP" in '' | *[!0-9]*) fail "KEEP harus angka." ;; esac
[ "$KEEP" -ge 2 ] || fail "KEEP minimal 2 (rilis aktif dan sebelumnya untuk pemulihan)."

# ---- satu deploy sekali jalan ----
exec 9>"$APP_ROOT/.deploy.lock"
flock -n 9 || fail "Deploy lain sedang berjalan."

RELEASE_ID="$(date -u +%Y%m%d-%H%M%S)"
RELEASE_DIR="$APP_ROOT/releases/$RELEASE_ID"
PREVIOUS="$(readlink -e "$APP_ROOT/current" 2>/dev/null || true)"
SWITCHED=0

case "$RELEASE_DIR" in
  "$APP_ROOT"/releases/*) ;;
  *) fail "Jalur rilis tidak valid." ;;
esac

cleanup_failed() {
  local code=$?
  if [ "$SWITCHED" -eq 0 ] && [ -d "$RELEASE_DIR" ]; then
    rm -rf "${RELEASE_DIR:?}"
    echo "Rilis yang gagal dibuang. Rilis aktif tidak berubah." >&2
  fi
  exit "$code"
}
trap cleanup_failed ERR

artisan() { sudo -n -u www-data "$PHP_BIN" "$RELEASE_DIR/artisan" "$@"; }

# ---- kode dan dependensi ----
log "Mengambil kode ($REF)"
git clone --quiet --depth 1 --branch "$REF" "$REPO_URL" "$RELEASE_DIR"
REVISION="$(git -C "$RELEASE_DIR" rev-parse --short HEAD)"
rm -rf "${RELEASE_DIR:?}/.git"
echo "$REVISION" >"$RELEASE_DIR/REVISION"

ln -sfn "$APP_ROOT/shared/.env" "$RELEASE_DIR/.env"
rm -rf "${RELEASE_DIR:?}/storage"
ln -sfn "$APP_ROOT/shared/storage" "$RELEASE_DIR/storage"

log "Memasang dependensi"
(cd "$RELEASE_DIR" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress)

chgrp -R www-data "$RELEASE_DIR/bootstrap/cache"
chmod -R ug+rwX "$RELEASE_DIR/bootstrap/cache"
find "$RELEASE_DIR/bootstrap/cache" -type d -exec chmod g+s {} +


# ---- pemeriksaan dan migrasi basis data ----
log "Pemeriksaan Redis"
artisan logitrack:redis-check

log "Migrasi basis data"
artisan migrate --force

log "Pemeriksaan storage"
artisan logitrack:storage-check

if [ "$SKIP_SECURITY_GATE" = "1" ]; then
  echo "PERINGATAN: pemeriksaan keamanan dilewati (hanya untuk rilis pertama)."
else
  log "Pemeriksaan keamanan"
  artisan logitrack:security-check
fi


log "Menyiapkan cache"
COMMANDS="$(artisan list --raw)"

# Aset Filament sudah dipublikasikan oleh composer install melalui filament:upgrade.
# Jangan publikasikan ulang sebagai www-data karena direktori public tidak writable.
artisan optimize

if grep -q '^filament:optimize' <<<"$COMMANDS"; then
  artisan filament:optimize
fi

# ---- pengalihan atomik ----
log "Mengalihkan ke rilis baru"
ln -sfn "$RELEASE_DIR" "$APP_ROOT/current.new"
mv -Tf "$APP_ROOT/current.new" "$APP_ROOT/current"
SWITCHED=1

reload_services() {
  sudo -n systemctl reload "$FPM_SERVICE"
  sudo -n -u www-data "$PHP_BIN" "$APP_ROOT/current/artisan" queue:restart
  sudo -n -u www-data "$PHP_BIN" "$APP_ROOT/current/artisan" reverb:restart
  sudo -n supervisorctl reread >/dev/null
  sudo -n supervisorctl update >/dev/null
  sudo -n supervisorctl start 'logitrack:*' >/dev/null 2>&1 || true
}
reload_services

# ---- uji asap, dengan pemulihan otomatis ----
if [ -n "$APP_DOMAIN" ]; then
  log "Uji asap ($APP_DOMAIN)"
  OK=0
  for _attempt in 1 2 3 4 5; do
    if curl -fsSk --max-time 10 --resolve "$APP_DOMAIN:443:127.0.0.1" "https://$APP_DOMAIN/up" >/dev/null; then
      OK=1
      break
    fi
    sleep 3
  done
  if [ "$OK" -ne 1 ]; then
    echo "Uji asap gagal." >&2
    if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ]; then
      echo "Mengembalikan ke rilis sebelumnya: $PREVIOUS" >&2
      ln -sfn "$PREVIOUS" "$APP_ROOT/current.new"
      mv -Tf "$APP_ROOT/current.new" "$APP_ROOT/current"
      reload_services || true
    fi
    fail "Deploy dibatalkan. Periksa: journalctl -u $FPM_SERVICE dan $APP_ROOT/shared/storage/logs"
  fi
else
  echo "APP_DOMAIN kosong: uji asap dilewati."
fi

# ---- bersih-bersih ----
log "Membersihkan rilis lama"
mapfile -t RELEASES < <(find "$APP_ROOT/releases" -mindepth 1 -maxdepth 1 -type d | sort)
COUNT="${#RELEASES[@]}"
ACTIVE="$(readlink -e "$APP_ROOT/current")"
if [ "$COUNT" -gt "$KEEP" ]; then
  for old in "${RELEASES[@]:0:$((COUNT - KEEP))}"; do
    [ "$old" = "$ACTIVE" ] && continue
    [ "$old" = "$PREVIOUS" ] && continue
    case "$old" in
      "$APP_ROOT"/releases/*) rm -rf "${old:?}" ;;
    esac
  done
fi

echo
echo "Selesai. Rilis $RELEASE_ID (revisi $REVISION) aktif."
