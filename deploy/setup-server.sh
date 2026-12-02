#!/usr/bin/env bash
#
# setup-server.sh — menyiapkan VPS Ubuntu 24.04 KOSONG sampai siap dipasangi aplikasi.
# Dijalankan SEKALI, sebagai root, di server (lihat doc/DEPLOY.md, Langkah 4).
#
# Yang dikerjakan (aman diulang bila terputus di tengah):
#   1. Memperbarui sistem, zona waktu Asia/Jakarta, swap 2 GB
#   2. Membuat user "deploy" (kata sandi + kunci SSH Anda)
#   3. Memasang Nginx, PHP 8.3, MySQL, Composer, Node.js, Git
#   4. Mengatur PHP dan MySQL supaya hemat memori (RAM 2 GB)
#   5. Membuat database + user database (kata sandi acak, disimpan di /home/deploy/db-credentials.txt)
#   6. Menyiapkan folder aplikasi, izin, hak reload PHP-FPM, dan cron scheduler Laravel
#   7. Firewall (UFW) + fail2ban
#
# Yang TIDAK dikerjakan (sengaja, demi keamanan): mematikan login root/kata sandi SSH.
# Itu dilakukan manual SETELAH Anda berhasil login sebagai "deploy" (Langkah 4.3).

set -Eeuo pipefail

DOMAIN="${DOMAIN:-suratkita.web.id}"
APP_DIR="${APP_DIR:-/var/www/suratkita}"
DEPLOY_USER="${DEPLOY_USER:-deploy}"
DB_NAME="${DB_NAME:-suratkita}"
DB_USER="${DB_USER:-suratkita_app}"
PHP_V="${PHP_V:-8.3}"

export DEBIAN_FRONTEND=noninteractive
export NEEDRESTART_MODE=a   # jangan tanya-tanya soal restart layanan saat apt upgrade

NO=0
langkah() { NO=$((NO + 1)); printf '\n\033[1;32m[%s] %s\033[0m\n' "$NO" "$*"; }
gagal() { printf '\n\033[1;31mGAGAL: %s\033[0m\n' "$*" >&2; exit 1; }
trap 'printf "\n\033[1;31mSkrip berhenti di baris %s. Baca pesan di atasnya. Anda boleh menjalankannya lagi, aman diulang.\033[0m\n" "$LINENO" >&2' ERR

[ "$(id -u)" -eq 0 ] || gagal "Jalankan sebagai root (anda sekarang: $(whoami))."

if ! grep -q 'VERSION_ID="24.04"' /etc/os-release; then
    echo "Peringatan: sistem ini bukan Ubuntu 24.04."
    read -r -p "Tetap lanjut? Ketik YA untuk lanjut: " jawab
    [ "$jawab" = "YA" ] || gagal "Dibatalkan. Rebuild VPS ke Ubuntu 24.04 dulu."
fi

# ---------- Pertanyaan di awal (supaya sisanya jalan sendiri) ----------
echo "================================================================"
echo " Penyiapan server untuk $DOMAIN"
echo "================================================================"

if id "$DEPLOY_USER" >/dev/null 2>&1; then
    echo "User '$DEPLOY_USER' sudah ada; kata sandinya tidak diubah."
    SANDI=""
else
    while true; do
        read -r -s -p "Buat kata sandi untuk user '$DEPLOY_USER' (min. 10 karakter; dipakai untuk 'sudo'; tidak tampil saat diketik): " SANDI; echo
        read -r -s -p "Ulangi kata sandi: " SANDI2; echo
        [ "${#SANDI}" -ge 10 ] && [ "$SANDI" = "$SANDI2" ] && break
        echo "Tidak cocok atau kurang dari 10 karakter. Coba lagi."
    done
fi

echo
echo "Tempel isi kunci PUBLIK Anda (berkas suratkita.pub; satu baris yang diawali 'ssh-ed25519'), lalu tekan Enter:"
read -r KUNCI_PUBLIK
case "$KUNCI_PUBLIK" in
    "ssh-ed25519 "*|"ssh-rsa "*|"ecdsa-sha2-"*) ;;
    *) gagal "Itu bukan kunci publik SSH. Yang ditempel harus satu baris diawali 'ssh-ed25519'. Pastikan yang dibuka berkas berakhiran .pub, BUKAN yang tanpa .pub." ;;
esac

# ---------- 1. Sistem dasar ----------
langkah "Memperbarui sistem (bisa beberapa menit)"
apt-get update -y
apt-get upgrade -y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold

langkah "Zona waktu Asia/Jakarta"
timedatectl set-timezone Asia/Jakarta

langkah "Swap 2 GB (memori cadangan supaya composer/npm tidak mati kehabisan RAM)"
if swapon --show | grep -q '/swapfile'; then
    echo "Swap sudah aktif, dilewati."
else
    [ -f /swapfile ] || fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile >/dev/null
    swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
echo 'vm.swappiness=10' > /etc/sysctl.d/99-swappiness.conf
sysctl --system >/dev/null

# ---------- 2. User deploy ----------
langkah "Membuat user '$DEPLOY_USER' dan memasang kunci SSH"
if ! id "$DEPLOY_USER" >/dev/null 2>&1; then
    adduser --disabled-password --gecos "" "$DEPLOY_USER"
fi
if [ -n "$SANDI" ]; then
    echo "$DEPLOY_USER:$SANDI" | chpasswd
fi
usermod -aG sudo "$DEPLOY_USER"
# Masuk grup www-data: supaya user deploy bisa menulis ke folder yang juga ditulis PHP-FPM (storage, cache).
usermod -aG www-data "$DEPLOY_USER"

