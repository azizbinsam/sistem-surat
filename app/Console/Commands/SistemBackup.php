<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class SistemBackup extends Command
{
    protected $signature = 'sistem:backup';

    protected $description = 'Backup database + berkas unggahan (QRIS, banner, bukti transfer); salinan ke disk remote bila dikonfigurasi';

    public function handle(BackupService $service): int
    {
        try {
            $hasil = $service->jalankan();
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup GAGAL: ' . $e->getMessage());
            $service->peringatiAdmin($e);

            return self::FAILURE;
        }

        $this->info('Database : ' . $hasil['db'] . ' (' . $this->ukuran($hasil['db']) . ')');
        $this->info('Berkas   : ' . ($hasil['files'] ? $hasil['files'] . ' (' . $this->ukuran($hasil['files']) . ')' : 'tidak ada berkas untuk diarsipkan'));
        $this->info('Remote   : ' . ($hasil['remote'] ? 'terkirim ke disk ' . config('backup.remote_disk') : 'tidak dikonfigurasi (hanya tersimpan di server!)'));
        $this->info("Dibersihkan: {$hasil['dihapus']} backup lama.");

        return self::SUCCESS;
    }

    protected function ukuran(string $path): string
    {
        $byte = filesize($path);

        return $byte >= 1048576 ? round($byte / 1048576, 1) . ' MB' : round($byte / 1024, 1) . ' KB';
    }
}
