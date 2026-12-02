# TASKS.md — Roadmap Development

Cara pakai: kerjakan **satu fase per sesi chat** (jangan loncat-loncat). Centang `[x]` tiap task yang selesai, lalu commit file ini ke git supaya progress kesimpen. Kalau chat terputus di tengah fase, buka chat baru pakai `CONTINUATION_PROMPT.md`.

Command detail level-per-baris untuk Fase 3 dst akan di-generate Claude **saat kita mulai fase itu** (bukan ditulis semua di awal) — supaya commandnya selalu akurat sama kondisi project kamu saat itu, bukan tebakan generik.

---

## FASE 0 — Setup Environment Lokal
**Tujuan**: Laragon + MySQL + project Laravel kosong jalan di browser.

- [ ] Install Laragon (kalau belum ada) — download dari laragon.org, pilih versi Full (sudah include PHP, MySQL, Composer, Git)
- [ ] Buka Laragon → klik kanan → **Quick app** → pilih PHP versi 8.2+ (cek dulu `php -v` di terminal Laragon)
- [ ] Buka terminal (klik tombol "Terminal" di Laragon), arahkan ke folder `www`:
  ```
  cd C:\laragon\www
  ```
- [ ] Buat project Laravel 11:
  ```
  composer create-project laravel/laravel:^11.0 sistem-surat
  cd sistem-surat
  ```
- [ ] Jalankan Laragon (klik Start All), lalu buka browser ke `http://sistem-surat.test` (Laragon auto-detect folder jadi virtual host). Kalau muncul halaman default Laravel = berhasil.
- [ ] Buat database via HeidiSQL (buka dari Laragon → Database) atau lewat terminal:
  ```
  mysql -u root -e "CREATE DATABASE sistem_surat"
  ```
- [ ] Edit file `.env`, sesuaikan:
  ```
  DB_DATABASE=sistem_surat
  DB_USERNAME=root
  DB_PASSWORD=
  ```
- [ ] Test koneksi DB:
  ```
  php artisan migrate
  ```
  Kalau tidak error = koneksi DB sukses.
- [ ] Install Git (kalau belum) & init repo:
  ```
  git init
  git add .
  git commit -m "Initial Laravel install"
  ```
- [ ] Buat repo baru di GitHub (kosongan, jangan centang "add README"), lalu hubungkan:
  ```
  git remote add origin https://github.com/USERNAME/NAMA-REPO.git
  git branch -M main
  git push -u origin main
  ```
- [ ] Buka project di VS Code:
  ```
  code .
  ```

**Checkpoint**: project Laravel kosong sudah jalan di `http://sistem-surat.test`, sudah ke-push ke GitHub.

---

## FASE 1 — Auth & Struktur Dasar

**Catatan stack terkonfirmasi**: project ini pakai **Livewire Volt** (bukan class-based klasik) — komponen ditulis functional single-file di `resources/views/livewire/pages/**.blade.php` dengan syntax `new #[Layout(...)] class extends Component { ... }`. Semua instruksi kode Livewire selanjutnya di project ini mengikuti pola Volt.

- [x] Install Livewire 3, Alpine.js, Tailwind 3
- [x] Install Laravel Breeze (basic scaffolding register/login email+password, pakai Livewire stack)
- [x] Buat tabel & model `sekolah`, `users` (custom, role admin/sekolah) — kolom `google_id` disiapkan dari awal walau belum dipakai
- [x] Flow register email+password: isi email+password → redirect ke halaman lengkapi profil sekolah (via `EnsureSekolahProfileComplete` middleware, exclude request internal `/livewire/*`)
- [x] Middleware pembeda akses admin vs sekolah
- [x] Layout dasar hitam-putih (Tailwind, palet zinc) — 1 layout admin (nanti dihandle Filament), 1 layout sekolah (custom + Pines UI dipakai bertahap sesuai kebutuhan fitur)
- [ ] *(Google OAuth ditunda ke Fase 12 — redirect URI Google tidak bisa pakai domain `.test`, baru bisa disetup pas sudah ada domain publik)*

---

