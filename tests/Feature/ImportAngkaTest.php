<?php

namespace Tests\Feature;

use App\Imports\MasterBarangImport;
use App\Imports\PegawaiImport;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ImportAngkaTest extends TestCase
{
    public function test_master_barang_kode_angka_tidak_ditolak_aturan_string(): void
    {
        $import = new MasterBarangImport(1);

        $data = $import->prepareForValidation(['kode_barang' => 1001, 'nama_barang' => 'Kertas HVS', 'satuan_default' => 'rim'], 0);
        $v = Validator::make($data, $import->rules());

        $this->assertFalse($v->fails(), implode(' | ', $v->errors()->all()));
        $this->assertSame('1001', $data['kode_barang']);
    }

    public function test_master_barang_float_bulat_jadi_teks_tanpa_nol_belakang(): void
    {
        $import = new MasterBarangImport(1);

        $this->assertSame('1001', $import->model(['kode_barang' => 1001.0, 'nama_barang' => 'A', 'satuan_default' => 'pcs'])->kode_barang);
    }

    public function test_pegawai_nip_teks_18_digit_diterima(): void
    {
        $import = new PegawaiImport(1);
        $row = ['nama' => 'Budi', 'jabatan' => 'Guru', 'kategori_pegawai' => 'Guru', 'nip' => '199001012020011001'];

        $this->assertFalse(Validator::make($import->prepareForValidation($row, 0), $import->rules())->fails());
        $this->assertSame('199001012020011001', $import->model($row)->nip);
    }

    public function test_pegawai_nip_kosong_diterima(): void
    {
        $import = new PegawaiImport(1);
        $row = ['nama' => 'Budi', 'jabatan' => 'Guru', 'kategori_pegawai' => 'Guru', 'nip' => null];

        $this->assertFalse(Validator::make($import->prepareForValidation($row, 0), $import->rules())->fails());
        $this->assertNull($import->model($row)->nip);
    }

    public function test_pegawai_nip_notasi_ilmiah_ditolak_dengan_pesan_jelas(): void
    {
        $import = new PegawaiImport(1);

        foreach ([1.99001012020011E+17, '1.99001012020011E+17'] as $nip) {
            $row = ['nama' => 'Budi', 'jabatan' => 'Guru', 'kategori_pegawai' => 'Guru', 'nip' => $nip];
            $v = Validator::make($import->prepareForValidation($row, 0), $import->rules());

            $this->assertTrue($v->fails());
            $this->assertStringContainsString('format kolom NIP menjadi Teks', $v->errors()->first('nip'));
        }
    }

    public function test_pegawai_nip_angka_pendek_dibaca_sebagai_teks(): void
    {
        $import = new PegawaiImport(1);

        $this->assertSame('123456', $import->model(['nama' => 'Budi', 'jabatan' => 'Guru', 'kategori_pegawai' => 'Guru', 'nip' => 123456])->nip);
    }
}
