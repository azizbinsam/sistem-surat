@component('emails.layout', ['namaAplikasi' => $namaAplikasi])
    <h1 style="margin:0 0 16px; font-size:20px; font-weight:700; color:#18181b;">
        Ada bukti transfer baru 🧾
    </h1>

    <p style="margin:0 0 16px; font-size:14px; color:#52525b; line-height:1.6;">
        <strong>{{ $namaSekolah }}</strong> mengunggah bukti transfer untuk invoice
        <strong>{{ $nomorInvoice }}</strong> ({{ $daftarTriwulan }}) sebesar <strong>Rp {{ $totalBayar }}</strong>.
    </p>
    <p style="margin:0 0 16px; font-size:14px; color:#52525b; line-height:1.6;">
        Cocokkan dengan mutasi rekening/QRIS, lalu setujui atau tolak di panel admin.
        <a href="{{ $buktiUrl }}" target="_blank" style="color:#059669;">Lihat bukti transfer</a>
        (tautan berlaku 3 hari).
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;">
        <tr>
            <td style="border-radius:8px; background-color:#059669;">
                <a href="{{ $adminUrl }}" target="_blank"
                    style="display:inline-block; padding:12px 28px; font-size:14px; font-weight:600; color:#ffffff; text-decoration:none;">
                    Buka Daftar Invoice
                </a>
            </td>
        </tr>
    </table>
@endcomponent