## FASE 2 — Skema Database Inti
- [x] Migration untuk semua tabel di `ARCHITECTURE.md` §2 (`master_barang`, `barang_alias`, `barang_masuk`, `barang_masuk_item`, `koreksi_stok`, `pegawai`, `transaksi`, `transaksi_item` — tabel `subscriptions`/`paket_subscription` ditunda ke Fase 9)
- [x] Model + relasi Eloquent untuk semua tabel
- [x] Seeder data dummy secukupnya buat testing (1 sekolah, beberapa pegawai, beberapa barang)
- [ ] Factory untuk testing (opsional tapi direkomendasikan — ditunda, seeder manual sudah cukup untuk sekarang)

---

## FASE 3 — Master Barang & Pegawai
- [x] CRUD Master Barang (manual, Livewire) — list+search+pagination, create, edit, hapus (soft delete), proteksi tenant per sekolah_id
- [x] Import Excel Master Barang (maatwebsite/excel) — halaman upload + validasi per baris + download template
- [x] CRUD Pegawai + upload foto TTD (create, edit dengan ganti TTD + hapus file lama otomatis, proteksi tenant)
- [x] Import Excel Pegawai (bulk, tanpa TTD, mapping kategori teks→enum + validasi per baris)

---

## FASE 4 — Upload Penerimaan Barang (BPU)
- [x] Form upload Excel BPU + validasi template (per baris + cek duplikat nomor BPU)
- [x] Proses matching Nama Barang → Master Barang (`BarangMatcher` service: exact match → cek alias)
- [x] UI mapping manual untuk barang yang belum dikenal (dropdown pilih existing atau buat baru inline, simpan sebagai `barang_alias`)
- [x] Simpan ke `barang_masuk` + `barang_masuk_item` (dalam DB transaction, grouped by nomor BPU)
- [x] Halaman riwayat BPU

---

## FASE 5 — Upload Transaksi Keluar & Transpose
- [x] Form upload Excel data transaksi keluar
- [x] Logic transpose: grouping by Nomor Referensi → jadi draft `transaksi` + `transaksi_item`
- [x] Matching Nama Barang (reuse `BarangMatcher` dari Fase 4)
- [x] Halaman daftar draft transaksi
- [x] Fitur mapping "pihak yang meminta" via ajax (`wire:model.live` + magic method `updated()`, auto-save on change)

---

## FASE 6 — Modul Persediaan
- [x] Implementasi query hitung sisa stok (`PersediaanService`: totalMasuk, totalKoreksi, totalKeluar dengan opsi "sebelum transaksi tertentu")
- [x] Halaman ringkasan stok per kode barang
- [x] Halaman history ledger (masuk/keluar/koreksi) per kode barang, dengan saldo berjalan
- [x] Form Koreksi Stok (+/- dengan alasan wajib, disimpan sebagai signed integer)
- [x] Tampilkan sisa stok real-time di preview transaksi sebelum generate surat (dengan warning kalau stok tidak cukup)

---

## FASE 7 — Generate Surat (PDF & Word)

**Catatan teknis fidelity** (penting, baca sebelum mulai):
- **Word**: pakai PHPWord `TemplateProcessor` dengan basis file `7__NPB_SPB_SPPB.docx` asli (bukan bangun dari nol) → siapkan versi template dengan placeholder (`${nomor_surat}`, dst) + teknik clone-row untuk tabel item dinamis. Hasilnya sangat mendekati identik karena formatting ikut file asli.
- **PDF**: dompdf render dari HTML/CSS custom yang didesain semirip mungkin ke docx asli — visual mirip tapi bukan pixel-perfect (font-rendering engine beda). Kalau butuh PDF identik 1:1, itu perlu convert Word→PDF pakai LibreOffice headless, yang butuh VPS (shared hosting kemungkinan tidak support) — dijadikan opsi v2, bukan wajib v1.

