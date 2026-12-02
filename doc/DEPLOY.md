# DEPLOY.md — Memasang Sistem Surat di VPS, dari Nol sampai Auto-Deploy

Panduan untuk **pertama kali memakai VPS**. Targetnya: `https://suratkita.web.id` hidup di VPS Jagoan Hosting (Nebula General Purpose), email memakai **email hosting** yang sudah Anda beli, dan setiap `git push` ke GitHub **otomatis memperbarui situs** tanpa `git pull` manual di server.

Dokumen ini dipasangkan dengan `PELUNCURAN.md` (data awal, backup, uji menyeluruh). Perintah di sini sudah saya periksa sintaksnya, tetapi **belum bisa saya jalankan di server Anda**; setiap langkah punya bagian "Hasil yang benar" supaya Anda bisa memastikan sendiri sebelum lanjut.

---

## Baca dulu (5 menit)

### Apa yang akan kita bangun

```
Komputer Anda ──git push──▶ GitHub ──(otomatis)──▶ VPS memperbarui dirinya sendiri

Pengunjung ──▶ Cloudflare (HTTPS + perlindungan) ──▶ VPS: Nginx → PHP → MySQL
Email: aplikasi ──▶ email hosting Anda ──▶ penerima
```

### Istilah yang akan sering muncul

| Istilah | Artinya |
|---|---|
| **VPS** | Komputer sewaan yang menyala 24 jam di data center. Tidak ada layarnya; kita mengendalikannya lewat teks. |
| **SSH** | "Remote control" berbasis teks ke VPS. Dijalankan dari PowerShell. |
| **Terminal / prompt** | Jendela teks tempat mengetik perintah. Teks di awal baris (prompt) memberi tahu Anda sedang di mana. |
| **root** | Akun "super admin" di server. Kita hanya memakainya sebentar di awal, lalu beralih ke akun biasa `deploy`. |
| **Kunci SSH** | Pengganti kata sandi yang lebih aman: kunci **privat** (rahasia, tinggal di komputer Anda) dan kunci **publik** (boleh dipasang di server). |
| **DNS** | "Buku telepon" internet: mengubah `suratkita.web.id` menjadi alamat IP VPS. Dikelola di Cloudflare. |
| **Nginx** | Program web server yang menerima pengunjung. **PHP-FPM** menjalankan kode Laravel. **MySQL** menyimpan data. |
| **`.env`** | Berkas rahasia berisi kata sandi dan pengaturan aplikasi. Tidak pernah masuk Git. |

### Cara membaca panduan ini

Setiap langkah diberi penanda tempat mengerjakannya:

- 💻 **KOMPUTER ANDA** → PowerShell di Windows, prompt seperti `PS C:\laragon\www\sistem-surat>`
- 🖥️ **SERVER** → sesudah `ssh`, prompt seperti `root@vps-123:~#` atau `deploy@vps-123:~$`

Kalau perintah dijalankan di tempat yang salah, biasanya hanya muncul error, tidak merusak apa pun. Tetapi **periksa prompt sebelum mengetik**.

Tips terminal:
- **Paste** di jendela SSH: klik kanan mouse (atau `Shift+Insert`). `Ctrl+V` biasanya tidak bekerja.
- Saat mengetik **kata sandi di terminal tidak ada tulisan yang muncul**, bahkan bintang pun tidak. Itu normal; ketik saja lalu Enter.
- Editor **nano**: ketik/ubah teks seperti biasa. Simpan: `Ctrl+O` lalu `Enter`. Keluar: `Ctrl+X`. Cari teks: `Ctrl+W`.
- Panah atas = mengulang perintah sebelumnya.

### Siapkan sebelum mulai (centang semua)

- [ ] **IP VPS** dan kata sandi `root` (dari email/member area Jagoan Hosting)
- [ ] Akses **Cloudflare** (domain `suratkita.web.id` sudah berstatus *Active*)
- [ ] Akses **GitHub** (repo `azizbinsam/sistem-surat`)
- [ ] **Email hosting**: kotak email `noreply@suratkita.web.id` sudah dibuat (kalau belum, buat di panel email hosting sekarang), lalu catat: **host SMTP**, **port**, **username** (biasanya alamat email lengkap), dan **kata sandi** kotak itu. Letaknya biasanya di menu *Configure Mail Client / Pengaturan Klien Email / Manual Settings*.
- [ ] **Pengelola kata sandi** (Bitwarden, KeePass, atau catatan terenkripsi). Banyak kata sandi dan kunci yang harus disimpan; jangan di Notepad biasa atau chat.

### Peta jalan (±2 jam)

