{{--
    Kerangka bersama semua halaman error (401, 403, 404, 419, 429, 500, 503, dan cadangan 4xx/5xx).

    Sengaja BERDIRI SENDIRI, supaya tetap tampil walau aplikasinya sedang bermasalah:
      - tidak memakai @vite (kalau penyebab error-nya manifest/asset belum dibuild, halaman error ikut rusak),
      - tidak memakai session/auth (halaman 419/500 dipanggil justru saat session bermasalah),
      - nama & logo dibaca lewat rescue(): kalau database mati, otomatis jatuh ke nama bawaan.
    Gayanya memakai public/css/landing.css yang sama dengan landing page.

    Cara pakai di halaman error:
      @extends('errors.layout')
      @section('kode', '404')
      @section('judul', '...')
      @section('pesan', '...')
      (opsional) @section('aksi') ... @endsection  → mengganti tombol bawaan
      (opsional) @section('bantuan', '1')          → menampilkan tautan WhatsApp admin
--}}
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
    <title>@yield('kode') — @yield('judul') | {{ $namaApp }}</title>
    @include('partials.head-meta', ['namaSitus' => $namaApp, 'judul' => $namaApp, 'noindex' => true])
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
</head>

<body>
    <div class="ls err-wrap">
        <header class="err-top">
            <div class="wrap">
                <a class="brand" href="{{ url('/') }}" aria-label="{{ $namaApp }}">
                    @if ($logoApp)
                        <img class="brand-logo" src="{{ \Illuminate\Support\Facades\Storage::url($logoApp) }}"
                            alt="{{ $namaApp }}">
                    @else
                        <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2">
                                <path d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" />
                                <path d="M14 3v6h6M9 14h6M9 18h6" />
                            </svg></span>
                        {{ $namaApp }}
                    @endif
                </a>
            </div>
        </header>

        <main class="err-main">
            <div class="err-card">
                <div class="err-code" aria-hidden="true">@yield('kode')</div>
                <h1>@yield('judul')</h1>
                <p class="err-message">@yield('pesan')</p>

                <div class="err-actions">
                    @hasSection('aksi')
                        @yield('aksi')
                    @else
                        <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
                        <a class="btn btn-outline" href="{{ url('/dashboard') }}">Buka dashboard</a>
                    @endif
                </div>

                @if (trim($__env->yieldContent('bantuan')) !== '' && $nomorWa)
                    <p class="err-hint">Butuh bantuan? <a href="https://wa.me/{{ $nomorWa }}" rel="noopener">Hubungi
                            admin via WhatsApp</a>.</p>
                @endif
            </div>
        </main>

        <footer class="err-foot">&copy; {{ date('Y') }} {{ $namaApp }}</footer>
    </div>
</body>

</html>
