#!/usr/bin/env bash
#
# deploy.sh — memperbarui aplikasi di SERVER dari GitHub.
#
# Dijalankan otomatis oleh GitHub Actions (lewat SSH) setiap ada push ke branch main,
# atau manual di server:   bash /var/www/suratkita/deploy/deploy.sh
#
# Prinsip:
#  - Server TIDAK boleh diedit tangan. Semua perubahan lewat Git (skrip ini me-reset ke isi GitHub).
#  - .env, storage/, dan vendor/ tidak ikut Git, jadi aman dari reset.
#  - Selama proses, situs ditaruh dalam mode pemeliharaan (halaman 503 bermerek), supaya pengunjung
#    tidak kena error separuh-jadi saat berkas/database sedang diganti.
#  - Kalau ada langkah yang GAGAL, situs SENGAJA dibiarkan dalam mode pemeliharaan (lebih aman daripada
#    online dengan kode baru + database lama). Perbaiki masalahnya lalu push lagi, atau jalankan
#    `php artisan up` bila Anda yakin aman.

set -Eeuo pipefail

# File baru dibuat dengan izin grup-bisa-tulis. Tanpa ini, log/cache yang dibuat user "deploy" tidak bisa
# ditulis PHP-FPM (user www-data) dan aplikasi error 500 setelah deploy.
umask 002

APP_DIR="${APP_DIR:-/var/www/suratkita}"
BRANCH="${BRANCH:-main}"
DOMAIN="${DOMAIN:-suratkita.web.id}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"

log() { printf '\n==> %s\n' "$*"; }

main() {
    cd "$APP_DIR"

    [ -f .env ] || { echo "!! File .env tidak ada di $APP_DIR. Buat dulu (lihat doc/DEPLOY.md)."; exit 1; }

    log "Mengambil kode terbaru dari origin/$BRANCH"
    git fetch --prune origin "$BRANCH"
    local sebelum sesudah
    sebelum="$(git rev-parse --short HEAD)"

    log "Mode pemeliharaan ON"
    php artisan down --retry=30 || true
    trap 'echo; echo "!! DEPLOY GAGAL (baris $LINENO). Situs tetap dalam mode pemeliharaan."; echo "   Perbaiki masalahnya lalu push lagi, atau jalankan: php artisan up"' ERR

    git reset --hard "origin/$BRANCH"
    sesudah="$(git rev-parse --short HEAD)"
    echo "Commit: $sebelum -> $sesudah"

    log "Memasang dependensi PHP (composer)"
    composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

    log "Membangun aset CSS/JS (Vite)"
    npm ci --no-audit --no-fund
    npm run build

    log "Migrasi database"
    php artisan migrate --force

    log "Membersihkan lalu membuat ulang cache"
    php artisan optimize:clear
    php artisan optimize

    log "Memuat ulang PHP-FPM (mengosongkan opcache)"
    sudo -n systemctl reload "$PHP_FPM_SERVICE"

    log "Mode pemeliharaan OFF"
    php artisan up
    trap - ERR

    log "Cek kesehatan situs"
    local kode
    kode="$(curl -ksS -o /dev/null -w '%{http_code}' --max-time 30 \
        --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/" || true)"
    if [ "$kode" != "200" ]; then
        echo "!! Beranda membalas HTTP $kode (seharusnya 200). Periksa storage/logs/laravel.log"
        exit 1
    fi

    log "SELESAI: $DOMAIN berjalan di commit $sesudah"
}

# Seluruh isi dibungkus fungsi lalu dipanggil di baris terakhir: bash membaca fungsi utuh dulu sebelum
# menjalankannya, jadi aman walau berkas skrip ini sendiri ikut berubah oleh `git reset` di tengah jalan.
main "$@"
exit $?