| # | Langkah | Waktu |
|---|---|---|
| 1 | Persiapan di komputer: berkas deploy ke Git + kunci SSH | 15 menit |
| 2 | Masuk ke VPS pertama kali, cek Ubuntu 24.04 | 10 menit |
| 3 | Atur DNS di Cloudflare | 10 menit |
| 4 | Siapkan server (otomatis lewat skrip) + amankan SSH | 25 menit |
| 5 | Ambil kode, isi `.env`, pasang aplikasi (skrip) | 20 menit |
| 6 | Nginx + sertifikat HTTPS | 15 menit |
| 7 | Nyalakan HTTPS penuh di Cloudflare, buka situs | 5 menit |
| 8 | Uji email | 10 menit |
| 9 | Cek cron dan backup | 5 menit |
| 10 | Nyalakan auto-deploy | 15 menit |
| 11 | Data awal dan uji akhir | 20 menit |

> **Jangan terburu-buru dan jangan melewati langkah.** Hampir semua masalah pemula terjadi karena satu langkah terlewat. Kalau sesuatu tidak cocok dengan "Hasil yang benar", berhenti dan lihat **Troubleshooting** di bagian akhir.

---

## Langkah 1 — Persiapan di komputer Anda 💻

### 1.1 Masukkan berkas deploy ke project

1. Ekstrak `deploy-suratkita-lengkap.zip` **ke folder project** (`C:\laragon\www\sistem-surat`), pilih **Replace/timpa** bila ditanya. Berkas yang masuk: folder `deploy\`, `.github\workflows\deploy.yml`, dan `doc\DEPLOY.md`.
2. Buka PowerShell di folder project:

```powershell
cd C:\laragon\www\sistem-surat
git rm -r --cached public/build
```

Kenapa: folder `public/build` (hasil kompilasi CSS/JS) saat ini ikut tersimpan di Git. Di server, folder itu dibangun ulang tiap deploy; kalau ikut Git, hasil build bisa tertinggal dari kode dan bentrok. `--cached` artinya hanya berhenti dilacak Git; berkas di komputer Anda **tidak dihapus**. Kalau muncul `fatal: pathspec ... did not match`, artinya sudah tidak dilacak: aman, lanjut.

3. Pastikan `.gitignore` memuat baris `/public/build`:

```powershell
if (-not (Select-String -Path .gitignore -Pattern '^/public/build' -Quiet)) { Add-Content .gitignore "`n/public/build" }
```

4. Simpan ke GitHub:

```powershell
git add -A
git commit -m "Deploy: skrip server, Nginx, GitHub Actions, panduan"
git push
```

✅ **Hasil yang benar:** `git push` selesai tanpa error. Di GitHub, berkas `deploy/setup-server.sh` terlihat di repo. (Push ini **tidak** men-deploy apa pun; saklar auto-deploy baru kita nyalakan di Langkah 10.)

### 1.2 Buat dua pasang kunci SSH

Satu untuk Anda login, satu untuk robot GitHub. Dibuat terpisah supaya bisa dicabut sendiri-sendiri.

```powershell
ssh-keygen -t ed25519 -f "$env:USERPROFILE\.ssh\suratkita" -C "aziz-suratkita"
```

Saat diminta *passphrase*, **isi kata sandi** (kunci pribadi Anda jadi terlindungi bila laptop hilang), lalu ulangi.

```powershell
ssh-keygen -t ed25519 -f "$env:USERPROFILE\.ssh\suratkita_ci" -N '""' -C "github-actions-suratkita"
```

(Yang ini **tanpa** passphrase, karena dipakai robot.)

✅ **Hasil yang benar:** folder `C:\Users\NAMA\.ssh\` berisi 4 berkas: `suratkita`, `suratkita.pub`, `suratkita_ci`, `suratkita_ci.pub`.

⚠️ **Aturan emas:** berkas **tanpa** `.pub` = **rahasia**, jangan dikirim ke siapa pun (termasuk saya) dan jangan masuk Git. Berkas **`.pub`** boleh dibagikan.

Tampilkan kunci publik Anda (akan ditempel di Langkah 4):

```powershell
type "$env:USERPROFILE\.ssh\suratkita.pub"
```

Hasilnya satu baris panjang diawali `ssh-ed25519 AAAA...`. Biarkan jendela ini terbuka atau salin ke Notepad sementara.

---

## Langkah 2 — Masuk ke VPS untuk pertama kali

Dari email/member area Jagoan Hosting, ambil **IP publik** dan kata sandi **root**. Di bawah, ganti `IP_VPS` dengan IP itu.

### 2.1 Login 💻→🖥️

```powershell
ssh root@IP_VPS
```

- Pertanyaan `Are you sure you want to continue connecting (yes/no)?` → ketik `yes`, Enter. (Wajar di koneksi pertama.)
- Masukkan kata sandi root (tidak tampil saat diketik).

✅ **Hasil yang benar:** prompt berubah menjadi seperti `root@xxxx:~#`. Sekarang Anda berada **di server** 🖥️.