- [x] Siapkan file docx template (placeholder version) dari `7__NPB_SPB_SPPB.docx` — dikonfirmasi ulang struktur asli (kop, jabatan resmi SPPB "Kuasa Pengguna Barang", kode format II.I.6/7/8, prefix nomor 000.2.3.1), ditambah placeholder logo kabupaten/sekolah & TTD opsional, macro di-uniquekan per tabel buat cloneRow
- [x] Setup barryvdh/laravel-dompdf & phpoffice/phpword
- [x] Bikin logic penomoran surat otomatis (`NomorSuratService`: NPB global increment, SPB/SPPB turunan dari nomor NPB)
- [x] Template Blade + CSS untuk PDF (perlu revisi lanjutan — dicatat sebagai item pending, bukan blocker)
- [x] Template Word (PHPWord TemplateProcessor + clone-row logic untuk tabel item, 3 tabel dengan macro unik)
- [x] Generate per transaksi (download 1 bundel, Word atau PDF, nomor surat digenerate sekali & disimpan permanen)
- [x] Bulk generate (checkbox banyak transaksi → download zip, Word atau PDF)

**Item pending untuk disempurnakan nanti:** hasil PDF belum sesuai (perlu revisi CSS/layout dompdf).

---

## FASE 8 — Panel Admin (Filament 3)
- [x] Install Filament 3, akses dibatasi role admin via `FilamentUser` contract
- [x] Resource: Manage User (+promote admin)
- [x] Resource: Manage Subscription (perpanjang/hold/aktifkan manual, logic perpanjang mempertahankan sisa hari kalau belum expired)
- [x] Resource: Manage Paket Harga
- [x] *(Ditambahkan lebih awal dari rencana: migration & model `paket_subscription` + `subscriptions`, awalnya dijadwalkan Fase 9 — integrasi payment gateway tetap di Fase 9)*

---

## FASE 9 — Subscription & Payment (Fersaku)

**Status: DIBATALKAN (v2.0)** — Fersaku tidak jadi dipakai. Diganti pembayaran manual di **Fase 24** dan iPaymu opsional di **Fase 29**; model bisnis lengkap di `doc/LANGGANAN.md`. Item di bawah dibiarkan sebagai catatan riwayat.

- [ ] Cek ulang dokumentasi API Fersaku (auth header, format request create payment, format & cara verifikasi signature webhook — **jangan asal tebak**, ini bagian keamanan kritis)
- [ ] Setup Fersaku (sandbox/API key test dulu)
- [ ] Flow beli/perpanjang paket → generate halaman pembayaran Fersaku → redirect
- [ ] Webhook Fersaku → verifikasi signature → update status subscription otomatis
- [ ] Middleware cek subscription aktif (block akses fitur kalau expired)
- [ ] Halaman Info Subscription di panel sekolah

---

## FASE 10 — Landing Page & Pengaturan Sekolah
- [x] Landing page (hero, fitur, harga dinamis dari paket subscription, CTA daftar) — Blade view biasa, bukan Livewire (karena landing page statis tidak butuh reaktivitas)
- [x] Halaman Pengaturan Sekolah (logo sekolah + kabupaten, identitas, kop surat, kontak, ganti password)

---

## FASE 11 — Testing & Polish
- [x] Test alur end-to-end: upload BPU → upload transaksi → mapping → generate surat (ditest mandiri, berjalan normal)
- [x] Cek edge case: barang belum pernah ada BPU tapi diminta (harus ditolak/warning)
- [x] Cek edge case: Excel format salah (kolom hilang, dsb) — pesan error jelas
- [x] Responsive check (mobile, karena panel sekolah kemungkinan diakses admin sekolah dari HP juga)

---

## FASE 12 — Deployment ke Shared Hosting

**Status: DITUNDA** — dikerjakan setelah Fase 23–28 (v2.0) selesai dan lolos test lokal.
- [ ] Siapkan `.env` produksi (DB, APP_URL, dan — bila Fase 29 dikerjakan — kunci produksi iPaymu)
- [ ] Build asset (`npm run build`)
- [ ] Upload via Git deploy atau manual zip ke cPanel
- [ ] Setup database di cPanel (phpMyAdmin), import struktur
- [ ] Jalankan migration produksi (`php artisan migrate --force`)
- [ ] Setup document root kalau shared hosting (arahkan ke folder `public`, atau pakai trik `.htaccess` kalau nggak bisa ubah document root)
- [ ] Setup queue worker (kalau shared hosting support, atau pakai `sync` driver kalau tidak ada akses cron/worker)
- [ ] Setup cron job untuk Laravel Scheduler (`* * * * * php /path/artisan schedule:run`) — dipakai pengingat langganan (Fase 24)
- [ ] Setup SSL (biasanya sudah include di cPanel — AutoSSL)
- [ ] Install Laravel Socialite + setup Google OAuth (buat credentials di Google Cloud Console dengan redirect URI domain produksi, misal `https://domainkamu.com/auth/google/callback`)
- [ ] Tambah toggle "Login dengan Google" di halaman login (logic: kalau email sudah terdaftar via email+password, link ke akun yang sama — bukan bikin akun duplikat)

