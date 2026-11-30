#!/usr/bin/env bash
# Mengembalikan "current" ke rilis sebelumnya. Jalankan sebagai pengguna deploy.
#   bash rollback.sh           # meminta konfirmasi
#   bash rollback.sh --yes
# Migrasi basis data TIDAK dibatalkan. Itu sebabnya migrasi harus kompatibel dengan kode lama.
set -Eeuo pipefail

APP_ROOT="${APP_ROOT:-/var/www/logitrack}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICE="${FPM_SERVICE:-php8.4-fpm}"
ASSUME_YES=0
[ "${1:-}" = "--yes" ] && ASSUME_YES=1

fail() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -ne 0 ] || fail "Jangan jalankan sebagai root."
CURRENT="$(readlink -e "$APP_ROOT/current" 2>/dev/null || true)"
[ -n "$CURRENT" ] || fail "Belum ada rilis aktif."

mapfile -t RELEASES < <(find "$APP_ROOT/releases" -mindepth 1 -maxdepth 1 -type d | sort)
TARGET=""
for dir in "${RELEASES[@]}"; do
  [ "$dir" = "$CURRENT" ] && break
  TARGET="$dir"
done
[ -n "$TARGET" ] || fail "Tidak ada rilis sebelum $CURRENT."

echo "Rilis aktif       : $CURRENT"
echo "Akan dikembalikan : $TARGET"
echo "Migrasi basis data TIDAK dibatalkan."
if [ "$ASSUME_YES" -ne 1 ]; then
  read -r -p "Lanjutkan? (ketik ya) " answer
  [ "$answer" = "ya" ] || fail "Dibatalkan."
fi

ln -sfn "$TARGET" "$APP_ROOT/current.new"
mv -Tf "$APP_ROOT/current.new" "$APP_ROOT/current"

sudo -n systemctl reload "$FPM_SERVICE"
sudo -n -u www-data "$PHP_BIN" "$APP_ROOT/current/artisan" queue:restart
sudo -n -u www-data "$PHP_BIN" "$APP_ROOT/current/artisan" reverb:restart
sudo -n supervisorctl start 'logitrack:*' >/dev/null 2>&1 || true

echo "Selesai. Rilis aktif sekarang: $TARGET"