### 2.2 Cek sistem operasinya 🖥️

```bash
lsb_release -a
```

✅ Harus tertulis **Ubuntu 24.04**.

Kalau berbeda (mis. Ubuntu 20.04, AlmaLinux, atau template yang sudah berisi panel): buka member area Jagoan Hosting → pilih VPS → **Rebuild/Reinstall OS** → pilih **Ubuntu 24.04, tanpa panel ("OS Only")**. Rebuild **menghapus semua isi VPS**, aman karena masih kosong. Setelah selesai, login ulang (kata sandi root baru ditampilkan/dikirim).

Kenapa Ubuntu 24.04: sudah membawa PHP 8.3 (aplikasi butuh PHP ≥ 8.2) dan didukung bertahun-tahun.

Biarkan jendela ini terbuka, lanjut ke Langkah 3 di browser.

---

## Langkah 3 — Atur DNS di Cloudflare

Cloudflare → pilih domain `suratkita.web.id` → **DNS → Records**.

### 3.1 Record untuk situs web

| Type | Name | Content | Status awan |
|---|---|---|---|
| **A** | `@` | `IP_VPS` | 🟠 **Proxied** (oranye) |
| **CNAME** | `www` | `suratkita.web.id` | 🟠 **Proxied** (oranye) |

### 3.2 Pastikan record EMAIL berstatus DNS only ⚠️

Anda sudah memasang DNS email hosting. Sekarang periksa semuanya. Aturannya:

| Record | Status awan yang benar |
|---|---|
| **MX**, **TXT** (SPF, DKIM, DMARC) | otomatis tanpa pilihan awan (aman) |
| Record bernama **`mail`**, `smtp`, `imap`, `pop`, `webmail`, `autodiscover`, `autoconfig` (A atau CNAME) | ⚪ **DNS only** (abu-abu) |

Kenapa: awan oranye (proxy) hanya meneruskan lalu lintas **web**. Email berjalan lewat port lain (25/465/587/993) yang tidak bisa melewati proxy. Kalau record `mail` masih oranye, email **tidak akan bisa terkirim/diterima**. Klik awan oranye di record tersebut sampai menjadi abu-abu.

Dua hal lagi yang sering terlewat:
- **Jangan aktifkan *Email Routing*** di Cloudflare. Ia mengganti MX Anda dan membuat email hosting berhenti menerima email.
- Hanya boleh ada **satu record TXT SPF** (yang diawali `v=spf1`). Dua SPF = keduanya diabaikan.

✅ **Hasil yang benar:** A `@` dan CNAME `www` oranye; semua record email abu-abu atau tanpa awan. Pengaturan SSL kita lakukan di Langkah 7; sebelum itu membuka domain akan menampilkan error 52x. Itu normal.

---

## Langkah 4 — Siapkan server

### 4.1 Unduh skrip penyiap 🖥️ (masih sebagai root)

```bash
curl -fsSL https://raw.githubusercontent.com/azizbinsam/sistem-surat/main/deploy/setup-server.sh -o setup-server.sh
less setup-server.sh
```

`less` menampilkan isi skrip agar Anda bisa membacanya sebelum dijalankan (kebiasaan baik: jangan menjalankan skrip yang belum dilihat). Panah bawah/atas untuk menggulir, **`q`** untuk keluar.

Kalau `curl` menampilkan `404`: push di Langkah 1.1 belum berhasil atau repo belum memuat `deploy/setup-server.sh`.

### 4.2 Jalankan skrip 🖥️

```bash
bash setup-server.sh
```

Skrip akan bertanya dua hal di awal:
1. **Kata sandi untuk user `deploy`** (min. 10 karakter; ketik dua kali). Dipakai untuk perintah `sudo`. Simpan di pengelola kata sandi.
2. **Kunci publik Anda**: tempel isi `suratkita.pub` (baris `ssh-ed25519 AAAA...` dari Langkah 1.2), Enter.

Sesudah itu ia bekerja sendiri 10–15 menit (memperbarui sistem, membuat swap, memasang Nginx/PHP/MySQL, membuat database, firewall, dst.). Setiap tahap bertanda `[1]`, `[2]`, ... berwarna hijau.

✅ **Hasil yang benar:** berakhir dengan tulisan hijau **SELESAI**. Kalau berhenti di tengah dengan tulisan merah, baca pesan di atasnya; skrip aman dijalankan ulang (`bash setup-server.sh`).