---

## FASE 13 — Styling Ulang (Pines UI)

Semua fitur udah jalan fungsional, sekarang polish visual — pakai pola Pines UI (Alpine.js + Tailwind, copy-paste component style), tema tetap zinc.

- [x] Layout shell dashboard: sidebar gelap dengan grouping menu, responsive mobile overlay, dashboard diisi kartu statistik data asli (bukan placeholder Breeze)
- [x] Redesign halaman auth (login, register) — split-screen, card rounded, aksen emerald
- [x] Redesign landing page — hero gelap, fitur dengan icon, pricing card, CTA section
- [ ] Polish halaman CRUD satu-satu (table, form, empty state) — dikerjain bertahap sesuai prioritas

---

## FASE 14 — Revisi Manajemen Stok & Transaksi (hasil testing mandiri)

Ditemukan pas testing Fase 11: modul Persediaan/Transaksi masih kurang lengkap buat operasional harian (nggak ada edit/delete, bug perhitungan ledger, dll). Total 11 poin revisi.

### 14.1 — Fix bug ledger (prioritas tertinggi, mendasari semua yang lain)
- [x] Refactor `PersediaanService`: cutoff tanggal konsisten di totalMasuk/totalKoreksi/totalKeluar (bukan cuma totalKeluar doang)
- [x] Tie-breaker pakai `created_at`, bukan `id` (biar valid lintas tabel)
- [x] Method baru: `sisaSaatIni()` pakai cutoff `now()`, terpisah jelas dari `sisaSebelumTransaksi()`

### 14.2 — Master Barang: field tambahan
- [x] Tambah kolom `spesifikasi_default` (migration + form create/edit + template excel §7.1)

### 14.3 — Penerimaan Barang (BPU): CRUD lengkap
- [x] Form Tambah manual (dynamic multi-item, tanggal bebas)
- [x] Form Edit
- [x] Delete + warning kalau berdampak ke transaksi yang udah pakai barang itu (bikin minus)

### 14.4 — Transaksi Keluar: CRUD lengkap + fitur baru
- [x] Form Tambah manual (dynamic multi-item, tanggal bebas, spesifikasi opsional, combobox search pihak peminta)
- [x] Form Edit (nomor surat tidak berubah kalau statusnya udah "selesai")
- [x] Delete + validasi
- [x] Tab filter Draft / Selesai / Semua di halaman daftar
- [x] Action per status: Draft (mapping+generate), Selesai (edit/delete/download ulang)
- [x] Warning stok tidak cukup (create/edit manual maupun mapping draft) + tombol shortcut ke edit BPU terkait
- [x] Combobox search buat dropdown pihak peminta (ganti `<select>` polos)

### 14.5 — Import Excel Transaksi Keluar: kolom & logic baru
- [x] Kolom "Spesifikasi" jadi opsional di reader/validasi
- [x] Kolom baru: Nama Peminta, Jabatan Peminta (opsional) — auto-mapping ke Pegawai (kombinasi nama+jabatan, exact match)
- [x] Notifikasi transaksi mana yang gagal auto-mapping
- [x] Validasi: warning kalau Nama Peminta beda-beda dalam 1 Nomor Referensi
- [x] Kolom baru: Nomor NPB (opsional) — override auto-generate buat data historis
- [x] Update template excel §7.3 (download template)

### 14.6 — Penomoran: hybrid auto-generate + override
- [x] `NomorSuratService`: skip generate kalau `nomor_npb` udah diisi manual dari excel
- [x] Field "Nomor Urut Terakhir" jadi editable di halaman Pengaturan Sekolah

### 14.7 — Koreksi Stok: reposisi (dokumentasi/UX, bukan perubahan skema)
- [x] Update helper text di form Koreksi Stok, perjelas ini khusus kasus fisik (rusak/hilang/opname), bukan buat benerin salah input lagi

