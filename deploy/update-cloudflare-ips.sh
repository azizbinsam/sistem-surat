#!/usr/bin/env bash
#
# update-cloudflare-ips.sh — dijalankan di server sebagai root.
#
# Kenapa perlu: karena domain lewat Cloudflare, di mata server semua pengunjung tampak berasal dari IP
# Cloudflare. Akibatnya batas percobaan login (throttle) dan catatan IP jadi salah. Skrip ini membuat
# Nginx mempercayai header CF-Connecting-IP HANYA bila permintaan benar-benar datang dari IP Cloudflare.
# Daftar IP Cloudflare bisa berubah, jadi skrip ini dijalankan berkala lewat cron.

set -Eeuo pipefail

OUT="/etc/nginx/conf.d/cloudflare-realip.conf"
TMP="$(mktemp)"
trap 'rm -f "$TMP"' EXIT

{
    echo "# Dibuat otomatis oleh update-cloudflare-ips.sh — jangan diedit tangan."
    for daftar in ips-v4 ips-v6; do
        curl -fsS --max-time 30 "https://www.cloudflare.com/$daftar" \
            | grep -E '^[0-9a-fA-F:./]+$' \
            | sed 's/^/set_real_ip_from /; s/$/;/'
    done
    echo "real_ip_header CF-Connecting-IP;"
} > "$TMP"

# Jangan pasang berkas kosong/rusak kalau unduhan gagal.
[ "$(grep -c '^set_real_ip_from' "$TMP")" -ge 10 ] || { echo "Daftar IP tidak lengkap, dibatalkan."; exit 1; }

[ -f "$OUT" ] && cp "$OUT" "$OUT.bak"
install -m 644 "$TMP" "$OUT"

if nginx -t 2>/dev/null; then
    systemctl reload nginx
    echo "Daftar IP Cloudflare diperbarui."
else
    echo "Konfigurasi Nginx tidak valid, mengembalikan berkas lama."
    if [ -f "$OUT.bak" ]; then mv "$OUT.bak" "$OUT"; else rm -f "$OUT"; fi
    exit 1
fi