### 4.3 Uji login sebagai `deploy` 💻 (jendela PowerShell BARU)

**Jangan tutup jendela root dulu.** Buka PowerShell baru di komputer Anda:

```powershell
ssh -i "$env:USERPROFILE\.ssh\suratkita" deploy@IP_VPS
```

Diminta *passphrase* kunci → ketik (itu passphrase dari Langkah 1.2, bukan kata sandi `deploy`).

```bash
sudo whoami
```

Ketik kata sandi `deploy` (dari 4.2). ✅ **Harus mencetak `root`.** Lalu:

```bash
groups
```

✅ Harus memuat `deploy sudo www-data`.

**Tips (opsional):** supaya cukup mengetik `ssh suratkita`, buat/isi berkas `C:\Users\NAMA\.ssh\config` (di komputer Anda):

```
Host suratkita
    HostName IP_VPS
    User deploy
    IdentityFile C:\Users\NAMA\.ssh\suratkita
```

(ganti `IP_VPS` dan `NAMA`). Sejak itu: `ssh suratkita`.

### 4.4 Matikan login root dan kata sandi SSH 🖥️ (sebagai `deploy`)

Hanya kerjakan jika 4.3 berhasil. Kenapa: server di internet langsung dicoba ditebak kata sandinya oleh robot dalam hitungan menit. Setelah ini, hanya pemilik kunci SSH yang bisa masuk.

```bash
sudo tee /etc/ssh/sshd_config.d/00-hardening.conf >/dev/null <<'CONF'
PermitRootLogin no
PasswordAuthentication no
CONF
sudo sshd -t && sudo systemctl reload ssh
```

(`sshd -t` menguji konfigurasi dulu; kalau ada error, tidak ada yang di-reload.)

✅ **Uji:** buka PowerShell baru, `ssh root@IP_VPS` harus ditolak: `Permission denied (publickey)`. Sedangkan `ssh suratkita` (atau perintah deploy@ tadi) tetap berhasil.

> **Kalau kunci SSH hilang/terkunci:** member area Jagoan Hosting punya **Console/VNC** (layar langsung ke VPS tanpa SSH) dan reset kata sandi root. Jadi Anda tidak akan benar-benar kehilangan akses.

Mulai sekarang **jendela root boleh ditutup** (`exit`). Semua langkah berikutnya sebagai `deploy` 🖥️.

---

## Langkah 5 — Ambil kode dan pasang aplikasi 🖥️ (sebagai `deploy`)

### 5.1 Clone repo

```bash
cd /var/www/suratkita
git clone https://github.com/azizbinsam/sistem-surat.git .
```

(Titik di akhir = isi langsung ke folder ini.) ✅ Hasil: `ls` menampilkan `app`, `config`, `deploy`, `public`, dst.

> Repo saat ini **publik**, jadi server tidak butuh kunci tambahan untuk mengambilnya. Karena publik: jangan pernah meng-commit `.env`, kata sandi, atau kunci. Bila nanti repo dijadikan privat, server perlu *deploy key* read-only (GitHub → Settings → Deploy keys) dan `git remote set-url origin git@github.com:azizbinsam/sistem-surat.git`.

### 5.2 Buat dan isi `.env`

```bash
cp deploy/env.production.example .env
cat ~/db-credentials.txt
nano .env
```

`cat` menampilkan kata sandi database yang dibuat otomatis tadi (salin). Di `nano`, ubah nilai-nilai **`GANTI_...`**:

| Kunci | Isi |
|---|---|
| `DB_PASSWORD` | dari `db-credentials.txt` |
| `MAIL_HOST` | host SMTP dari panel email hosting |
| `MAIL_PORT` | `465` (SSL) atau `587` (STARTTLS), sesuai panel. Jangan ubah `MAIL_ENCRYPTION=tls`. |
| `MAIL_USERNAME` / `MAIL_FROM_ADDRESS` | `noreply@suratkita.web.id` (kotak yang Anda buat) |
| `MAIL_PASSWORD` | kata sandi kotak email itu |
| `LANGGANAN_WHATSAPP` | nomor WA admin untuk konfirmasi pembayaran, mis. `085156632609` |
| `ADMIN_EMAIL` | email untuk login admin |
| `ADMIN_PASSWORD` | kata sandi admin yang **kuat** (pengelola kata sandi) |
| `GOOGLE_CLIENT_ID/SECRET` | bila memakai login Google (lihat catatan di bawah); kosongkan bila tidak |

Simpan: `Ctrl+O`, Enter, lalu `Ctrl+X`. **Biarkan `APP_KEY=` kosong**, dibuat otomatis.