## v1.1 — Perubahan Arah Produk (lihat PRD.md §12-13 untuk detail keputusan)

### 15 — Tahun Anggaran (fondasi, prioritas tertinggi di v1.1)
- [x] Migration: tabel `tahun_anggaran` (sekolah_id, tahun, nomor_urut_terakhir, is_aktif; unique sekolah_id+tahun)
- [x] Migration: tambah kolom `tahun_anggaran_id` ke master_barang, pegawai, barang_masuk, transaksi, koreksi_stok
- [x] Migration: hapus `nomor_urut_terakhir` dari `sekolah` (udah pindah ke tahun_anggaran)
- [x] Data seeding/backfill: bikinin 1 tahun anggaran default per sekolah existing, assign semua data lama ke situ (nomor_urut_terakhir lama ikut pindah nilainya)
- [x] `NomorSuratService`: pakai `tahun_anggaran.nomor_urut_terakhir` (bukan lagi `sekolah.nomor_urut_terakhir`)
- [x] Middleware/helper: resolve "tahun anggaran aktif" dari session, fallback ke tahun anggaran `is_aktif` terbaru
- [x] Scope semua query (master barang, pegawai, BPU, transaksi, koreksi stok) by tahun anggaran aktif
- [x] Halaman Pengaturan Sekolah: pindahkan field "Nomor Urut Terakhir" (Fase 14.6) supaya ngedit punya tahun anggaran aktif, bukan sekolah

### 16 — NPSN Unik + Navigasi Dropdown
- [x] Validasi unique `kode_sekolah` di form Lengkapi Profil & Pengaturan Sekolah
- [x] Migration: unique constraint di kolom `sekolah.kode_sekolah`
- [x] Dropdown Tahun Anggaran di pojok kanan dashboard (pilih dari tahun anggaran yang sudah dibuka superadmin — tidak ada opsi bikin baru di sisi sekolah)
- [x] Dropdown Profil di pojok kanan dashboard (link Pengaturan Sekolah + tombol Logout), hapus link lama di tempat sebelumnya

### 17 — Rapikan Master Barang, Barang Masuk & Pegawai
- [x] Sort per kolom di index Master Barang, Barang Masuk, dan Pegawai
- [x] Filter (kategori/kata kunci) di index Master Barang, Barang Masuk, dan Pegawai
- [x] Ganti pagination view default Laravel ke view custom (fix tampilan gelap di tema terang) — berlaku di ketiganya
- [x] Rapikan tampilan halaman Upload (step upload & review) Master Barang dan Barang Masuk

### 18 — Transaksi Keluar: Sederhanakan UI
- [x] Hapus sistem tab Draft/Selesai/Semua, gabung jadi 1 daftar dengan badge status (badge udah ada)
- [x] Samakan fitur tampilan (sort/filter/pagination) dengan Barang Masuk (Fase 17)
- [x] Rapikan tampilan halaman Upload Transaksi Keluar (step upload & review)

### 19 — Dashboard v2
- [x] Install Chart.js (atau chart wrapper yang kompatibel Livewire/Volt)
- [x] Chart: tren Barang Masuk vs Transaksi Keluar per bulan
- [x] Chart: top 5 barang paling sering keluar
- [x] Info: jumlah transaksi Draft vs Selesai
- [x] Alert: barang dengan sisa stok menipis
- [x] Section info donasi (ambil dari `rekening_donasi`, Fase 20)

### 20 — Panel Admin: Tahun Anggaran, Pengaturan Aplikasi & Donasi
- [x] Filament resource/action: "Buka Tahun Anggaran Baru" — bikin 1 baris tahun_anggaran baru untuk SEMUA sekolah sekaligus (loop semua sekolah, insert tahun_anggaran baru dengan nomor_urut_terakhir=0, set is_aktif lama jadi false)
- [x] Migration: tabel `app_settings` (singleton) dan `rekening_donasi`
- [x] Filament resource: Pengaturan Aplikasi (nama aplikasi, upload logo aplikasi)
- [x] Filament resource: Rekening Donasi (CRUD, upload foto bukti/QRIS)
- [x] Landing page & dashboard baca nama/logo aplikasi dari `app_settings` (bukan hardcoded)

