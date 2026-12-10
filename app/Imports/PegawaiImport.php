<?php

namespace App\Imports;

use App\Imports\Concerns\NormalisasiSel;
use App\Models\Pegawai;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;

class PegawaiImport implements ToModel, WithHeadingRow, WithValidation, SkipsEmptyRows
{
    use NormalisasiSel;

    protected array $mapKategori = [
        'kepala sekolah' => 'kepala_sekolah',
        'pengurus barang pembantu' => 'pengurus_barang_pembantu',
        'guru' => 'guru',
        'tendik' => 'tendik',
    ];

    public function __construct(protected int $sekolahId) {}

    public function model(array $row)
    {
        $kategoriMentah = strtolower(trim($row['kategori_pegawai']));

        return new Pegawai([
            'sekolah_id' => $this->sekolahId,
            'nama' => $this->teks($row['nama']),
            'nip' => $this->teks($row['nip'] ?? null),
            'jabatan' => $this->teks($row['jabatan']),
            'kategori' => $this->mapKategori[$kategoriMentah] ?? null,
        ]);
    }

    public function prepareForValidation($data, $index)
    {
        // NIP sengaja TIDAK diubah di sini: nilai float mentahnya dipakai aturan NIP di bawah untuk mendeteksi notasi ilmiah.
        return $this->kolomAngkaKeTeks($data, ['nama', 'jabatan', 'kategori_pegawai']);
    }

    public function rules(): array
    {
        return [
            // NIP 18 digit yang diketik sebagai angka di Excel jadi 1.99E+17 dan digitnya sudah hilang — tolak, jangan simpan rusak.
            'nip' => ['nullable', function ($attribute, $value, $fail) {
                $ilmiah = (is_float($value) && abs($value) >= 1e15)
                    || (is_string($value) && preg_match('/^\d+(\.\d+)?E[+-]?\d+$/i', trim($value)));

                if ($ilmiah) {
                    $fail('NIP terbaca sebagai angka (mis. 1.99E+17) sehingga digitnya hilang. Ubah format kolom NIP menjadi Teks, lalu ketik ulang NIP-nya.');
                }
            }],
            'nama' => ['required', 'string'],
            'jabatan' => ['required', 'string'],
            'kategori_pegawai' => ['required', 'string', function ($attribute, $value, $fail) {
                if (! isset($this->mapKategori[strtolower(trim($value))])) {
                    $fail('Kategori harus salah satu dari: Kepala Sekolah, Pengurus Barang Pembantu, Guru, Tendik.');
                }
            }],
        ];
    }
}