> **Login Google:** di Google Cloud Console → Credentials → OAuth client, tambahkan `https://suratkita.web.id/auth/google/callback` ke *Authorized redirect URIs*. Tanpa itu, tombol "Masuk dengan Google" gagal.

### 5.3 Jalankan pemasangan pertama

```bash
bash deploy/first-run.sh
```

Skrip ini: memeriksa isi `.env` (menolak jika masih ada `GANTI_`), memasang dependensi (composer), membuat `APP_KEY`, mengatur izin folder, membuat tabel database, membuat akun admin, menautkan folder unggahan, membangun CSS/JS, dan membuat cache. Lamanya 5–10 menit (bagian `npm` paling lama; RAM 2 GB dibantu swap).

✅ **Hasil yang benar:** berakhir dengan **PEMASANGAN SELESAI** dan menampilkan `APP_KEY`.

⚠️ **Simpan `APP_KEY` di pengelola kata sandi.** Jika kunci ini hilang/berubah, semua sesi login terputus dan tautan bukti transfer lama tidak berlaku (lihat `PELUNCURAN.md`).

---

## Langkah 6 — Nginx dan sertifikat HTTPS 🖥️

### 6.1 Buat sertifikat di Cloudflare 💻 (browser)

Ini sertifikat khusus jalur Cloudflare → server Anda. Berlaku 15 tahun, **tanpa perpanjangan**.

1. Cloudflare → domain → **SSL/TLS → Origin Server → Create Certificate**.
2. Pilih *Generate private key and CSR with Cloudflare*, tipe **RSA (2048)**, hostname `suratkita.web.id` dan `*.suratkita.web.id`, masa berlaku **15 years** → **Create**.
3. Muncul dua kotak: **Origin Certificate** dan **Private Key**. **Biarkan halaman terbuka.** Kunci privat tidak bisa ditampilkan lagi setelah halaman ditutup.

### 6.2 Tempel ke server 🖥️

```bash
sudo mkdir -p /etc/ssl/cloudflare
sudo nano /etc/ssl/cloudflare/suratkita.pem
```

Tempel isi **Origin Certificate** (klik kanan), simpan (`Ctrl+O`, Enter, `Ctrl+X`). Lalu:

```bash
sudo nano /etc/ssl/cloudflare/suratkita.key
sudo chmod 600 /etc/ssl/cloudflare/suratkita.key
```

Tempel isi **Private Key**, simpan. Baris `-----BEGIN ...-----` dan `-----END ...-----` harus ikut tersalin.

### 6.3 Aktifkan situs di Nginx 🖥️

```bash
sudo cp /var/www/suratkita/deploy/nginx-suratkita.conf /etc/nginx/sites-available/suratkita
sudo ln -s /etc/nginx/sites-available/suratkita /etc/nginx/sites-enabled/suratkita
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
```

✅ **Harus tertulis** `syntax is ok` dan `test is successful`. Baru kemudian:

```bash
sudo systemctl reload nginx
```

Kalau `nginx -t` mengeluh `cannot load certificate`, nama/isi berkas sertifikat di 6.2 salah.

### 6.4 Supaya IP pengunjung terbaca benar 🖥️

Tanpa ini, semua pengunjung terlihat berasal dari IP Cloudflare (pembatas percobaan login jadi tidak adil dan catatan IP salah).

```bash
sudo cp /var/www/suratkita/deploy/update-cloudflare-ips.sh /usr/local/sbin/
sudo chmod 750 /usr/local/sbin/update-cloudflare-ips.sh
sudo /usr/local/sbin/update-cloudflare-ips.sh
echo '17 3 1 * * root /usr/local/sbin/update-cloudflare-ips.sh' | sudo tee /etc/cron.d/cloudflare-ips
```

✅ Hasil: `Daftar IP Cloudflare diperbarui.` Skrip ini mengunduh daftar IP resmi Cloudflare, menguji konfigurasi, dan mengulanginya tiap tanggal 1 (daftar bisa berubah).

---

## Langkah 7 — Nyalakan HTTPS penuh di Cloudflare 💻

Cloudflare → domain:

1. **SSL/TLS → Overview**: pilih mode **Full (strict)**.
2. **SSL/TLS → Edge Certificates**: aktifkan **Always Use HTTPS**; *Minimum TLS Version* = **1.2**.
3. **Speed → Optimization**: pastikan **Rocket Loader** mati (ia merusak Livewire/Alpine).
4. **DNS**: A `@` dan CNAME `www` tetap 🟠.

Buka `https://suratkita.web.id` di browser.

✅ **Hasil yang benar:**
- Landing page tampil dengan gembok HTTPS.
- `https://suratkita.web.id/halaman-ngawur` → halaman **404 bermerek**.
- `https://suratkita.web.id/admin` → halaman login admin; coba masuk dengan `ADMIN_EMAIL` dan `ADMIN_PASSWORD` dari `.env`.