### 20.1 — Revisi: Status Hold/Aktif Tahun Anggaran (lihat PRD §12.3.1)
- [x] Migration: ganti `tahun_anggaran.is_aktif` (boolean) jadi `status` enum('hold','aktif')
- [x] "Buka Tahun Anggaran Baru" cuma bikin status Hold, TIDAK auto-aktifin (biar nggak ganggu operasional sekolah yang lagi jalan)
- [x] Aksi baru "Aktifkan untuk Semua Sekolah" per tahun — terpisah dari "buka", ini yang beneran mindahin status aktif
- [x] Halaman admin nampilin daftar/ringkasan semua tahun anggaran yang pernah dibuka + badge status
- [x] Rollback: aktifin tahun lama lagi kalau kepencet salah aktifin tahun yang belum waktunya

### 21 — Pengaturan Sekolah: Layout 2 Kolom
- [x] Reflow form jadi 2 kolom di desktop (identitas sekolah | kop surat & penomoran), tetap 1 kolom di mobile

### 22 — Landing Page v2
- [x] Desain ulang dari nol: hero, fitur, ajakan coba gratis, section donasi

### 22.1 — Video Tutorial (playlist YouTube) di Landing Page
- [x] Migration + model `VideoTutorial` (judul, deskripsi, url_youtube, urutan) — ID YouTube diekstrak otomatis dari berbagai bentuk link (watch/share/embed)
- [x] Filament resource CRUD (pola sama kayak Rekening Donasi) — bisa lebih dari 1 video (playlist)
- [x] Section di landing page: embed player YouTube beneran per video + judul & deskripsi, urut sesuai `urutan`, section disembunyikan total kalau belum ada video

Detail command tiap fase (composer require spesifik, artisan make:model, dst) akan saya tulis lengkap pas kita mulai fase itu.

---

## v2.0 — Langganan Triwulan (lihat `doc/LANGGANAN.md` untuk detail keputusan)

Cara pakai: kerjakan **satu fase per sesi**, jalankan `php artisan test` sebelum lanjut ke fase berikutnya, lalu centang dan commit.

### 23 — Fondasi & Revisi Cepat (tidak bergantung pada pembayaran)
- [ ] `App\Support\Triwulan` (helper tanggal ↔ triwulan) + `tests/Unit/TriwulanTest.php`
- [ ] Trait `FiltersByPeriode` + komponen `<x-filter-periode>` (pilih triwulan mengisi tanggal otomatis)
- [ ] Penerimaan Barang: filter rentang tanggal + triwulan
- [ ] Ganti nama tampilan "Transaksi Keluar" → "Pengeluaran Barang" (menu, judul, dashboard, pesan; route & tabel tetap)
- [ ] Pengeluaran Barang: filter rentang tanggal + triwulan; perbaiki pengelompokan `orWhere` pada pencarian
- [ ] Persediaan: pilihan jumlah baris (15/25/50/100)
- [ ] Pecah **Generate** (hanya nomor + status) dari **Unduh Word**; hapus Generate PDF untuk surat
- [ ] Tombol Generate / Unduh Word / Batal Generate di menu aksi baris + bar bulk
- [ ] Bulk generate dibatalkan total bila ada pihak peminta belum dipilih
- [ ] Komponen `<x-loading-overlay>` untuk Generate & Unduh
- [ ] Penomoran aman dari nomor kembar (`lockForUpdate` + `DB::transaction`)
- [ ] Perbarui test lama (`PenomoranHybridTest`, `TransaksiSederhanakanUiTest`) + `Fase23FondasiTest`

### 24A — Langganan Triwulan: inti (manual)
- [ ] Migrasi: `paket_langganan` (+ seed harga 39.000 / 129.000), `invoice`, `invoice_item`, `hak_triwulan`, kolom `sekolah.generate_percobaan_terpakai`; hapus `subscriptions` & `paket_subscription` lama
- [ ] Model `PaketLangganan`, `Invoice`, `InvoiceItem`, `HakTriwulan`; hapus model/resource Subscription lama
- [ ] `AksesTriwulanService` (harga `min(n × 39.000, 129.000)`, hak aktif, kuota percobaan, `periksaGenerate`)
- [ ] Pengunci hak triwulan + kuota di `jalankanGenerate()` (saklar `LANGGANAN_PENGUNCI_AKTIF`, default mati) + ikon gembok di tombol Generate + tautan "Beli paket"
- [ ] `InvoiceService`: buat invoice (kode unik), upload bukti, batalkan, setujui, tolak, kedaluwarsakan
- [ ] Halaman sekolah **Langganan** (4 kartu TW + hitung harga + riwayat) dan **Invoice** (rincian, rekening, upload bukti)
- [ ] Panel admin minimal: **Invoice** (Setujui / Tolak / Lihat bukti, badge jumlah menunggu verifikasi) dan **Paket & Harga**
- [ ] Perintah terjadwal `langganan:kedaluwarsakan-invoice` (harian)
- [ ] Test `Fase24LanggananTest`

