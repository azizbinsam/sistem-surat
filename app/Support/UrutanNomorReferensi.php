<?php

namespace App\Support;

/**
 * Pembanding nomor referensi untuk menentukan urutan penomoran surat.
 *
 * Contoh nomor: "0388/P/1.01.02.0293.001/2026". Bagian angka di depan (sebelum "/") dibaca sebagai BILANGAN,
 * bukan teks, supaya "99" mendahului "100" (urutan teks biasa menaruh "100" sebelum "99").
 * Kalau angka depannya sama, sisanya dibandingkan dengan urutan alami (natural sort), mis. kode kegiatan
 * ".001" sebelum ".002". Nomor tanpa angka di depan diurutkan setelah yang berangka.
 */
class UrutanNomorReferensi
{
    /** @return int <0 kalau $a lebih dulu, >0 kalau $b lebih dulu, 0 kalau setara */
    public static function bandingkan(?string $a, ?string $b): int
    {
        [$angkaA, $sisaA] = self::pecah($a);
        [$angkaB, $sisaB] = self::pecah($b);

        if ($angkaA !== null && $angkaB !== null) {
            // bandingkan sebagai bilangan besar tanpa risiko overflow: lebih pendek = lebih kecil
            $hasil = strlen($angkaA) <=> strlen($angkaB) ?: strcmp($angkaA, $angkaB);

            return $hasil !== 0 ? $hasil : strnatcasecmp($sisaA, $sisaB);
        }

        if ($angkaA !== null) {
            return -1;
        }

        if ($angkaB !== null) {
            return 1;
        }

        return strnatcasecmp(trim((string) $a), trim((string) $b));
    }

    /** @return array{0: ?string, 1: string} [angka depan tanpa nol di depan | null, sisa teks] */
    protected static function pecah(?string $nomor): array
    {
        $nomor = trim((string) $nomor);

        if (preg_match('/^(\d+)(.*)$/s', $nomor, $m)) {
            return [ltrim($m[1], '0') === '' ? '0' : ltrim($m[1], '0'), $m[2]];
        }

        return [null, $nomor];
    }
}
