<?php

namespace App\Services\Backup;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Membuat dump database terkompresi (.gz) ke satu berkas. Dipisah dari BackupService supaya mudah
 * digantikan di test (tidak butuh mysqldump sungguhan).
 */
class DatabaseDumper
{
    public function dump(string $tujuanGz): void
    {
        $nama = config('database.default');
        $koneksi = config("database.connections.{$nama}");
        $driver = $koneksi['driver'] ?? null;

        match ($driver) {
            'mysql', 'mariadb' => $this->dumpMysql($koneksi, $tujuanGz),
            'sqlite' => $this->dumpSqlite($koneksi, $tujuanGz),
            default => throw new RuntimeException("Driver database '{$driver}' belum didukung untuk backup."),
        };
    }

    protected function dumpMysql(array $koneksi, string $tujuanGz): void
    {
        $perintah = [
            (string) config('backup.mysqldump', 'mysqldump'),
            '--single-transaction', // dump konsisten tanpa mengunci tabel saat aplikasi dipakai
            '--quick',
            '--no-tablespaces',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '-h', (string) ($koneksi['host'] ?? '127.0.0.1'),
            '-P', (string) ($koneksi['port'] ?? '3306'),
            '-u', (string) $koneksi['username'],
            (string) $koneksi['database'],
        ];

        // Kata sandi lewat variabel lingkungan (MYSQL_PWD), bukan argumen baris perintah,
        // supaya tidak terlihat di daftar proses server.
        $proses = new Process($perintah, null, ['MYSQL_PWD' => (string) ($koneksi['password'] ?? '')], null, 600);

        $keluar = gzopen($tujuanGz, 'wb9');
        if ($keluar === false) {
            throw new RuntimeException("Tidak bisa menulis berkas backup: {$tujuanGz}");
        }

        $galat = '';
        try {
            // Hasil dump dialirkan langsung ke berkas .gz (tidak ditampung di memori)
            $proses->run(function (string $tipe, string $data) use ($keluar, &$galat) {
                if ($tipe === Process::OUT) {
                    gzwrite($keluar, $data);
                } else {
                    $galat .= $data;
                }
            });
        } finally {
            gzclose($keluar);
        }

        if (!$proses->isSuccessful()) {
            @unlink($tujuanGz);
            throw new RuntimeException('mysqldump gagal: ' . trim($galat !== '' ? $galat : $proses->getErrorOutput()));
        }
    }

    protected function dumpSqlite(array $koneksi, string $tujuanGz): void
    {
        $sumber = (string) ($koneksi['database'] ?? '');

        if ($sumber === '' || $sumber === ':memory:' || !is_file($sumber)) {
            throw new RuntimeException('Berkas database SQLite tidak ditemukan, tidak bisa di-backup.');
        }

        $masuk = fopen($sumber, 'rb');
        $keluar = gzopen($tujuanGz, 'wb9');

        try {
            while (!feof($masuk)) {
                gzwrite($keluar, (string) fread($masuk, 1024 * 1024));
            }
        } finally {
            fclose($masuk);
            gzclose($keluar);
        }
    }
}