### 24B — Langganan Triwulan: pelengkap
- [ ] Kwitansi PDF (dompdf) + `App\Support\Terbilang` + tombol "Unduh Kwitansi" di halaman invoice lunas
- [ ] Email: pembayaran disetujui (+ lampiran kwitansi) dan bukti ditolak; gagal kirim tidak menggagalkan aksi
- [ ] Pengingat terjadwal `langganan:kirim-pengingat`: invoice hampir kedaluwarsa, invoice menunggu verifikasi > 24 jam (admin), draft belum bisa di-generate
- [ ] Hapus `SuratPdfGenerator` + view `pdf/surat.blade.php` (dompdf tetap dipakai kwitansi)
- [ ] Test `Fase24BNotifikasiTest`, `TerbilangTest`

### 25 — Panel Admin v2
- [ ] Migrasi `users.last_login_at` + listener event Login (`CatatLoginTerakhir`)
- [ ] Resource **Sekolah** (lihat saja): hitungan aktivitas & langganan, filter, halaman detail, ekspor CSV; relasi `Sekolah::transaksi()`
- [ ] Resource **User** diperluas: sekolah/NPSN, daftar via, email terverifikasi, terakhir login, filter, ekspor CSV
- [ ] Resource **Hak Triwulan**: Beri Hak / Cabut / Aktifkan kembali (`AksesTriwulanService::berikanHak`, `cabutHak`, `aktifkanKembaliHak`)
- [ ] `InvoiceResource` direfaktor: aksi Bukti/Setujui/Tolak jadi method static agar dipakai ulang widget
- [ ] Dashboard admin: statistik, invoice menunggu verifikasi, grafik pendaftaran & pendapatan, calon pembeli, belum onboarding; widget bawaan Filament dimatikan
- [ ] Menu dikelompokkan (Sekolah & User · Keuangan · Konten · Sistem); "Rekening Donasi" → "Rekening Pembayaran"
- [ ] `App\Support\EksporCsv` (BOM UTF-8 + perlindungan CSV injection)
- [ ] Test `Fase25AdminV2Test`

### 26 — Banner
- [ ] Migrasi + model `Banner` (scope `tayang`, `linkAman()`, hapus file lama saat diganti/dihapus)
- [ ] Filament resource Banner (grup Konten): upload desktop 1600×400 & ponsel 800×600 (dimensi persis, maks 1 MB, tanpa SVG), lokasi, urutan tarik-lepas, jadwal tayang, status
- [ ] Komponen `<x-banner-slider>`: `<picture>` responsif, slider otomatis 5 detik bila > 1 banner, JavaScript biasa
- [ ] Dipasang di dashboard sekolah dan landing page
- [ ] Test `Fase26BannerTest`

### 27 — Landing Page v3
- [ ] `LandingController` (menggantikan closure di route); harga dibaca dari katalog `paket_langganan`
- [ ] Bagian Harga (Triwulan & Tahunan + label hemat), Cara Berlangganan (4 langkah), FAQ (`<details>`)
- [ ] Promo sekolah lama dari `config('langganan.promo')` (blok promo, badge hero, butir FAQ)
- [ ] Klaim lama diganti ("100% gratis", donasi, "Word & PDF"); bagian donasi dihapus; navbar punya tautan bagian
- [ ] Nomor rekening tidak ditampilkan publik (hanya di halaman invoice)
- [ ] Test `Fase27LandingTest`

