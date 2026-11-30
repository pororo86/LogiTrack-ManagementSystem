#!/usr/bin/env bash
# Membuat /var/www/logitrack/shared/.env dari .env.production.example dengan rahasia acak. Jalankan sebagai root.
#   sudo bash make-env.sh logitrack.contoh.com /root/.env.production.example
set -Eeuo pipefail

DOMAIN="${1:?Pemakaian: make-env.sh DOMAIN [BERKAS_CONTOH]}"
EXAMPLE="${2:-/root/.env.production.example}"
TARGET="/var/www/logitrack/shared/.env"
SECRETS_FILE="/root/logitrack-secrets.env"
DEPLOY_USER="${DEPLOY_USER:-deploy}"

die() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Jalankan sebagai root."
[[ "$DOMAIN" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]] || die "Domain tidak valid."
[ -f "$EXAMPLE" ] || die "Berkas contoh tidak ada: $EXAMPLE"
[ -f "$SECRETS_FILE" ] || die "Jalankan provision.sh dulu (rahasia belum dibuat)."
[ ! -e "$TARGET" ] || die "$TARGET sudah ada dan tidak ditimpa."

# shellcheck disable=SC1090
. "$SECRETS_FILE"

install -m 640 -o "$DEPLOY_USER" -g www-data /dev/null "$TARGET"
cat "$EXAMPLE" >"$TARGET"

set_var() { # set_var KUNCI NILAI: ganti baris KUNCI=..., atau tambahkan bila belum ada
  local key="$1" value="$2"
  if grep -q "^${key}=" "$TARGET"; then
    sed -i "s|^${key}=.*|${key}=${value}|" "$TARGET"
  else
    printf '%s=%s\n' "$key" "$value" >>"$TARGET"
  fi
}

sed -i "s|logitrack\.contoh\.com|${DOMAIN}|g" "$TARGET"
set_var APP_KEY "base64:$(openssl rand -base64 32)"
set_var DB_PASSWORD "$DB_PASSWORD"
set_var REDIS_PASSWORD "$REDIS_PASSWORD"
set_var REVERB_APP_ID "$(shuf -i 100000-999999 -n 1)"
set_var REVERB_APP_KEY "$(openssl rand -hex 10)"
set_var REVERB_APP_SECRET "$(openssl rand -hex 16)"

echo "Dibuat: $TARGET (pemilik $DEPLOY_USER:www-data, mode 640). Periksa isinya sebelum deploy."
