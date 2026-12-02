<?php

namespace App\Support;

/**
 * Normalisasi nomor telepon/WhatsApp Indonesia ke format internasional tanpa "+" (mis. 6281234567890),
 * format yang dibutuhkan tautan wa.me. Dipakai di registrasi, pengaturan sekolah, dan tombol WhatsApp.
 */
class NomorTelepon
{
    /**
     * 0812-3456-7890 → 6281234567890 · +62 812 3456 7890 → 6281234567890 · 81234567890 → 6281234567890.
     * Mengembalikan null kalau kosong atau panjangnya tidak wajar (bukan nomor telepon).
     */
    public static function normalisasi(?string $mentah): ?string
    {
        $digit = preg_replace('/\D+/', '', (string) $mentah) ?? '';

        if ($digit === '') {
            return null;
        }

        if (str_starts_with($digit, '0')) {
            $digit = '62' . substr($digit, 1);
        } elseif (str_starts_with($digit, '8')) {
            $digit = '62' . $digit;
        }

        return strlen($digit) >= 10 && strlen($digit) <= 15 ? $digit : null;
    }
}
