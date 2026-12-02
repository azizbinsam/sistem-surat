@component('emails.layout', ['namaAplikasi' => $namaAplikasi])
    <h1 style="margin:0 0 16px; font-size:20px; font-weight:700; color:#b91c1c;">
        Backup otomatis gagal ⚠️
    </h1>

    <p style="margin:0 0 16px; font-size:14px; color:#52525b; line-height:1.6;">
        Backup terjadwal pada <strong>{{ $waktu }}</strong> tidak berhasil dibuat. Data hari ini belum terlindungi.
    </p>
    <p style="margin:0 0 16px; font-size:14px; color:#18181b; line-height:1.6; background-color:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px;">
        <strong>Pesan error:</strong> {{ $pesan }}
    </p>
    <p style="margin:0 0 16px; font-size:13px; color:#71717a; line-height:1.6;">
        Coba jalankan manual di server: <code>php artisan sistem:backup</code>, lalu periksa pesan errornya.
    </p>
@endcomponent
