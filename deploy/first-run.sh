#!/usr/bin/env bash
#
# first-run.sh — pemasangan PERTAMA aplikasi di server. Dijalankan sebagai user "deploy" setelah
# kode di-clone dan .env diisi (doc/DEPLOY.md, Langkah 5). Aman diulang bila terputus.
#
# Setelah ini, pembaruan selanjutnya memakai deploy.sh (otomatis lewat GitHub Actions).

set -Eeuo pipefail
umask 002

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR"

langkah() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
gagal() { printf '\n\033[1;31mGAGAL: %s\033[0m\n' "$*" >&2; exit 1; }
trap 'printf "\n\033[1;31mBerhenti di baris %s. Baca pesan di atasnya, perbaiki, lalu jalankan ulang skrip ini.\033[0m\n" "$LINENO" >&2' ERR

[ "$(whoami)" != "root" ] || gagal "Jalankan sebagai user deploy, bukan root."
[ -f .env ] || gagal ".env belum ada. Jalankan: cp deploy/env.production.example .env  lalu isi."

ambil() { grep -E "^$1=" .env | head -n1 | cut -d= -f2- | sed 's/^"//; s/"$//'; }

# Pemeriksaan isi .env supaya salah isi ketahuan SEKARANG, bukan setelah error di tengah jalan.
for kunci in DB_PASSWORD MAIL_HOST MAIL_PASSWORD LANGGANAN_WHATSAPP ADMIN_EMAIL ADMIN_PASSWORD; do
    nilai="$(ambil "$kunci")"
    if [ -z "$nilai" ] || [[ "$nilai" == GANTI_* ]]; then
        gagal "$kunci di .env masih kosong atau masih 'GANTI_...'. Isi dulu dengan: nano .env"
    fi
done
[ "$(ambil APP_ENV)" = "production" ] || gagal "APP_ENV di .env harus production."
[ "$(ambil APP_DEBUG)" = "false" ] || gagal "APP_DEBUG di .env harus false."

langkah "Memasang dependensi PHP (composer)"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

if [ -z "$(ambil APP_KEY)" ]; then
    langkah "Membuat APP_KEY (HANYA SEKALI; simpan nilainya di pengelola kata sandi)"
    php artisan key:generate --force
else
    echo "APP_KEY sudah ada, tidak dibuat ulang."
fi

langkah "Mengamankan .env dan mengatur izin folder"
chgrp www-data .env
chmod 640 .env
chgrp -R www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod g+s {} +

langkah "Membuat tabel database (migrate)"
php artisan migrate --force

langkah "Membuat akun admin dari .env (HANYA AdminUserSeeder, bukan seluruh seeder)"
php artisan db:seed --class=AdminUserSeeder --force

langkah "Menautkan folder unggahan (storage:link)"
[ -L public/storage ] || php artisan storage:link

langkah "Membangun CSS/JS (npm; beberapa menit)"
npm ci --no-audit --no-fund
npm run build

langkah "Membuat cache produksi"
php artisan optimize:clear
php artisan optimize

printf '\n\033[1;32m================ PEMASANGAN SELESAI ================\033[0m\n'
echo "APP_KEY Anda (simpan di pengelola kata sandi bila belum):"
ambil APP_KEY
echo
echo "Lanjut ke Langkah 6 (Nginx + sertifikat) di doc/DEPLOY.md."
