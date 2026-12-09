<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Parser tanggal untuk sel Excel yang tahan banting.
 *
 * Menangani:
 *  - sel berformat Date di Excel (angka serial, mis. 46126) -> tanggal yang benar, bukan 1970
 *  - objek DateTime (kalau reader sudah mengonversinya)
 *  - teks format Indonesia dd/mm/yyyy, dd-mm-yyyy, dd.mm.yyyy (BUKAN m/d/Y ala Carbon)
 *  - teks dengan nama bulan Indonesia: "14 Mei 2026", "3 Agu 2026", "Selasa, 14 April 2026"
 *  - teks ISO YYYY-MM-DD (format template bawaan)
 *
 * Melempar exception kalau formatnya tidak dikenali; pemanggil yang menangkapnya
 * dan menampilkan pesan per baris.
 */
class TanggalExcel
{
    private const BULAN = [
        'jan' => 1, 'januari' => 1,
        'feb' => 2, 'februari' => 2, 'pebruari' => 2,
        'mar' => 3, 'maret' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6,
        'jul' => 7, 'juli' => 7,
        'agu' => 8, 'agt' => 8, 'ags' => 8, 'agus' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    public static function parse(mixed $nilai): Carbon
    {
        if ($nilai instanceof \DateTimeInterface) {
            return Carbon::instance($nilai)->startOfDay();
        }

        // Angka serial Excel. Batas atas 2958465 = 31 Des 9999.
        if (is_numeric($nilai) && (float) $nilai >= 1 && (float) $nilai < 2958466) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $nilai))->startOfDay();
        }

        $teks = trim((string) $nilai);

        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $teks, $m)) {
            [$hari, $bulan, $tahun] = [(int) $m[1], (int) $m[2], (int) $m[3]];

            if (! checkdate($bulan, $hari, $tahun)) {
                throw new \InvalidArgumentException("Tanggal tidak valid: {$teks}");
            }

            return Carbon::create($tahun, $bulan, $hari, 0, 0, 0);
        }

        // Nama bulan Indonesia (opsional diawali nama hari): "14 Mei 2026", "14-Agu-2026"
        $tanpaHari = preg_replace('/^(senin|selasa|rabu|kamis|jumat|jum\'at|sabtu|minggu|ahad)\s*,?\s*/iu', '', $teks);
        if (preg_match('/^(\d{1,2})[\s\-\/.]+(\p{L}+)\.?[\s\-\/.,]+(\d{4})$/u', $tanpaHari, $m)) {
            $bulan = self::BULAN[mb_strtolower($m[2])] ?? null;

            if ($bulan !== null) {
                [$hari, $tahun] = [(int) $m[1], (int) $m[3]];

                if (! checkdate($bulan, $hari, $tahun)) {
                    throw new \InvalidArgumentException("Tanggal tidak valid: {$teks}");
                }

                return Carbon::create($tahun, $bulan, $hari, 0, 0, 0);
            }
        }

        return Carbon::parse($teks)->startOfDay(); // YYYY-MM-DD dan sejenisnya
    }
}
