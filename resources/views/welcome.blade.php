@php
    // Satu pembacaan; false pada argumen ketiga = jangan laporkan kegagalan ini (sudah pasti terjadi saat DB mati).
    $pengaturan = rescue(fn() => \App\Models\AppSettings::current(), null, false);
    $namaApp = $pengaturan?->nama_aplikasi ?: 'Surat Kita';
    $logoApp = $pengaturan?->logo_aplikasi;
    $nomorWa = rescue(fn() => \App\Support\NomorTelepon::normalisasi(config('langganan.whatsapp')), null, false);
@endphp

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#059669">
    <title>{{ $namaApp }} — Generate Surat NPB/SPB/SPPB Otomatis</title>
    @include('partials.head-meta', ['namaSitus' => $namaApp, 'judul' => $namaApp, 'noindex' => true])

    {{-- Tailwind tetap dimuat karena komponen <x-banner-slider> memakainya. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Gaya desain landing. Semua selector di dalamnya diawali ".ls" (lihat <div class="ls"> di bawah). --}}
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
</head>

<body class="antialiased">
    <div class="ls">

        {{-- PENGUMUMAN: teks gratis dibentuk dari config('langganan.gratis'), bukan ditulis tangan --}}
        <div class="announcement">
            @if ($gratis['tampil'])
                🎉 Gratis untuk {{ $gratis['rentang'] }} | Sekolah yang sudah daftar sebelumnya diharapkan daftar ulang.
            @else
                🎉 Coba gratis: {{ config('langganan.kuota_percobaan') }} generate surat tanpa biaya
            @endif
        </div>

        {{-- NAVBAR --}}
        <header class="navbar">
            <div class="wrap nav-inner">
                <x-app-logo class="font-bold text-lg" />
                <nav class="nav-links" aria-label="Navigasi utama">
                    <a href="#fitur">Fitur</a>
                    @if ($videoTutorial->isNotEmpty())
                        <a href="#tutorial">Tutorial</a>
                    @endif
                    @if ($harga)
                        <a href="#harga">Harga</a>
                    @endif
                    <a href="#faq">FAQ</a>
                </nav>
                <div class="nav-actions">
                    <a class="login" href="{{ route('login') }}">Masuk</a>
                    <a class="btn btn-primary" href="{{ route('register') }}">Daftar</a>
                </div>
            </div>
        </header>

        <main id="beranda">
            {{-- HERO --}}
            <section class="hero">
                <div class="wrap hero-grid">
                    <div>
                        <div class="eyebrow"><span class="eyebrow-dot"></span> Administrasi persediaan sekolah lebih
                            praktis
                        </div>
                        <h1>Urus Persediaan &amp; Surat Sekolah,<br><span>Bukan Ketikan Berulang.</span></h1>
                        <p class="hero-copy">Upload data barang masuk &amp; permintaan dari Excel, sistem urus sisanya —
                            hitung sisa persediaan, nomor surat, sampai jadi dokumen NPB, SPB, dan SPPB siap tanda
                            tangan.
                        </p>
                        <div class="hero-actions">
                            <a class="btn btn-primary" href="{{ route('register') }}">Mulai Coba Gratis <span
                                    aria-hidden="true">→</span></a>
                            <a class="btn btn-outline" href="#fitur">Lihat Fitur</a>
                        </div>
                        <p class="microcopy">Sekolah baru dapat <strong>{{ config('langganan.kuota_percobaan') }}
                                generate
                                surat gratis</strong> untuk mencoba. Tanpa kartu kredit.</p>
                    </div>

                    {{-- Ilustrasi dashboard (contoh tampilan, angkanya hanya contoh) --}}
                    <div class="mockup-wrap" aria-label="Ilustrasi dashboard {{ $app->nama_aplikasi }}">
                        <div class="mockup-glow"></div>
                        <div class="dashboard">
                            <div class="dash-top">
                                <div class="dash-title">Ringkasan Persediaan</div>
                                <span class="dash-pill">Contoh tampilan</span>
                            </div>
                            <div class="dash-stats">
                                <div class="stat"><small>Total Jenis Barang</small><strong>128</strong><em>↑ Data
                                        tercatat</em>
                                </div>
                                <div class="stat"><small>Transaksi Masuk</small><strong>46</strong><em>Periode
                                        berjalan</em>
                                </div>
                                <div class="stat"><small>Surat Dibuat</small><strong>32</strong><em>NPB · SPB ·
                                        SPPB</em>
                                </div>
                            </div>
                            <div class="dash-section-title">Ringkasan stok barang</div>
                            <div class="mock-row head"><span>NAMA BARANG</span><span>MASUK</span><span>SISA STOK</span>
                            </div>
                            <div class="mock-row"><b>Kertas HVS A4</b><span>120 rim</span><b>48 rim</b></div>
                            <div class="mock-row"><b>Tinta Printer</b><span>24 unit</span><b>9 unit</b></div>
                            <div class="mock-row"><b>Buku Tulis</b><span>300 pcs</span><b>125 pcs</b></div>
                            <div class="dash-section-title">Dokumen siap diunduh</div>
                            <div class="doc-strip">
                                <div class="doc"><span class="doc-icon">DOC</span><span><b>NPB</b><small>Word
                                            document</small></span></div>
                                <div class="doc"><span class="doc-icon">DOC</span><span><b>SPB</b><small>Word
                                            document</small></span></div>
                                <div class="doc"><span class="doc-icon">DOC</span><span><b>SPPB</b><small>Word
                                            document</small></span></div>
                            </div>
                        </div>
                        <div class="floating-note"><span class="check">✓</span><span>Surat berhasil dibuat<br><small
                                    style="color:#71717a;font-weight:500">Siap diunduh dalam format Word</small></span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- BANNER dari admin (menu Banner), tepat di bawah hero. Seluruh bagian tidak dirender bila tidak ada banner tayang. --}}
            @if ($adaBanner)
                <section class="banner-section" aria-label="Informasi dan promo">
                    <div class="wrap">
                        <x-banner-slider lokasi="landing" />
                    </div>
                </section>
            @endif

            {{-- FITUR --}}
            <section class="features" id="fitur">
                <div class="wrap">
                    <div class="section-head">
                        <div class="kicker">Fitur utama</div>
                        <h2>Semua yang sekolah butuh,<br>dalam satu tempat</h2>
                        <p>Nggak perlu isi surat manual lagi satu-satu. Kelola data persediaan dan dokumen sekolah
                            dengan
                            alur yang lebih ringkas.</p>
                    </div>
                    <div class="feature-grid">
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path d="M12 16V4m0 0L7 9m5-5 5 5" />
                                    <path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3" />
                                </svg></div>
                            <h3>Import &amp; Transpose Otomatis</h3>
                            <p>Upload data mentah dari Excel, sistem kelompokkan otomatis jadi transaksi siap surat.</p>
                        </article>
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" />
                                    <path d="M14 3v6h6M9 14h6M9 18h6" />
                                </svg></div>
                            <h3>Generate NPB, SPB &amp; SPPB</h3>
                            <p>Satu klik beri nomor tiga surat sekaligus, lalu unduh dalam format Word — bisa satuan
                                atau
                                bulk.</p>
                        </article>
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path d="M3 3v18h18" />
                                    <path d="m7 14 4-4 3 3 6-7" />
                                </svg></div>
                            <h3>Ledger Persediaan Real-Time</h3>
                            <p>Sisa stok dihitung otomatis dari riwayat penerimaan &amp; pengeluaran barang, lengkap
                                dengan
                                riwayat per barang.</p>
                        </article>
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <rect x="3" y="3" width="18" height="18" rx="2" />
                                    <path d="M8 16v-4m4 4V7m4 9v-6" />
                                </svg></div>
                            <h3>Dashboard Ringkas</h3>
                            <p>Pantau draft dan surat selesai, nomor surat terakhir, dan status langganan dalam satu
                                layar,
                                lengkap dengan panduan langkah awal.</p>
                        </article>
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <rect x="3" y="4" width="18" height="17" rx="2" />
                                    <path d="M16 2v4M8 2v4M3 10h18M8 14h3" />
                                </svg></div>
                            <h3>Rapi per Tahun Anggaran</h3>
                            <p>Data dan nomor surat otomatis terpisah tiap tahun anggaran — nggak akan tercampur dengan
                                tahun
                                sebelumnya.</p>
                        </article>
                        <article class="feature-card">
                            <div class="feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                                </svg></div>
                            <h3>Biaya Transparan</h3>
                            <p>Bayar hanya untuk triwulan yang kamu butuhkan. Input data, stok, dan arsip selalu gratis
                                dan
                                tidak pernah dikunci.</p>
                        </article>
                    </div>
                </div>
            </section>

            {{-- VIDEO TUTORIAL (playlist dari menu admin "Video Tutorial"; bagian ini hilang total bila belum ada video) --}}
            @if ($videoTutorial->isNotEmpty())
                @php $videoPertama = $videoTutorial->first(); @endphp
                <section class="tutorial-section" id="tutorial">
                    <div class="wrap">
                        <div class="section-head">
                            <div class="kicker">📺 Video Tutorial</div>
                            <h2>Belajar Pakai Sistem Ini dari Video</h2>
                            <p>Panduan langkah demi langkah, dari upload data sampai generate surat. Pilih video yang
                                ingin
                                kamu pelajari dari playlist berikut.</p>
                        </div>
                        <div class="tutorial-layout">
                            <div class="video-panel">
                                <div class="video-screen" id="tutorial-player" aria-label="Pemutar video tutorial">
                                    @if ($videoPertama->embed_url)
                                        <iframe src="{{ $videoPertama->embed_url }}?rel=0"
                                            title="{{ $videoPertama->judul }}" loading="lazy"
                                            allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                            allowfullscreen></iframe>
                                    @else
                                        <div class="video-empty">
                                            <div class="video-play-icon">▶</div>
                                            <strong>{{ $videoPertama->judul }}</strong>
                                            <span>Link video ini belum bisa dibaca. Silakan hubungi admin.</span>
                                        </div>
                                    @endif
                                </div>
                                <div class="video-info">
                                    <div class="video-meta"><span class="meta-dot" aria-hidden="true"></span><span
                                            id="video-category">VIDEO 1 DARI {{ $videoTutorial->count() }}</span>
                                    </div>
                                    <h3 id="video-title">{{ $videoPertama->judul }}</h3>
                                    <p id="video-description">{{ $videoPertama->deskripsi }}</p>
                                </div>
                            </div>

                            <aside class="playlist-panel" aria-label="Daftar video tutorial">
                                <div class="playlist-head"><strong>Daftar Video</strong><span
                                        class="playlist-count">{{ $videoTutorial->count() }} VIDEO</span></div>
                                <div class="playlist-list" id="playlist-list">
                                    @foreach ($videoTutorial as $i => $video)
                                        <button class="playlist-item" type="button"
                                            data-index="{{ $i + 1 }}" data-title="{{ $video->judul }}"
                                            data-desc="{{ $video->deskripsi }}" data-embed="{{ $video->embed_url }}"
                                            aria-current="{{ $i === 0 ? 'true' : 'false' }}">
                                            <span class="playlist-number">{{ $i + 1 }}</span>
                                            <span>
                                                <span class="playlist-title">{{ $video->judul }}</span>
                                                @if ($video->deskripsi)
                                                    <span class="playlist-subtitle">{{ $video->deskripsi }}</span>
                                                @endif
                                            </span>
                                            <span class="playlist-duration">Putar</span>
                                        </button>
                                    @endforeach
                                </div>
                                <p class="playlist-note">Pilih judul video untuk melihat materi yang ingin dipelajari.
                                </p>
                            </aside>
                        </div>
                    </div>
                </section>
            @endif

            {{-- HARGA (dibaca dari katalog di menu admin "Paket & Harga") --}}
            @if ($harga)
                <section class="pricing" id="harga">
                    <div class="wrap">
                        <div class="section-head">
                            <div class="kicker">Harga berlangganan</div>
                            <h2>Harga sederhana, per triwulan</h2>
                            <p>Laporan persediaan dibuat tiap triwulan, jadi kamu bayar hanya saat membutuhkannya.</p>
                        </div>

                        @if ($gratis['tampil'])
                            <div class="promo">
                                <div class="promo-icon">🎉</div>
                                <div>
                                    <strong>Gratis: {{ $gratis['rentang'] }}</strong>
                                    <p>Laporan untuk periode itu bisa dibuat <strong style="display:inline">tanpa
                                            biaya</strong> dan tanpa batas waktu. Mulai
                                        {{ $gratis['mulai_berbayar'] }},
                                        pembuatan surat memakai paket di bawah ini.</p>
                                </div>
                            </div>
                        @endif

                        <div class="price-grid">
                            <article class="price-card">
                                <div class="plan-name">Triwulan</div>
                                <p class="plan-desc">Beli satu atau beberapa triwulan sesuai kebutuhan.</p>
                                <div class="price">Rp{{ number_format($harga['triwulan'], 0, ',', '.') }} <span>/
                                        triwulan</span></div>
                                {{-- baris ini ada di kedua kartu supaya garis pemisah, daftar, dan tombol sejajar --}}
                                <div class="equiv muted">Bayar hanya saat dibutuhkan</div>
                                <div class="plan-rule"></div>
                                <ul class="check-list">
                                    <li>Generate NPB, SPB &amp; SPPB untuk 1 triwulan</li>
                                    <li>Unduh Word tanpa batas</li>
                                    <li>Import Excel, ledger persediaan, dashboard</li>
                                    <li>Kwitansi pembayaran (PDF)</li>
                                </ul>
                                <a class="btn btn-outline" href="{{ route('register') }}">Mulai Coba Gratis</a>
                            </article>

                            <article class="price-card featured">
                                @if ($harga['hemat'] > 0)
                                    <span class="popular">Hemat
                                        Rp{{ number_format($harga['hemat'], 0, ',', '.') }}</span>
                                @endif
                                <div class="plan-name">Tahunan</div>
                                <p class="plan-desc">Satu Tahun Anggaran penuh (4 triwulan sekaligus).</p>
                                <div class="price">Rp{{ number_format($harga['tahunan'], 0, ',', '.') }} <span>/
                                        tahun
                                        anggaran</span></div>
                                <div class="equiv">≈
                                    Rp{{ number_format($harga['per_triwulan_tahunan'], 0, ',', '.') }} per
                                    triwulan</div>
                                <div class="plan-rule"></div>
                                <ul class="check-list">
                                    <li>Generate surat untuk 4 triwulan</li>
                                    <li>Unduh Word tanpa batas</li>
                                    <li>Import Excel, ledger persediaan, dashboard</li>
                                    <li>Kwitansi pembayaran (PDF)</li>
                                </ul>
                                <a class="btn btn-primary" href="{{ route('register') }}">Mulai Coba Gratis</a>
                            </article>
                        </div>
                        <p class="price-note">Sekolah baru mendapat {{ config('langganan.kuota_percobaan') }} generate
                            surat
                            gratis untuk mencoba. Input data, stok, dan arsip tetap gratis dan tidak pernah dikunci.</p>
                    </div>
                </section>

                {{-- CARA BERLANGGANAN --}}
                <section class="steps" id="cara-berlangganan">
                    <div class="wrap">
                        <div class="section-head">
                            <div class="kicker">Proses berlangganan</div>
                            <h2>Cara berlangganan</h2>
                            <p>Empat langkah, pembayaran lewat transfer bank.</p>
                        </div>
                        @php
                            $langkahLangganan = [
                                [
                                    'Input data seperti biasa',
                                    'Catat penerimaan dan pengeluaran barang. Bagian ini selalu gratis.',
                                ],
                                [
                                    'Pilih triwulan',
                                    'Saat mau generate surat, buka menu Langganan, centang triwulan yang dibutuhkan, lalu buat invoice.',
                                ],
                                [
                                    'Transfer & upload bukti',
                                    'Transfer sesuai nominal di invoice (ada kode unik di belakangnya), lalu unggah bukti transfer.',
                                ],
                                [
                                    'Aktif & kwitansi',
                                    'Setelah diverifikasi admin, triwulan langsung aktif dan kwitansi PDF dikirim ke emailmu.',
                                ],
                            ];
                        @endphp
                        <div class="step-grid">
                            @foreach ($langkahLangganan as $i => $langkah)
                                <article class="step">
                                    <div class="step-number">{{ $i + 1 }}</div>
                                    <h3>{{ $langkah[0] }}</h3>
                                    <p>{{ $langkah[1] }}</p>
                                </article>
                            @endforeach
                        </div>
                        <div class="note">Nomor rekening tujuan ditampilkan di halaman invoice setelah kamu membuat
                            pesanan,
                            supaya setiap transfer bisa dicocokkan dengan invoice-nya.</div>
                    </div>
                </section>
            @endif

            {{-- FAQ (pakai <details> bawaan HTML, tanpa JavaScript) --}}
            <section id="faq">
                <div class="wrap">
                    <div class="section-head">
                        <div class="kicker">Pusat bantuan</div>
                        <h2>Pertanyaan yang sering diajukan</h2>
                        <p>Masih ada yang ingin diketahui? Temukan jawabannya di sini.</p>
                    </div>
                    @php
                        $daftarFaq = [
                            [
                                'Apa yang berbayar, apa yang gratis?',
                                'Yang berbayar hanya tombol Generate surat, dihitung per triwulan. Input data, perhitungan stok, dashboard, dan mengunduh surat yang sudah di-generate tidak dikunci.',
                            ],
                            [
                                'Kalau saya tidak berlangganan, apakah data saya hilang?',
                                'Tidak. Data sekolah tidak pernah dikunci atau dihapus karena belum berlangganan. Kamu tetap bisa menginput dan melihat semuanya; yang tertahan hanya pembuatan nomor surat untuk triwulan yang belum dibeli.',
                            ],
                            [
                                'Triwulan mana yang dihitung?',
                                'Triwulan dari tanggal transaksi, bukan kapan tombol Generate ditekan. Jadi laporan TW1 yang baru dibuat di bulan April atau Mei tetap bisa di-generate selama TW1 sudah dibeli.',
                            ],
                            [
                                'Kenapa harganya per triwulan?',
                                'Karena sekolah membuat laporan persediaan tiap triwulan. Kamu hanya membayar untuk triwulan yang benar-benar dibuatkan suratnya.',
                            ],
                            [
                                'Bisa membeli sebagian triwulan saja?',
                                'Bisa. Pilih satu atau beberapa triwulan. Kalau membeli semua sisa triwulan sekaligus, harganya otomatis tidak melebihi harga Tahunan.',
                            ],
                            [
                                'Bagaimana cara membayar dan kapan aktif?',
                                'Transfer bank sesuai nominal invoice, lalu upload bukti. Admin memverifikasi (biasanya maksimal 1×24 jam kerja); setelah itu triwulan langsung aktif. Invoice berlaku ' .
                                config('langganan.jatuh_tempo_hari') .
                                ' hari.',
                            ],
                            [
                                'Apakah ada kwitansi?',
                                'Ada. Kwitansi PDF dikirim otomatis ke email setelah pembayaran diverifikasi, dan bisa diunduh lagi dari halaman invoice.',
                            ],
                        ];
                    @endphp
                    <div class="faq-wrap">
                        @foreach ($daftarFaq as $faq)
                            <details>
                                <summary>{{ $faq[0] }}</summary>
                                <p>{{ $faq[1] }}</p>
                            </details>
                        @endforeach

                        @if ($gratis['tampil'])
                            <details>
                                <summary>Apa saja yang gratis?</summary>
                                <p>Laporan {{ $gratis['rentang'] }} gratis tanpa batas waktu. Mulai
                                    {{ $gratis['mulai_berbayar'] }}, pembuatan surat memakai paket berbayar. Sekolah
                                    baru juga
                                    mendapat {{ config('langganan.kuota_percobaan') }} generate surat gratis untuk
                                    mencoba.
                                </p>
                            </details>
                        @endif
                    </div>
                </div>
            </section>

            {{-- CTA --}}
            <section class="final-cta" id="daftar">
                <div class="wrap">
                    <div class="kicker" style="color:#6ee7b7">Mulai lebih praktis</div>
                    <h2>Siap hemat waktu bikin surat?</h2>
                    <p>Daftar sekarang dan coba {{ config('langganan.kuota_percobaan') }} generate surat gratis, tanpa
                        kartu
                        kredit.</p>
                    <a class="btn btn-primary" href="{{ route('register') }}">Daftar &amp; Coba Gratis <span
                            aria-hidden="true">→</span></a>
                </div>
            </section>
        </main>

        <footer>
            <div class="wrap footer-inner">
                <div><span class="footer-brand">{{ $app->nama_aplikasi }}</span><br>&copy; {{ date('Y') }}
                    {{ $app->nama_aplikasi }}. Dibuat oleh Abdul Aziz (Delix Studio).</div>
                <div><a href="#beranda">Kembali ke atas ↑</a></div>
            </div>
        </footer>
    </div>

    @if ($videoTutorial->isNotEmpty())
        <script>
            // Playlist tutorial: klik judul -> ganti pemutar & teks. Datanya dibaca dari atribut data-* tombol
            // (yang diisi server dari menu admin), jadi tidak ada daftar video yang ditulis tangan di sini.
            (function() {
                var daftar = document.getElementById('playlist-list');
                var pemutar = document.getElementById('tutorial-player');
                var judul = document.getElementById('video-title');
                var deskripsi = document.getElementById('video-description');
                var label = document.getElementById('video-category');
                if (!daftar || !pemutar) return;

                var total = daftar.querySelectorAll('.playlist-item').length;
                var awalEmbed = 'https://www.youtube.com/embed/';

                daftar.addEventListener('click', function(e) {
                    var item = e.target.closest('.playlist-item');
                    if (!item) return;

                    daftar.querySelectorAll('.playlist-item').forEach(function(el) {
                        el.setAttribute('aria-current', el === item ? 'true' : 'false');
                    });

                    // textContent (bukan innerHTML) supaya judul/deskripsi dari admin tidak pernah dijalankan sebagai HTML.
                    judul.textContent = item.dataset.title;
                    deskripsi.textContent = item.dataset.desc || '';
                    label.textContent = 'VIDEO ' + item.dataset.index + ' DARI ' + total;

                    pemutar.textContent = '';
                    var embed = item.dataset.embed || '';

                    // Hanya mau memuat alamat embed YouTube yang memang dibuat server.
                    if (embed.indexOf(awalEmbed) === 0) {
                        var frame = document.createElement('iframe');
                        frame.src = embed + '?rel=0&autoplay=1'; // autoplay boleh karena dipicu klik pengguna
                        frame.title = item.dataset.title;
                        frame.allow =
                            'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
                        frame.allowFullscreen = true;
                        pemutar.appendChild(frame);
                    } else {
                        var kosong = document.createElement('div');
                        kosong.className = 'video-empty';
                        var ikon = document.createElement('div');
                        ikon.className = 'video-play-icon';
                        ikon.textContent = '▶';
                        var teks = document.createElement('strong');
                        teks.textContent = item.dataset.title;
                        var info = document.createElement('span');
                        info.textContent = 'Link video ini belum bisa dibaca. Silakan hubungi admin.';
                        kosong.appendChild(ikon);
                        kosong.appendChild(teks);
                        kosong.appendChild(info);
                        pemutar.appendChild(kosong);
                    }
                });
            })();
        </script>
    @endif
</body>

</html>
