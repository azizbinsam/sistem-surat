<?php

namespace App\Console\Commands;

use App\Models\Pegawai;
use App\Models\Sekolah;
use App\Services\SuratWordGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PeriksaFormatGambar extends Command
{
    protected $signature = 'gambar:periksa';

    protected $description = 'Daftar logo sekolah/kabupaten dan TTD pegawai yang formatnya tidak didukung surat Word (selain JPG/PNG), rusak, atau filenya hilang.';

    public function handle(): int
    {
        $namaSekolah = Sekolah::pluck('nama_sekolah', 'id');
        $baris = [];

        foreach (Sekolah::cursor() as $sekolah) {
            foreach (['logo_sekolah' => 'Logo sekolah', 'logo_kabupaten' => 'Logo kabupaten'] as $kolom => $label) {
                if ($masalah = $this->masalah($sekolah->{$kolom})) {
                    $baris[] = [$sekolah->nama_sekolah, $label, $sekolah->{$kolom}, $masalah];
                }
            }
        }

        $pegawai = Pegawai::withoutGlobalScopes()->whereNotNull('ttd_path')->where('ttd_path', '!=', '')->cursor();
        foreach ($pegawai as $p) {
            if ($masalah = $this->masalah($p->ttd_path)) {
                $baris[] = [$namaSekolah[$p->sekolah_id] ?? ('sekolah #' . $p->sekolah_id), 'TTD ' . $p->nama, $p->ttd_path, $masalah];
            }
        }

        if (empty($baris)) {
            $this->info('Semua logo dan TTD sudah berformat JPG/PNG dan filenya ada.');

            return self::SUCCESS;
        }

        $this->table(['Sekolah', 'Gambar', 'Path', 'Masalah'], $baris);
        $this->warn(count($baris) . ' gambar perlu diunggah ulang oleh sekolah. Surat Word tetap jadi, tetapi gambar itu dilewati.');

        return self::SUCCESS;
    }

    protected function masalah(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $disk = Storage::disk('public');

        if (!$disk->exists($path)) {
            return 'File tidak ditemukan di storage';
        }

        $info = @getimagesize($disk->path($path));

        if (!is_array($info)) {
            return 'Bukan gambar yang valid';
        }

        if (!in_array($info['mime'] ?? null, SuratWordGenerator::FORMAT_GAMBAR, true)) {
            return 'Format ' . strtoupper(substr((string) ($info['mime'] ?? '?'), 6)) . ' tidak didukung (harus JPG/PNG)';
        }

        return null;
    }
}
