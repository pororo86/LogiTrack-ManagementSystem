#!/usr/bin/env bash
# Pemeriksaan server (aman dijalankan kapan saja). Jalankan sebagai pengguna deploy.
#   APP_DOMAIN=logitrack.contoh.com bash smoke.sh
set -uo pipefail

APP_ROOT="${APP_ROOT:-/var/www/logitrack}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICE="${FPM_SERVICE:-php8.4-fpm}"
APP_DOMAIN="${APP_DOMAIN:-}"
FAILS=0

ok() { printf 'OK      %s\n' "$*"; }
bad() { printf 'GAGAL   %s\n' "$*"; FAILS=$((FAILS + 1)); }
artisan() { sudo -n -u www-data "$PHP_BIN" "$APP_ROOT/current/artisan" "$@"; }

echo "== Layanan"
for svc in nginx "$FPM_SERVICE" redis-server postgresql supervisor fail2ban; do
  if systemctl is-active --quiet "$svc"; then ok "$svc aktif"; else bad "$svc tidak aktif"; fi
done
if grep -q '^ENABLED=yes' /etc/ufw/ufw.conf 2>/dev/null; then ok "firewall (ufw) aktif"; else bad "firewall (ufw) tidak aktif"; fi

echo "== Proses latar belakang"
STATUS="$(sudo -n supervisorctl status 2>&1 || true)"
if grep -Eq 'logitrack:reverb +RUNNING' <<<"$STATUS"; then ok "Reverb berjalan"; else bad "Reverb tidak berjalan"; fi
if grep -Eq 'logitrack:worker_[0-9]+ +RUNNING' <<<"$STATUS"; then ok "worker antrean berjalan"; else bad "worker antrean tidak berjalan"; fi
if grep -Eq 'logitrack:reports +RUNNING' <<<"$STATUS"; then ok "worker laporan berjalan"; else bad "worker laporan tidak berjalan"; fi

echo "== Port tidak terbuka ke jaringan"
for port in 5432 6379 8080; do
  LISTEN="$(ss -ltnH "sport = :$port" 2>/dev/null || true)"
  if [ -z "$LISTEN" ]; then
    bad "port $port tidak mendengarkan (layanan mati?)"
  elif grep -Eq "(0\.0\.0\.0|\*|\[::\]):$port( |$)" <<<"$LISTEN"; then
    bad "port $port terbuka ke jaringan"
  else
    ok "port $port hanya di localhost"
  fi
done

echo "== Aplikasi"
OUT="$(mktemp)"
for cmd in logitrack:redis-check logitrack:storage-check logitrack:security-check logitrack:realtime-check; do
  if artisan "$cmd" >"$OUT" 2>&1; then
    ok "$cmd"
  else
    bad "$cmd"
    tail -n 5 "$OUT" | sed 's/^/        /'
  fi
done
rm -f "$OUT"

if [ -n "$APP_DOMAIN" ]; then
  echo "== HTTP ($APP_DOMAIN)"
  RESOLVE=(--resolve "$APP_DOMAIN:443:127.0.0.1" --resolve "$APP_DOMAIN:80:127.0.0.1")
  code() { curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "${RESOLVE[@]}" "$@"; }

  if [ "$(code "https://$APP_DOMAIN/up")" = "200" ]; then ok "/up menjawab 200"; else bad "/up tidak 200"; fi
  if [ "$(code "https://$APP_DOMAIN/admin/login")" = "200" ]; then ok "halaman login panel 200"; else bad "halaman login panel tidak 200"; fi
  if [ "$(code "http://$APP_DOMAIN/admin")" = "301" ]; then ok "HTTP dialihkan ke HTTPS"; else bad "HTTP tidak dialihkan (301)"; fi
  if [ "$(code "https://$APP_DOMAIN/vendor/pusher/pusher.min.js")" = "200" ]; then ok "pustaka WebSocket ada"; else bad "public/vendor/pusher/pusher.min.js tidak ada (periksa git ls-files public/vendor/pusher)"; fi

  HEADERS="$(curl -sk -I --max-time 10 "${RESOLVE[@]}" "https://$APP_DOMAIN/admin/login")"
  if grep -qi '^strict-transport-security:' <<<"$HEADERS"; then ok "HSTS dikirim"; else bad "HSTS tidak dikirim"; fi
  if grep -qi '^x-powered-by:' <<<"$HEADERS"; then bad "header X-Powered-By bocor"; else ok "X-Powered-By tersembunyi"; fi

  KEY="$(grep -E '^REVERB_APP_KEY=' "$APP_ROOT/shared/.env" | cut -d= -f2-)"
  WS="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 4 "${RESOLVE[@]}" \
    -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13' \
    -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' \
    "https://$APP_DOMAIN/app/$KEY?protocol=7&client=smoke&version=8.0.0" || true)"
  if [ "$WS" = "101" ]; then ok "WebSocket Reverb menjawab 101"; else bad "WebSocket tidak 101 (hasil: $WS)"; fi
else
  echo "APP_DOMAIN kosong: pemeriksaan HTTP dilewati."
fi

echo
if [ "$FAILS" -eq 0 ]; then
  echo "Semua pemeriksaan lulus."
  exit 0
fi
echo "$FAILS pemeriksaan gagal."
exit 1
