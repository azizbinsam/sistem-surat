<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sekolah extends Model
{
    use HasFactory;

    protected $table = 'sekolah';

    protected $fillable = [
        'nama_sekolah',
        'kode_sekolah',
        'npsn',
        'logo_sekolah',
        'logo_kabupaten',
        'kontak_wa',
        'email',
        'nama_pemerintah',
        'nama_dinas',
        'nama_korwil',
        'alamat',
        'tempat',
        'kode_klasifikasi_surat',
        'jabatan_resmi_sppb',
        'format_kode_npb',
        'format_kode_spb',
        'format_kode_sppb',
    ];

    /**
     * Setiap sekolah baru otomatis dapat 1 tahun anggaran default yang aktif (PRD §12.3).
     * Ini juga yang bikin test lama (yang langsung Sekolah::create() tanpa lewat alur
     * onboarding) tetap jalan tanpa perlu diubah satu-satu.
     */
    /** Data profil yang dianggap wajib untuk dinilai "lengkap" (kunci kolom => label untuk pengguna). */
    public const PROFIL_WAJIB = [
        'nama_sekolah' => 'Nama sekolah',
        'npsn' => 'NPSN',
        'alamat' => 'Alamat',
        'tempat' => 'Kota/kabupaten',
        'kontak_wa' => 'WhatsApp',
        'email' => 'Email sekolah',
        'nama_pemerintah' => 'Pemerintah daerah',
        'nama_dinas' => 'Dinas',
    ];

    /**
     * Seberapa lengkap profil sekolah ini.
     *
     * @return array{persen:int, lengkap:bool, kurang:list<string>}
     */
    public function kelengkapan(): array
    {
        $kurang = [];
        foreach (self::PROFIL_WAJIB as $kolom => $label) {
            if (blank($this->{$kolom})) {
                $kurang[] = $label;
            }
        }

        $total = count(self::PROFIL_WAJIB);

        return [
            'persen' => (int) round(($total - count($kurang)) / $total * 100),
            'lengkap' => $kurang === [],
            'kurang' => $kurang,
        ];
    }

    /** Sekolah yang minimal satu data wajibnya kosong (untuk filter di panel admin). */
    public function scopeProfilBelumLengkap(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function ($w) {
            foreach (array_keys(self::PROFIL_WAJIB) as $kolom) {
                $w->orWhereNull($kolom)->orWhere($kolom, '');
            }
        });
    }

    protected static function booted(): void
    {
        static::created(function (self $sekolah) {
            if (!$sekolah->tahunAnggaran()->exists()) {
                $sekolah->tahunAnggaran()->create([
                    'tahun' => now()->year,
                    'nomor_urut_terakhir' => 0,
                    'status' => 'aktif',
                ]);
            }
        });
    }

    public function tahunAnggaran(): HasMany
    {
        return $this->hasMany(TahunAnggaran::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class);
    }

    public function hakTriwulan(): HasMany
    {
        return $this->hasMany(HakTriwulan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
