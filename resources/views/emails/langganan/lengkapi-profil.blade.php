@component('emails.layout', ['namaAplikasi' => $namaAplikasi])
    <h1 style="margin:0 0 16px; font-size:20px; font-weight:700; color:#18181b;">
        Halo {{ $nama }}, tinggal selangkah lagi 👋
    </h1>

    <p style="margin:0 0 16px; font-size:14px; color:#52525b; line-height:1.6;">
        Akunmu sudah dibuat, tapi data sekolah belum dilengkapi. Registrasi hanya butuh sekitar 3 menit:
        data sekolah, kontak, dan nomor surat terakhir.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;">
        <tr>
            <td style="border-radius:8px; background-color:#059669;">
                <a href="{{ $url }}" target="_blank"
                    style="display:inline-block; padding:12px 28px; font-size:14px; font-weight:600; color:#ffffff; text-decoration:none;">
                    Lengkapi Registrasi
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 16px; font-size:13px; color:#71717a; line-height:1.6;">
        Ada kendala? Balas email ini atau hubungi admin lewat WhatsApp.
    </p>
@endcomponent