### 28 — Aturan Harga Baru (gratis TW1–TW3 2026, TW4 2026 berbayar)
- [ ] Jendela gratis berbasis aturan: `AksesTriwulanService::gratisBerdasarkanAturan` + config `langganan.gratis` (env `LANGGANAN_GRATIS_TAHUN`, `LANGGANAN_GRATIS_SAMPAI_TW`)
- [ ] Dipakai di: pengunci generate (tanpa kuota), invoice (triwulan gratis ditolak), kartu halaman Langganan, gembok di Pengeluaran Barang, pengingat draft
- [ ] Pengunci aktif secara bawaan (`LANGGANAN_PENGUNCI_AKTIF=true`); `phpunit.xml` mematikannya + jendela gratis agar test tidak bergantung pada tanggal
- [ ] Landing page: teks gratis dari config (blok info, badge hero, FAQ); config `promo` lama dihapus
- [ ] Perintah `langganan:beri-hak-gratis-2026` dibatalkan (tidak ada sekolah lama)
- [ ] Test `Fase28AturanHargaTest`

### 29 — Menu Langganan: QRIS & Konfirmasi WhatsApp
- [ ] Gambar QRIS besar di atas, keterangan di bawah; perbesar (lightbox), unduh, salin nominal, salin nomor rekening
- [ ] Rekening Pembayaran: nomor rekening dan atas nama boleh kosong (entri QRIS saja); label admin diperbarui
- [ ] Tombol konfirmasi WhatsApp (`LANGGANAN_WHATSAPP`) setelah upload bukti dan di riwayat invoice berstatus menunggu verifikasi (`App\Support\KonfirmasiWhatsapp`)
- [ ] Bukti transfer di disk privat + tautan bertanda tangan (`bukti.invoice`); tombol Lihat Bukti admin memakai tautan bertanda tangan
- [ ] Email instan ke admin saat bukti diunggah
- [ ] Test `Fase29LanggananUiTest`; test Fase 24 disesuaikan ke disk privat

### 30 — Registrasi Ulang yang Rapi
- [ ] Wizard registrasi 3 langkah (data sekolah, kontak, pengaturan surat + nomor urut terakhir); NPSN 8 digit; WhatsApp & email wajib; nomor WA dinormalisasi (`App\Support\NomorTelepon`)
- [ ] `Sekolah::kelengkapan()` + scope `profilBelumLengkap`; Pengaturan Sekolah memvalidasi & menormalkan WhatsApp
- [ ] Admin: kolom Profil, filter profil belum lengkap, aksi Hubungi WhatsApp, kelengkapan di halaman detail
- [ ] Pengingat registrasi belum selesai (2 & 6 hari) — `sekolah:ingatkan-onboarding`
- [ ] Test `Fase30OnboardingTest`; test onboarding lama disesuaikan

### 31 — Dashboard Sekolah Baru
- [ ] 4 kartu dengan keterangan kecil, kartu Nomor Surat Terakhir & Langganan, donat Draft vs Selesai, Surat Terakhir, checklist, aksi cepat; hapus stok menipis, tren, top 5, "Dukung Kami"

### 32 — Panduan Peluncuran Ulang & Backup
- [ ] `doc/PELUNCURAN.md`: `.env` produksi (timezone, locale, SMTP), langkah pasang, data awal admin, cron, backup & pemulihan, uji menyeluruh, draf pengumuman, tabel masalah umum
- [ ] Backup otomatis `sistem:backup` (dump DB + arsip unggahan/bukti, retensi, salinan remote opsional, email peringatan bila gagal), terjadwal 02:30
- [ ] Pengaman produksi: `DB::prohibitDestructiveCommands` memblokir `migrate:fresh`/`refresh`/`reset`/`rollback` dan `db:wipe` saat `APP_ENV=production`
- [ ] `.env.example`: variabel backup dan akun admin awal
- [ ] Test `Fase32BackupTest`

### 33 — Landing Page dari Desain Figma / HTML buatan sendiri
- [ ] Sinkronkan HTML ke Blade, teks konten (FAQ, harga) disesuaikan dengan versi sistem

### 34 — iPaymu (opsional, setelah manual berjalan)
- [ ] Baca dokumentasi API & biaya iPaymu; pastikan verifikasi signature webhook
- [ ] Integrasi create payment + webhook → memicu persetujuan invoice yang sama