Kalau muncul error Cloudflare (521/522/525/526) atau halaman putih, lihat Troubleshooting.

---

## Langkah 8 — Uji email 🖥️

Kenapa penting: tanpa email yang berfungsi, sekolah yang mendaftar **tidak menerima email verifikasi** dan tidak bisa masuk.

### 8.1 Kirim email uji

Ganti `emailanda@gmail.com` dengan email pribadi Anda:

```bash
cd /var/www/suratkita
php artisan tinker --execute='Mail::raw("Tes email dari server", fn($m) => $m->to("emailanda@gmail.com")->subject("Tes SMTP suratkita"));'
```

✅ **Hasil yang benar:** perintah selesai tanpa error, dan email masuk ke **Inbox** (cek Spam juga) dalam 1 menit.

### 8.2 Periksa email itu "lolos" (SPF/DKIM)

Di Gmail: buka email uji → titik tiga → **Show original**. ✅ Di bagian atas harus tertulis `SPF: PASS` dan `DKIM: PASS`. Kalau `FAIL`/`NEUTRAL`, email Anda mudah masuk Spam: periksa record SPF/DKIM yang diberikan email hosting di Cloudflare (Langkah 3.2): ketik ulang persis, hanya satu SPF, dan status DNS only.

### 8.3 Uji alur sebenarnya

Buka situs di jendela *incognito*, **daftar** sebagai sekolah baru dengan email lain, dan pastikan email verifikasinya sampai.

### Kalau gagal

| Pesan/gejala | Penyebab → tindakan |
|---|---|
| `Connection could not be established` / timeout | Host/port salah, atau record `mail` di Cloudflare masih 🟠. Cek Langkah 3.2 dan `MAIL_HOST`/`MAIL_PORT`. |
| `Peer certificate ... did not match` | Sertifikat server email dibuat untuk nama host lain. Pakai **nama host server** yang tercantum di panel email hosting (bukan `mail.suratkita.web.id`) sebagai `MAIL_HOST`. |
| `Authentication failed` / `535` | Username harus **alamat email lengkap**; periksa kata sandi kotak email. |
| Tidak ada error tetapi email tidak datang | Cek folder Spam; cek batas kirim per jam di paket email hosting Anda (paket bersama biasanya dibatasi); lihat `storage/logs/laravel-*.log`. |
| Setelah mengubah `.env` tidak berpengaruh | Jalankan `php artisan optimize:clear && php artisan optimize` (konfigurasi di-cache). |

Catatan: email dikirim **langsung saat itu juga** (tanpa antrean), jadi bila server email lambat, halaman pendaftaran ikut terasa lambat. Itu sebabnya uji di 8.1 penting.

---

## Langkah 9 — Cek cron dan backup 🖥️

Cron sudah dipasang skrip Langkah 4 (backup otomatis 02:30, pengingat, penandaan invoice kedaluwarsa).

```bash
cd /var/www/suratkita
php artisan schedule:list
sudo -u www-data php artisan sistem:backup
```

✅ **Hasil yang benar:** `schedule:list` menampilkan daftar tugas; `sistem:backup` mencetak ukuran berkas database dan arsip yang dibuat (tersimpan di `storage/app/backups/`).

⚠️ Backup itu **masih di server yang sama**: kalau VPS rusak, ikut hilang. Salinan di luar server dijelaskan di `PELUNCURAN.md` bagian 6 (isi `BACKUP_REMOTE_DISK`). Paket NextGen Jagoan menyebut *Object Storage* gratis; cek di member area (belum bisa saya verifikasi).

---

## Langkah 10 — Auto-deploy: push ke Git, server otomatis terbarui

Cara kerja: GitHub (lewat **GitHub Actions**) masuk ke server dengan kunci khusus dan menjalankan `deploy/deploy.sh`, yang menarik kode terbaru dari GitHub, memasang dependensi, membangun aset, migrasi database, lalu menyegarkan cache. Selama prosesnya pengunjung melihat halaman "Sedang dalam pemeliharaan" bermerek.

Hak `sudo` untuk me-reload PHP sudah disiapkan skrip Langkah 4. Tinggal dua hal:

### 10.1 Pasang kunci GitHub di server (dengan pembatas) 💻 → 🖥️

💻 Di PowerShell komputer, tampilkan kunci publik robot:

```powershell
type "$env:USERPROFILE\.ssh\suratkita_ci.pub"
```

Salin satu baris hasilnya (diawali `ssh-ed25519`). 🖥️ Di server (sebagai `deploy`), tambahkan **dengan awalan pembatas** (ganti `ssh-ed25519 AAAA...ISI_KUNCI` dengan baris yang tadi Anda salin, **awalan dan tanda kutip jangan diubah**):

