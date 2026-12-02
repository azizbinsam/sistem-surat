# PELUNCURAN.md — Panduan Peluncuran Ulang, Backup, dan Pemulihan

Dokumen ini dipakai **setiap kali** aplikasi dipasang di server produksi: pertama kali, atau setelah data hilang.
Ikuti urutannya, centang satu per satu. Terakhir diperbarui: 21 November 2026.

> **Aturan emas supaya data tidak hilang lagi**
> 1. **Jangan pernah** menjalankan `php artisan db:seed` polos di produksi. `DatabaseSeeder` berisi data **demo** (sekolah, user, pegawai, barang contoh). Di produksi hanya `--class=AdminUserSeeder`.
> 2. Perintah penghapus database (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`) **otomatis diblokir** saat `APP_ENV=production`. Jangan mematikan pengaman ini.
> 3. Database lokal dan produksi **harus berbeda** (nama database, user, dan kata sandi). Periksa `.env` sebelum menjalankan perintah artisan apa pun.
> 4. Backup yang hanya ada di server yang sama **belum aman**. Aktifkan salinan di luar server (langkah 6).

---

## 1. Persiapan server

- PHP sesuai versi proyek, dengan ekstensi: `mbstring`, `xml`, `curl`, `zip`, `gd`, `pdo_mysql`, `fileinfo`, `intl`.
- Database MySQL/MariaDB kosong + user khusus aplikasi (jangan pakai user root).
- Domain dengan **HTTPS** (tombol salin nominal dan banyak fitur browser butuh koneksi aman).
- Akses SSH atau terminal cPanel; **cron job** tersedia.
- Program `mysqldump` tersedia di server (untuk backup). Cek: `mysqldump --version`.

## 2. Siapkan `.env` produksi

Salin `.env.example` menjadi `.env`, lalu isi minimal:

```
APP_NAME="Sistem Surat"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://alamat-domain-anda
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nama_database_produksi
DB_USERNAME=user_aplikasi
DB_PASSWORD=kata_sandi_kuat

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=...
MAIL_FROM_NAME="${APP_NAME}"

GOOGLE_CLIENT_ID=...
GOOGLE_CLIENT_SECRET=...
GOOGLE_REDIRECT_URI=https://alamat-domain-anda/auth/google/callback

ADMIN_NAME="Nama Admin"
ADMIN_EMAIL=email-admin@contoh.id
ADMIN_PASSWORD=kata_sandi_admin_yang_kuat

LANGGANAN_PENGUNCI_AKTIF=true
LANGGANAN_GRATIS_TAHUN=2026
LANGGANAN_GRATIS_SAMPAI_TW=3
LANGGANAN_WHATSAPP=085156632609

BACKUP_SIMPAN_HARI=14
BACKUP_REMOTE_DISK=
BACKUP_MYSQLDUMP_PATH=mysqldump
```

Hal penting:
- **`APP_TIMEZONE=Asia/Jakarta`** — bawaan `.env.example` adalah UTC. Tanpa ini tanggal transaksi di pesan WhatsApp, jam jadwal (backup 02:30, pengingat 08:00/09:00), dan batas invoice bergeser 7 jam.
- **`APP_LOCALE=id`** — supaya pesan validasi dan tanggal berbahasa Indonesia.
- **`QUEUE_CONNECTION=sync`** — aplikasi mengirim email langsung (tanpa antrean), jadi tidak perlu worker.
- **`MAIL_MAILER=smtp`** — dengan `log`, email hanya tertulis di berkas log dan tidak sampai ke siapa pun.
- `APP_DEBUG=false` wajib; `true` membocorkan detail error ke pengunjung.

## 3. Pasang aplikasi

```
composer install --no-dev --optimize-autoloader
php artisan key:generate          # HANYA pertama kali (kunci ini tidak boleh berubah lagi, lihat catatan di bawah)
php artisan migrate --force
php artisan db:seed --class=AdminUserSeeder --force
php artisan storage:link
npm ci && npm run build           # atau build di komputer sendiri lalu unggah folder public/build
php artisan optimize
```

- Pastikan `storage/` dan `bootstrap/cache/` bisa ditulis oleh web server (`chmod -R 775`).
- `AdminUserSeeder` membuat akun admin dari `ADMIN_*` di `.env`. Aman diulang (tidak membuat akun ganda; hanya menyamakan nama dan kata sandi).
- **Simpan `APP_KEY` di tempat aman** (pengelola kata sandi). Kunci ini dipakai menandatangani tautan bukti transfer; kalau berubah, semua tautan lama tidak berlaku, dan sesi pengguna terputus.
- Migrasi sudah mengisi **harga awal** (Triwulan Rp39.000, Tahunan Rp129.000).

## 4. Isi data awal lewat panel admin (`/admin`)

Login dengan akun admin lalu:

- [ ] **Sistem → Pengaturan Aplikasi**: nama aplikasi dan logo.
- [ ] **Keuangan → Rekening Pembayaran**: tambah entri `QRIS` + unggah gambar QRIS (nomor dan atas nama boleh kosong). Rekening bank bisa ditambah kapan saja.
- [ ] **Keuangan → Paket & Harga**: periksa Triwulan Rp39.000 dan Tahunan Rp129.000.
- [ ] **Konten → Video Tutorial**: isi bila ada.
- [ ] **Konten → Banner** (opsional): gambar desktop 1600 × 400 px dan ponsel 800 × 600 px.
- [ ] **Sistem → Kelola Tahun Anggaran**: sekolah baru otomatis memperoleh Tahun Anggaran tahun berjalan (2026). **Buka Tahun Anggaran 2027 pada Januari** sebelum sekolah membutuhkannya.

## 5. Cron job (wajib)

Tanpa cron, **pengingat, penandaan invoice kedaluwarsa, dan backup otomatis tidak berjalan.** Tambahkan satu baris (cPanel → Cron Jobs, tiap menit):

```
* * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1
```

Yang berjalan otomatis lewat cron ini:

| Jam | Tugas |
|---|---|
| 00:10 | Invoice lewat jatuh tempo → kedaluwarsa |
| 02:30 | **Backup** database + berkas (`sistem:backup`) |
| 08:00 | Pengingat langganan (invoice hampir kedaluwarsa, draft belum bisa di-generate, antrean admin) |
| 09:00 | Pengingat registrasi sekolah yang belum selesai |

Cek daftarnya: `php artisan schedule:list`.

## 6. Backup & pemulihan

**Apa yang dibackup tiap hari (02:30):** dump database (`db-TANGGAL.sql.gz`) dan arsip berkas unggahan (`files-TANGGAL.zip`: logo, QRIS, banner, bukti transfer), disimpan di `storage/app/backups/` selama `BACKUP_SIMPAN_HARI` hari (14). Folder ini privat dan berisi data pribadi sekolah — **jangan pernah dibuka ke web.** Bila backup gagal, semua admin menerima email peringatan.

**Uji sekali sekarang (wajib):**
```
php artisan sistem:backup
```
Hasilnya harus menampilkan ukuran berkas database dan arsip. Di Windows/Laragon isi `BACKUP_MYSQLDUMP_PATH` dengan path lengkap `mysqldump.exe`. Bila `mysqldump` tidak ditemukan, perintah gagal dengan pesan jelas.

**Salinan di luar server (sangat disarankan).** Dua pilihan:

1. *Otomatis* — SFTP atau S3. Contoh SFTP: `composer require league/flysystem-sftp-v3 "^3.0"`, tambahkan disk di `config/filesystems.php`:
   ```php
   'backup_sftp' => [
       'driver' => 'sftp',
       'host' => env('BACKUP_SFTP_HOST'),
       'username' => env('BACKUP_SFTP_USER'),
       'password' => env('BACKUP_SFTP_PASSWORD'),
       'port' => 22,
       'root' => env('BACKUP_SFTP_ROOT', '/backups'),
   ],
   ```
   lalu di `.env`: `BACKUP_REMOTE_DISK=backup_sftp` (+ isi `BACKUP_SFTP_*`). Untuk S3: `composer require league/flysystem-aws-s3-v3 "^3.0"` dan disk `s3` bawaan.
2. *Manual (minimal)* — setiap minggu unduh isi `storage/app/backups/` lewat cPanel File Manager atau SFTP, simpan ke komputer atau Google Drive.

**Pemulihan data:**
```
gunzip < storage/app/backups/db-TANGGAL.sql.gz | mysql -u USER -p NAMA_DATABASE
unzip storage/app/backups/files-TANGGAL.zip -d storage/app/
php artisan optimize:clear
```
**Latih pemulihan ini sekali di database cadangan/lokal** sebelum benar-benar dibutuhkan. Backup yang belum pernah diuji pulih belum bisa dianggap backup.

## 7. Uji menyeluruh sebelum mengundang sekolah

Lakukan di server produksi dengan akun uji, lalu hapus datanya lewat admin.

- [ ] Beranda memuat harga, FAQ, dan teks gratis yang benar (TW1–TW3 2026 gratis, mulai TW4 2026 berbayar).
- [ ] Daftar akun baru → email verifikasi **benar-benar sampai** → wizard registrasi 3 langkah selesai → masuk dashboard.
- [ ] Input master barang, pegawai (kepala sekolah, pengurus barang), satu penerimaan, satu pengeluaran.
- [ ] Generate transaksi **TW1 2026** → berhasil tanpa memakai kuota. Generate transaksi **TW4 2026** → memakai kuota percobaan (3 kali), setelah habis muncul tautan ke Langganan.
- [ ] Menu Langganan: buat invoice TW4 → QRIS tampil besar, **Salin nominal** berfungsi → unggah bukti → tombol **Konfirmasi via WhatsApp** membuka WhatsApp dengan pesan terisi.
- [ ] Admin menerima email "Bukti transfer baru"; tautan buktinya terbuka; **Setujui** → sekolah menerima email + lampiran kwitansi PDF; generate TW4 kini berhasil.
- [ ] Dashboard admin: statistik, antrean invoice, grafik, daftar sekolah (kolom Profil), ekspor CSV.
- [ ] `php artisan sistem:backup` berhasil; `php artisan schedule:list` menampilkan semua tugas.
- [ ] Ganti `APP_KEY`? **Jangan.** Pastikan `.env` tidak ikut ter-commit ke Git.

## 8. Draf pengumuman (sesuaikan sebelum dikirim)

**WhatsApp / email ke sekolah:**

> Yth. Bapak/Ibu operator sekolah,
>
> Aplikasi **Sistem Surat** (pembuat NPB, SPB, dan SPPB otomatis) kini dibuka kembali dengan pembaruan. Data akun yang lama tidak dapat dipulihkan, sehingga **semua sekolah perlu registrasi ulang** di: https://alamat-domain-anda
>
> Registrasi hanya sekitar 3 menit (data sekolah, kontak, dan nomor surat terakhir — bagi sekolah yang sudah menerbitkan surat sebelumnya, nomor penomoran bisa dilanjutkan).
>
> Biaya:
> - **Triwulan 1–3 Tahun Anggaran 2026: gratis.**
> - Mulai **Triwulan 4 2026**: Rp39.000 per triwulan.
> - Mulai Tahun Anggaran 2027 tersedia paket Tahunan Rp129.000 (hemat Rp27.000).
> - Input data, stok, dan arsip tetap gratis. Sekolah baru mendapat 3 generate surat gratis untuk mencoba.
>
> Pembayaran lewat QRIS, dengan kwitansi PDF otomatis. Ada kendala? Hubungi 0851-5663-2609.
>
> Terima kasih.

## 9. Bila ada masalah

| Gejala | Periksa |
|---|---|
| Email tidak sampai | `MAIL_MAILER` bukan `log`? Kredensial SMTP benar? Cek `storage/logs/laravel.log` |
| Halaman error 500 | `storage/logs/laravel.log`; izin tulis `storage/`; `php artisan optimize:clear` |
| Gambar QRIS/banner tidak tampil | `php artisan storage:link`; `APP_URL` benar |
| Bukti transfer "403" saat dibuka | Tautan kedaluwarsa atau `APP_KEY` berganti; buka lagi dari halaman invoice/admin |
| Pengingat/backup tidak jalan | Cron job aktif? `php artisan schedule:list`; zona waktu `APP_TIMEZONE` |
| `sistem:backup` gagal `mysqldump` | Path `BACKUP_MYSQLDUMP_PATH`; hak user database; `mysqldump --version` |
| Tampilan berantakan setelah update | Jalankan `npm run build` lagi dan unggah `public/build` |
