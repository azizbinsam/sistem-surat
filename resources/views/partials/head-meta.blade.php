{{--
    Tag <head> bersama: favicon, deskripsi, Open Graph (pratinjau saat tautan dibagikan di WhatsApp/Facebook/dll),
    dan Twitter Card. Dipakai oleh landing page, layout aplikasi, layout tamu (login/daftar), dan halaman error,
    supaya semua halaman punya ikon dan identitas yang sama dan tidak perlu menyalin tag di banyak tempat.

    Cara pakai:
      @include('partials.head-meta', [
          'namaSitus' => 'Nama aplikasi',          // wajib (isi dari Pengaturan Aplikasi; di halaman error: hasil rescue())
          'judul'     => 'Judul untuk pratinjau',  // opsional
          'deskripsi' => 'Deskripsi singkat',      // opsional (ideal 120-160 karakter)
          'kanonik'   => url('/'),                 // opsional: alamat resmi halaman; dipakai juga sebagai og:url
          'noindex'   => true,                     // opsional: minta mesin pencari TIDAK mengindeks halaman ini
      ])

    Berkas gambar ada di folder public/ dan bisa diganti kapan saja dengan nama yang sama:
      favicon.ico (16/32/48 px), favicon-32x32.png, icon-192.png, apple-touch-icon.png (180x180), og-image.png (1200x630).
--}}
@php
    $namaSitus = $namaSitus ?? 'Surat Kita';
    $judul = $judul ?? $namaSitus;
    $deskripsi = $deskripsi ?? 'Kelola persediaan dan generate surat NPB, SPB, SPPB otomatis dari data Excel untuk sekolah. Unduh format Word, harga per triwulan, coba gratis.';
    $noindex = $noindex ?? false;

    // Tambahan ?v=<waktu ubah berkas>: saat Anda mengganti gambar, alamatnya ikut berubah sehingga browser,
    // Cloudflare, dan pratinjau media sosial memuat yang baru, bukan salinan lama yang tersimpan.
    $versi = function (string $berkas): string {
        $path = public_path($berkas);
        return url('/' . $berkas) . (is_file($path) ? '?v=' . filemtime($path) : '');
    };
    $gambarOg = $versi('og-image.png');
@endphp
<link rel="icon" href="{{ $versi('favicon.ico') }}" sizes="48x48">
<link rel="icon" type="image/png" sizes="32x32" href="{{ $versi('favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ $versi('icon-192.png') }}">
<link rel="apple-touch-icon" href="{{ $versi('apple-touch-icon.png') }}">
<meta name="theme-color" content="#059669">

<meta name="description" content="{{ $deskripsi }}">
@if (!empty($kanonik))
    <link rel="canonical" href="{{ $kanonik }}">
@endif
@if ($noindex)
    <meta name="robots" content="noindex, nofollow">
@endif

<meta property="og:type" content="website">
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="{{ $namaSitus }}">
<meta property="og:title" content="{{ $judul }}">
<meta property="og:description" content="{{ $deskripsi }}">
<meta property="og:url" content="{{ $kanonik ?? url()->current() }}">
<meta property="og:image" content="{{ $gambarOg }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $namaSitus }}: kelola persediaan dan generate surat NPB, SPB, SPPB otomatis">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $judul }}">
<meta name="twitter:description" content="{{ $deskripsi }}">
<meta name="twitter:image" content="{{ $gambarOg }}">