```bash
echo 'command="bash /var/www/suratkita/deploy/deploy.sh",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty ssh-ed25519 AAAA...ISI_KUNCI github-actions-suratkita' >> ~/.ssh/authorized_keys
```

Awalan `command="..."` memaksa kunci ini **hanya bisa menjalankan skrip deploy**, apa pun yang diminta. Jadi kalau Secret di GitHub suatu hari bocor, pelaku tidak bisa membuka terminal server Anda.

### 10.2 Isi Secrets dan saklar di GitHub 💻

Repo GitHub → **Settings → Secrets and variables → Actions**.

Tab **Secrets → New repository secret** (5 buah):

| Nama | Isi |
|---|---|
| `SSH_HOST` | IP VPS |
| `SSH_USER` | `deploy` |
| `SSH_PORT` | `22` |
| `SSH_PRIVATE_KEY` | **seluruh isi** berkas `suratkita_ci` (yang TANPA `.pub`), termasuk baris `-----BEGIN OPENSSH PRIVATE KEY-----` dan `-----END ...-----`. Buka dengan Notepad, salin semua. |
| `SSH_KNOWN_HOSTS` | keluaran perintah ini (PowerShell): `ssh-keyscan -t ed25519 IP_VPS` , salin **seluruh** barisnya |

`SSH_KNOWN_HOSTS` = "sidik jari" server asli Anda, supaya GitHub hanya mau terhubung ke server yang benar (mencegah penyadapan di tengah jalan).

Lalu tab **Variables → New repository variable**: nama **`DEPLOY_AKTIF`**, isi **`true`**. Inilah saklar yang menyalakan auto-deploy. Sebelum variabel ini ada, workflow dilewati (bukan gagal).

### 10.3 Uji pertama

GitHub → tab **Actions** → **Deploy ke VPS** → **Run workflow**.

✅ **Hasil yang benar:** log menampilkan `==> Mengambil kode terbaru`, `==> Migrasi database`, dst., berakhir `SELESAI: suratkita.web.id berjalan di commit ...`, dan ikon hijau ✓.

Lalu uji sungguhan: ubah satu teks kecil di project, commit, `git push`, lalu tonton tab Actions. Dalam 1–3 menit perubahan itu muncul di situs. 🎉

### 10.4 Kebiasaan sehari-hari 💻

```powershell
git add -A
git commit -m "pesan perubahan"
git push
```

Selesai. **Tidak ada yang perlu dilakukan di server.**

### 10.5 Aturan main yang wajib dipahami

- **Jangan edit file langsung di server.** Deploy berikutnya menimpanya (`git reset --hard`). Semua perubahan lewat komputer → Git.
- **`.env` tidak ikut Git.** Mengubah pengaturan produksi = edit `.env` di server (`nano /var/www/suratkita/.env`), lalu `php artisan optimize:clear && php artisan optimize`. Deploy tidak menimpa `.env`.
- **Migrasi database berjalan otomatis** di setiap deploy dan **tidak bisa di-undo**. Uji migrasi baru di lokal sebelum push. Backup harian adalah jaring pengaman.
- **Deploy gagal** = situs sengaja dibiarkan di mode pemeliharaan (lebih aman daripada online setengah-jadi) dan Actions berwarna merah (GitHub juga mengirim email). Baca lognya, perbaiki, push lagi. Bila yakin aman: `php artisan up` di server.
- **Rollback:** `git revert <commit-bermasalah>` lalu push; deploy memasang versi sebelumnya. Perubahan database dari migrasi **tidak** ikut dibatalkan.
- Belum ada pengujian otomatis sebelum deploy. Langkah berikutnya yang layak: jalankan `php artisan test` di Actions dan deploy hanya bila hijau.

---

## Langkah 11 — Data awal dan uji akhir

1. Login `https://suratkita.web.id/admin`. Isi data awal (`PELUNCURAN.md` bagian 4): **nama dan logo aplikasi**, rekening/QRIS pembayaran, **harga paket**, **video tutorial**, **banner**.
2. Cek landing page: logo dan nama dari admin muncul, banner di bawah hero, playlist video berjalan, harga sesuai.
3. Jalankan daftar uji menyeluruh `PELUNCURAN.md` bagian 7: daftar akun sekolah → email verifikasi sampai → isi data → generate surat → buat invoice → verifikasi admin → kwitansi terkirim.
4. Pasang pemantau gratis (UptimeRobot atau sejenisnya) ke `https://suratkita.web.id` agar Anda tahu bila situs mati.

---

## Lampiran A — Perintah harian

