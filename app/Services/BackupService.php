<?php

namespace App\Services;

use App\Mail\NotifikasiLanggananMail;
use App\Models\User;
use App\Services\Backup\DatabaseDumper;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backup harian: dump database + arsip berkas unggahan, salinan opsional ke disk di luar server,
 * dan pembersihan backup lama. Kegagalan apa pun diberitahukan ke admin lewat email.
 */
class BackupService
{
    public function __construct(protected DatabaseDumper $dumper)
    {
    }

    /**
     * @return array{db:string, files:?string, remote:bool, dihapus:int}
     */
    public function jalankan(): array
    {
        $folder = (string) config('backup.folder');
        File::ensureDirectoryExists($folder);

        $stempel = now()->format('Ymd-His');
        $db = "{$folder}/db-{$stempel}.sql.gz";
        $zip = "{$folder}/files-{$stempel}.zip";

        $this->dumper->dump($db);

        // dump yang kosong/terlalu kecil = hampir pasti gagal diam-diam; lebih baik gagal keras daripada merasa aman
        if (!is_file($db) || filesize($db) < 20) {
            throw new RuntimeException('Hasil dump database kosong atau tidak valid.');
        }

        $adaArsip = $this->arsipkanBerkas($zip);
        $remote = $this->kirimKeRemote(array_values(array_filter([$db, $adaArsip ? $zip : null])));

        return [
            'db' => $db,
            'files' => $adaArsip ? $zip : null,
            'remote' => $remote,
            'dihapus' => $this->bersihkanLama($folder),
        ];
    }

    /** Arsipkan folder unggahan (config backup.sertakan) ke satu .zip. false bila tidak ada berkas sama sekali. */
    protected function arsipkanBerkas(string $zipPath): bool
    {
        $root = rtrim((string) config('backup.root'), '/\\');
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Tidak bisa membuat arsip berkas: {$zipPath}");
        }

        $jumlah = 0;
        foreach ((array) config('backup.sertakan') as $sub) {
            $dir = $root . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $berkas) {
                if ($berkas->isFile()) {
                    $relatif = str_replace('\\', '/', substr($berkas->getPathname(), strlen($root) + 1));
                    $zip->addFile($berkas->getPathname(), $relatif);
                    $jumlah++;
                }
            }
        }

        $zip->close();

        if ($jumlah === 0) {
            @unlink($zipPath); // ZipArchive tidak menyimpan arsip kosong
            return false;
        }

        return true;
    }

    /** Salin ke disk di luar server (bila dikonfigurasi). Gagal = lempar error agar admin diberi tahu. */
    protected function kirimKeRemote(array $berkas): bool
    {
        $nama = config('backup.remote_disk');

        if (blank($nama)) {
            return false;
        }

        $disk = Storage::disk($nama);
        foreach ($berkas as $path) {
            $aliran = fopen($path, 'rb');
            try {
                $disk->put('backup/' . basename($path), $aliran);
            } finally {
                if (is_resource($aliran)) {
                    fclose($aliran);
                }
            }
        }

        return true;
    }

    /** Hapus backup lokal yang lebih tua dari config backup.simpan_hari. Hanya berkas berpola db-*.sql.gz / files-*.zip. */
    protected function bersihkanLama(string $folder): int
    {
        $batas = now()->subDays((int) config('backup.simpan_hari'))->getTimestamp();
        $dihapus = 0;

        foreach (array_merge(glob($folder . '/db-*.sql.gz') ?: [], glob($folder . '/files-*.zip') ?: []) as $path) {
            if (filemtime($path) < $batas && @unlink($path)) {
                $dihapus++;
            }
        }

        return $dihapus;
    }

    /** Email ke semua admin: backup gagal. Tidak pernah melempar error. */
    public function peringatiAdmin(Throwable $e): int
    {
        $terkirim = 0;

        foreach (User::where('role', 'admin')->whereNotNull('email')->pluck('email')->unique() as $email) {
            try {
                Mail::to($email)->send(new NotifikasiLanggananMail(
                    'PERINGATAN: backup otomatis gagal',
                    'backup-gagal',
                    ['pesan' => $e->getMessage(), 'waktu' => now()->format('d-m-Y H:i')],
                ));
                $terkirim++;
            } catch (Throwable $kirim) {
                report($kirim);
            }
        }

        return $terkirim;
    }
}