install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"
AK="/home/$DEPLOY_USER/.ssh/authorized_keys"
touch "$AK"
grep -qxF "$KUNCI_PUBLIK" "$AK" || echo "$KUNCI_PUBLIK" >> "$AK"
chown "$DEPLOY_USER:$DEPLOY_USER" "$AK"
chmod 600 "$AK"

# umask 002 = berkas baru yang dibuat user deploy otomatis bisa ditulis grup www-data (PHP-FPM).
grep -q '^umask 002' "/home/$DEPLOY_USER/.bashrc" || echo 'umask 002' >> "/home/$DEPLOY_USER/.bashrc"

# ---------- 3. Paket ----------
langkah "Memasang Nginx, PHP $PHP_V, MySQL, Composer, Node.js, Git (bisa 5-10 menit)"
apt-get install -y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold \
    nginx mysql-server git unzip curl composer nodejs npm ufw fail2ban \
    "php$PHP_V-fpm" "php$PHP_V-cli" "php$PHP_V-mysql" "php$PHP_V-mbstring" "php$PHP_V-xml" \
    "php$PHP_V-curl" "php$PHP_V-zip" "php$PHP_V-gd" "php$PHP_V-intl" "php$PHP_V-bcmath" "php$PHP_V-opcache"

# ---------- 4. Pengaturan PHP & MySQL ----------
langkah "Mengatur PHP (unggah 20 MB, memori 256 MB) dan MySQL (hemat RAM)"
cat > "/etc/php/$PHP_V/fpm/conf.d/99-suratkita.ini" <<CONF
upload_max_filesize = 20M
post_max_size = 25M
memory_limit = 256M
max_execution_time = 120
date.timezone = Asia/Jakarta
expose_php = Off
CONF
cp "/etc/php/$PHP_V/fpm/conf.d/99-suratkita.ini" "/etc/php/$PHP_V/cli/conf.d/99-suratkita.ini"

# PHP-FPM membuat berkas (log, cache) dengan izin grup-bisa-tulis, supaya user deploy juga bisa mengelolanya.
mkdir -p "/etc/systemd/system/php$PHP_V-fpm.service.d"
cat > "/etc/systemd/system/php$PHP_V-fpm.service.d/umask.conf" <<CONF
[Service]
UMask=0002
CONF
systemctl daemon-reload
systemctl enable --now "php$PHP_V-fpm" >/dev/null
systemctl restart "php$PHP_V-fpm"

cat > /etc/mysql/mysql.conf.d/99-suratkita.cnf <<'CONF'
[mysqld]
performance_schema = OFF
innodb_buffer_pool_size = 256M
max_connections = 50
CONF
systemctl enable --now mysql >/dev/null
systemctl restart mysql

# ---------- 5. Database ----------
langkah "Membuat database '$DB_NAME' dan user '$DB_USER'"
CRED="/home/$DEPLOY_USER/db-credentials.txt"
if [ -f "$CRED" ]; then
    echo "Kredensial database sudah ada di $CRED, dilewati."
else
    DB_PASS="$(openssl rand -hex 16)"
    mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
    mysql -e "ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
    mysql -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
    cat > "$CRED" <<CONF
DB_DATABASE=$DB_NAME
DB_USERNAME=$DB_USER
DB_PASSWORD=$DB_PASS
CONF
    chown "$DEPLOY_USER:$DEPLOY_USER" "$CRED"
    chmod 600 "$CRED"
fi

# ---------- 6. Folder aplikasi, sudo, cron ----------
langkah "Menyiapkan folder aplikasi $APP_DIR"
mkdir -p "$APP_DIR"
chown "$DEPLOY_USER:www-data" "$APP_DIR"
chmod 2775 "$APP_DIR"   # angka 2 (setgid): berkas baru di dalamnya otomatis ikut grup www-data

langkah "Mengizinkan '$DEPLOY_USER' me-reload PHP-FPM tanpa kata sandi (hanya perintah itu)"
SUDOERS="/etc/sudoers.d/deploy-suratkita"
echo "$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php$PHP_V-fpm" > "$SUDOERS"
chmod 440 "$SUDOERS"
if ! visudo -cf "$SUDOERS" >/dev/null; then
    rm -f "$SUDOERS"
    gagal "Aturan sudo tidak valid dan dibatalkan."
fi

langkah "Cron scheduler Laravel (backup 02:30, pengingat, penandaan invoice) tiap menit sebagai www-data"
echo "* * * * * www-data cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/suratkita
chmod 644 /etc/cron.d/suratkita

# ---------- 7. Keamanan ----------
langkah "Firewall (hanya SSH, 80, 443) dan fail2ban"
ufw allow OpenSSH >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable
systemctl enable --now fail2ban >/dev/null
systemctl enable nginx >/dev/null

printf '\n\033[1;32m================ SELESAI ================\033[0m\n'
cat <<TXT
Server siap. Catatan penting:

  * Kredensial database ada di:  /home/$DEPLOY_USER/db-credentials.txt
    (nanti dipakai saat mengisi .env, Langkah 5)

  * LANGKAH BERIKUTNYA (jangan tutup jendela ini dulu):
    Buka PowerShell BARU di komputer Anda dan coba login sebagai '$DEPLOY_USER'
    (perintahnya ada di doc/DEPLOY.md, Langkah 4.3).
    Login root dan kata sandi SSH BELUM dimatikan; itu dilakukan setelah login '$DEPLOY_USER' berhasil.
TXT