Di server (🖥️, sebagai `deploy`):

```bash
cd /var/www/suratkita
tail -n 50 storage/logs/laravel-$(date +%F).log      # log error aplikasi hari ini
sudo tail -n 50 /var/log/nginx/error.log             # log Nginx
sudo journalctl -u php8.3-fpm -n 50 --no-pager       # log PHP-FPM
free -h                                              # pemakaian RAM dan swap
df -h /                                              # sisa disk
sudo systemctl status nginx php8.3-fpm mysql --no-pager   # status layanan
bash deploy/deploy.sh                                # deploy manual (biasanya tak perlu)
```

## Lampiran B — Troubleshooting

| Gejala | Penyebab umum → tindakan |
|---|---|
| **`ssh` ditolak: `Permission denied (publickey)`** | Memakai berkas kunci yang salah, atau user salah. Pastikan `-i ...\suratkita` dan `deploy@`, bukan `root@` (root sudah dimatikan di 4.4). |
| **Lupa passphrase / kunci hilang** | Masuk lewat **Console/VNC** di member area Jagoan, lalu pasang kunci publik baru di `/home/deploy/.ssh/authorized_keys`. |
| **`curl` 404 saat mengunduh setup-server.sh** | Push Langkah 1.1 belum berhasil. |
| **`first-run.sh`: "... masih kosong atau masih GANTI_"** | Ada nilai `.env` yang belum diisi. `nano .env`, isi, jalankan ulang skrip. |
| **502 Bad Gateway** | PHP-FPM mati/nama socket beda. `sudo systemctl status php8.3-fpm`; `ls /var/run/php/`. |
| **500 Server Error** | Lihat log aplikasi (Lampiran A). Penyebab umum: `.env` salah, atau izin `storage/` (`sudo chgrp -R www-data storage && sudo chmod -R ug+rwX storage`). |
| **521 / 522 (Cloudflare)** | Nginx mati atau port 443 diblokir: `sudo systemctl status nginx`, `sudo ufw status`. |
| **525 / 526** | Sertifikat origin salah/belum terpasang, atau mode SSL bukan *Full (strict)*. Ulangi Langkah 6.1–6.3 dan 7. |
| **ERR_TOO_MANY_REDIRECTS** | Mode SSL Cloudflare masih *Flexible*. Ubah ke *Full (strict)*. |
| **"Vite manifest not found"** | `npm run build` belum jalan: `cd /var/www/suratkita && npm ci && npm run build`. |
| **Tampilan tanpa gaya (CSS hilang)** | Build gagal atau cache Cloudflare. Cek log deploy; Cloudflare → Caching → Purge Everything. |
| **Email tidak sampai** | Lihat tabel Langkah 8. |
| **Actions: `Permission denied (publickey)`** | Kunci salah tempel di `authorized_keys` atau Secret `SSH_PRIVATE_KEY` tidak utuh (BEGIN/END ikut tersalin?). Ulangi 10.1–10.2. |
| **Actions: `Host key verification failed`** | `SSH_KNOWN_HOSTS` salah atau IP berubah. Ulangi `ssh-keyscan`, perbarui Secret. |
| **Deploy: `npm` mati "Killed"** | Kehabisan RAM. `free -h` harus menampilkan Swap 2.0Gi. Bila Swap 0: `sudo swapon /swapfile` (jika berkas `/swapfile` tidak ada, ulangi bagian swap dari `deploy/setup-server.sh`). |
| **Deploy: `sudo: a password is required`** | Aturan sudoers hilang. `sudo cat /etc/sudoers.d/deploy-suratkita` harus berisi satu baris `deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm`. |
| **Situs tertahan "Sedang dalam pemeliharaan"** | Deploy sebelumnya gagal di tengah. Baca log Actions, perbaiki, push; atau `php artisan up` bila aman. |
| **Setelah push tidak terjadi apa pun** | Variabel `DEPLOY_AKTIF` belum `true`, atau Anda push ke branch selain `main`. |
| **Log: "Permission denied" menulis storage/logs** | `sudo chgrp -R www-data storage && sudo chmod -R ug+rwX storage`; pastikan `umask 002` di `~/.bashrc` user deploy. |

## Lampiran C — Opsional setelah stabil

- **Kunci server hanya untuk Cloudflare:** batasi port 80/443 di UFW ke IP Cloudflare (`https://www.cloudflare.com/ips`) agar tidak ada yang menembus langsung ke IP VPS. Bukan syarat go-live; daftar IP perlu dirawat.
- **Uji otomatis sebelum deploy:** tambahkan job `php artisan test` di workflow dan deploy hanya bila lulus.
- **Snapshot/backup VPS** dari member area, bila tersedia di paket Anda.
