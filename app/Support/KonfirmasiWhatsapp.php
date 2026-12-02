<?php

namespace App\Support;

use App\Models\Invoice;

/**
 * Tombol "Konfirmasi via WhatsApp": membuka WhatsApp admin dengan pesan yang sudah terisi
 * (nama sekolah, nomor invoice, tanggal, pembelian, total transfer, tautan bukti).
 * Ini hanya jalan pintas pemberitahuan — verifikasi tetap dilakukan admin di panel.
 */
class KonfirmasiWhatsapp
{
    /**
     * Normalisasi ke format internasional tanpa "+": 0851… → 62851…, +62 851-… → 62851…, 851… → 62851….
     * Mengembalikan null kalau kosong atau panjangnya tidak wajar (bukan nomor telepon).
     */
    public static function nomor(?string $mentah = null): ?string
    {
        return NomorTelepon::normalisasi($mentah ?? (string) config('langganan.whatsapp'));
    }

    /** "TW4 2026" · "TW1, TW2 2027" · "Tahunan 2027" (bila keempat triwulan satu tahun anggaran ada di invoice). */
    public static function pembelian(Invoice $invoice): string
    {
        $invoice->loadMissing('items.tahunAnggaran');

        return $invoice->items
            ->groupBy(fn($item) => $item->tahunAnggaran->tahun)
            ->sortKeys()
            ->map(function ($items, $tahun) {
                $triwulan = $items->pluck('triwulan')->unique()->sort()->values();

                return $triwulan->count() === 4
                    ? "Tahunan {$tahun}"
                    : $triwulan->map(fn($t) => "TW{$t}")->implode(', ') . " {$tahun}";
            })
            ->implode('; ');
    }

    public static function pesan(Invoice $invoice): string
    {
        $invoice->loadMissing('sekolah', 'items.tahunAnggaran');

        $tanggal = ($invoice->dibayar_at ?? $invoice->created_at)->format('d-m-Y');
        $bukti = $invoice->urlBukti(now()->addDays((int) config('langganan.bukti.tautan_wa_hari'))) ?? '-';

        return implode("\n", [
            'Halo Admin, saya konfirmasi pembayaran langganan.',
            '',
            'Sekolah: ' . $invoice->sekolah->nama_sekolah,
            'No. Invoice: ' . $invoice->nomor,
            'Tanggal transaksi: ' . $tanggal,
            'Pembelian: ' . self::pembelian($invoice),
            'Total transfer: Rp' . number_format($invoice->total_bayar, 0, ',', '.'),
            'Bukti transfer: ' . $bukti,
        ]);
    }

    /** Tautan wa.me siap pakai, atau null kalau nomor admin belum diatur / tidak valid. */
    public static function url(Invoice $invoice): ?string
    {
        $nomor = self::nomor();

        return $nomor ? 'https://wa.me/' . $nomor . '?text=' . rawurlencode(self::pesan($invoice)) : null;
    }
}
