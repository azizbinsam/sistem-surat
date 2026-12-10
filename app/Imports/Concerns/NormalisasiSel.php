<?php

namespace App\Imports\Concerns;

/**
 * Sel Excel yang diketik sebagai ANGKA dibaca Laravel Excel sebagai int/float, bukan string.
 * Akibatnya aturan `string` gagal (impor langsung ditolak) atau nilainya rusak (mis. NIP 18 digit
 * jadi 1.99E+17). Trait ini menormalkannya ke teks yang aman.
 */
trait NormalisasiSel
{
    /** int/float -> teks (tanpa notasi ilmiah & tanpa ".0" di belakang); string di-trim; kosong -> null. */
    protected function teks(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        if (is_int($nilai)) {
            return (string) $nilai;
        }

        if (is_float($nilai)) {
            return rtrim(rtrim(number_format($nilai, 10, '.', ''), '0'), '.');
        }

        $teks = trim((string) $nilai);

        return $teks === '' ? null : $teks;
    }

    /** Ubah kolom angka (int/float) menjadi teks sebelum divalidasi; kolom lain dibiarkan. */
    protected function kolomAngkaKeTeks(array $data, array $kolom): array
    {
        foreach ($kolom as $k) {
            if (isset($data[$k]) && (is_int($data[$k]) || is_float($data[$k]))) {
                $data[$k] = $this->teks($data[$k]);
            }
        }

        return $data;
    }
}
