#!/usr/bin/env bash
# Mengaktifkan HTTPS (Let's Encrypt). Jalankan sebagai root SETELAH domain mengarah ke IP server
# dan port 80 dan 443 terbuka (termasuk di firewall milik penyedia VPS).
#   sudo bash enable-https.sh logitrack.contoh.com admin@contoh.com
set -Eeuo pipefail

DOMAIN="${1:?Pemakaian: enable-https.sh DOMAIN EMAIL}"
EMAIL="${2:?Pemakaian: enable-https.sh DOMAIN EMAIL}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SITE="/etc/nginx/sites-available/logitrack"
ENABLED="/etc/nginx/sites-enabled/logitrack"

die() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Jalankan sebagai root."
[[ "$DOMAIN" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]] || die "Domain tidak valid."
[ -f "$HERE/nginx/logitrack.conf" ] || die "deploy/nginx/logitrack.conf tidak ditemukan di $HERE."

install -d /var/www/certbot

# 1) Situs sementara tanpa TLS, hanya untuk pembuktian kepemilikan domain.
rm -f "$ENABLED"
cat >"$ENABLED" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    location /.well-known/acme-challenge/ { root /var/www/certbot; }
    location / { return 404; }
}
EOF
nginx -t
systemctl reload nginx

# 2) Sertifikat.
if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  certbot certonly --webroot -w /var/www/certbot -d "$DOMAIN" -m "$EMAIL" --agree-tos --no-eff-email --non-interactive
fi

# 3) Situs lengkap.
sed "s/logitrack\.contoh\.com/$DOMAIN/g" "$HERE/nginx/logitrack.conf" >"$SITE"
rm -f "$ENABLED"
ln -s "$SITE" "$ENABLED"
nginx -t
systemctl reload nginx

# 4) Pembaruan sertifikat otomatis (timer bawaan certbot) memuat ulang Nginx.
install -d /etc/letsencrypt/renewal-hooks/deploy
printf '#!/bin/sh\nsystemctl reload nginx\n' >/etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
chmod 755 /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
certbot renew --dry-run

echo "HTTPS aktif untuk $DOMAIN."
