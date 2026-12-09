<?php

namespace Tests\Feature;

use App\Support\TanggalExcel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Tests\TestCase;

class TanggalExcelTest extends TestCase
{
    public function test_angka_serial_excel_terbaca_tanggal_yang_benar_bukan_1970(): void
    {
        $serial = ExcelDate::PHPToExcel(strtotime('2026-04-14 00:00:00 UTC'));

        $this->assertSame('2026-04-14', TanggalExcel::parse($serial)->format('Y-m-d'));
        $this->assertSame('2026-04-14', TanggalExcel::parse((string) (int) $serial)->format('Y-m-d'));
    }

    public function test_teks_iso_dari_template_tetap_jalan(): void
    {
        $this->assertSame('2026-04-14', TanggalExcel::parse('2026-04-14')->format('Y-m-d'));
    }

    public function test_teks_dd_mm_yyyy_dibaca_format_indonesia(): void
    {
        $this->assertSame('2026-05-04', TanggalExcel::parse('04/05/2026')->format('Y-m-d')); // 4 Mei, bukan 5 April
        $this->assertSame('2026-04-14', TanggalExcel::parse('14-04-2026')->format('Y-m-d'));
        $this->assertSame('2026-04-14', TanggalExcel::parse('14.04.2026')->format('Y-m-d'));
    }

    public function test_nama_bulan_indonesia_dibaca_benar(): void
    {
        $this->assertSame('2026-05-14', TanggalExcel::parse('14 Mei 2026')->format('Y-m-d'));
        $this->assertSame('2026-08-03', TanggalExcel::parse('3 Agustus 2026')->format('Y-m-d'));
        $this->assertSame('2026-08-03', TanggalExcel::parse('3 Agu 2026')->format('Y-m-d'));
        $this->assertSame('2026-12-07', TanggalExcel::parse('07-Des-2026')->format('Y-m-d'));
        $this->assertSame('2026-10-20', TanggalExcel::parse('20 oktober 2026')->format('Y-m-d'));
        $this->assertSame('2026-04-14', TanggalExcel::parse('Selasa, 14 April 2026')->format('Y-m-d'));
    }

    public function test_nama_bulan_dengan_hari_tidak_valid_melempar_exception(): void
    {
        $this->expectException(\Throwable::class);
        TanggalExcel::parse('31 Februari 2026');
    }

    public function test_objek_datetime_diterima(): void
    {
        $this->assertSame('2026-04-14', TanggalExcel::parse(new \DateTime('2026-04-14 13:45:00'))->format('Y-m-d'));
    }

    public function test_tanggal_tidak_valid_melempar_exception(): void
    {
        $this->expectException(\Throwable::class);
        TanggalExcel::parse('31/02/2026');
    }
}
