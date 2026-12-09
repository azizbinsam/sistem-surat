<?php

namespace Tests\Feature;

use App\Mail\NotifikasiLanggananMail;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Backup\DatabaseDumper;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Fase 32 — Backup otomatis & pengaman produksi. mysqldump sungguhan TIDAK dijalankan di test
 * (diganti dumper palsu); uji mysqldump dilakukan manual lewat `php artisan sistem:backup`.
 */
class Fase32BackupTest extends TestCase
{
    use RefreshDatabase;

    protected string $tmp;

    protected string $koneksiAsli;

    protected function setUp(): void
    {
        parent::setUp();
        $this->koneksiAsli = config('database.default');
        Mail::fake();

        $this->tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup-test-' . uniqid();
        File::ensureDirectoryExists($this->tmp . '/public/banners');
        File::ensureDirectoryExists($this->tmp . '/bukti-transfer');
        File::ensureDirectoryExists($this->tmp . '/livewire-tmp');
        file_put_contents($this->tmp . '/public/banners/a.jpg', 'gambar-banner');
        file_put_contents($this->tmp . '/bukti-transfer/b.jpg', 'bukti');
        file_put_contents($this->tmp . '/livewire-tmp/c.tmp', 'sementara');

        config([
            'backup.root' => $this->tmp,
            'backup.folder' => $this->tmp . '/backups',
            'backup.sertakan' => ['public', 'bukti-transfer'],
            'backup.simpan_hari' => 14,
            'backup.remote_disk' => null,
        ]);

        $this->app->bind(DatabaseDumper::class, fn() => new class extends DatabaseDumper {
            public function dump(string $tujuanGz): void
            {
                $o = gzopen($tujuanGz, 'wb9');
                gzwrite($o, "-- dump palsu\nCREATE TABLE contoh (id int);\n");
                gzclose($o);
            }
        });
    }

    protected function tearDown(): void
    {
        // Dua test dumper mengganti database.default ke koneksi palsu. RefreshDatabase mem-rollback
        // lewat koneksi default saat teardown, jadi kembalikan dulu supaya tidak mencoba membuka
        // file/driver palsu itu (SQLiteDatabaseDoesNotExistException / "Undefined array key database").
        config(['database.default' => $this->koneksiAsli]);

        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    protected function berkasBackup(string $pola): array
    {
        return glob($this->tmp . '/backups/' . $pola) ?: [];
    }

    // ===== Hasil backup =====

    public function test_backup_membuat_dump_database_terkompresi_dan_arsip_berkas(): void
    {
        $this->artisan('sistem:backup')->assertSuccessful();

        $db = $this->berkasBackup('db-*.sql.gz');
        $zip = $this->berkasBackup('files-*.zip');
        $this->assertCount(1, $db);
        $this->assertCount(1, $zip);
        $this->assertStringContainsString('CREATE TABLE contoh', gzdecode(file_get_contents($db[0])));
    }

    public function test_arsip_memuat_unggahan_dan_bukti_tetapi_tidak_berkas_sementara(): void
    {
        $this->artisan('sistem:backup')->assertSuccessful();

        $arsip = new ZipArchive();
        $arsip->open($this->berkasBackup('files-*.zip')[0]);

        $this->assertNotFalse($arsip->locateName('public/banners/a.jpg'));
        $this->assertNotFalse($arsip->locateName('bukti-transfer/b.jpg'));
        $this->assertFalse($arsip->locateName('livewire-tmp/c.tmp'));
        $this->assertSame('bukti', $arsip->getFromName('bukti-transfer/b.jpg'));
        $arsip->close();
    }

    public function test_tidak_ada_berkas_untuk_diarsipkan_tetap_sukses_tanpa_zip(): void
    {
        File::deleteDirectory($this->tmp . '/public');
        File::deleteDirectory($this->tmp . '/bukti-transfer');

        $this->artisan('sistem:backup')->assertSuccessful();

        $this->assertCount(1, $this->berkasBackup('db-*.sql.gz'));
        $this->assertCount(0, $this->berkasBackup('files-*.zip'));
    }

    // ===== Retensi =====

    public function test_backup_lama_dihapus_yang_baru_dan_berkas_lain_aman(): void
    {
        File::ensureDirectoryExists($this->tmp . '/backups');
        $lamaDb = $this->tmp . '/backups/db-20250101-020000.sql.gz';
        $lamaZip = $this->tmp . '/backups/files-20250101-020000.zip';
        $baru = $this->tmp . '/backups/db-20990101-020000.sql.gz';
        $lain = $this->tmp . '/backups/catatan.txt';
        foreach ([$lamaDb, $lamaZip, $baru, $lain] as $f) {
            file_put_contents($f, 'x');
        }
        touch($lamaDb, time() - 20 * 86400);
        touch($lamaZip, time() - 20 * 86400);
        touch($lain, time() - 90 * 86400); // berkas bukan backup: tidak boleh disentuh

        $this->artisan('sistem:backup')->assertSuccessful();

        $this->assertFileDoesNotExist($lamaDb);
        $this->assertFileDoesNotExist($lamaZip);
        $this->assertFileExists($baru);
        $this->assertFileExists($lain);
    }

    // ===== Salinan di luar server =====

    public function test_salinan_remote_dikirim_bila_dikonfigurasi(): void
    {
        Storage::fake('backup_remote');
        config(['backup.remote_disk' => 'backup_remote']);

        $this->artisan('sistem:backup')->assertSuccessful();

        $db = basename($this->berkasBackup('db-*.sql.gz')[0]);
        $zip = basename($this->berkasBackup('files-*.zip')[0]);
        Storage::disk('backup_remote')->assertExists("backup/{$db}");
        Storage::disk('backup_remote')->assertExists("backup/{$zip}");
    }

    public function test_tanpa_remote_tidak_ada_pengiriman(): void
    {
        Storage::fake('backup_remote');

        $this->artisan('sistem:backup')->assertSuccessful();

        $this->assertSame([], Storage::disk('backup_remote')->allFiles());
    }

    // ===== Kegagalan =====

    public function test_dump_gagal_membuat_perintah_gagal_dan_admin_diberi_tahu(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->app->bind(DatabaseDumper::class, fn() => new class extends DatabaseDumper {
            public function dump(string $tujuanGz): void
            {
                throw new \RuntimeException('mysqldump gagal: Access denied');
            }
        });

        $this->artisan('sistem:backup')->assertFailed();

        Mail::assertSent(NotifikasiLanggananMail::class, fn($m) => $m->tampilan === 'backup-gagal'
            && $m->hasTo($admin->email)
            && str_contains($m->data['pesan'], 'Access denied'));
    }

    public function test_dump_kosong_dianggap_gagal(): void
    {
        $this->app->bind(DatabaseDumper::class, fn() => new class extends DatabaseDumper {
            public function dump(string $tujuanGz): void
            {
                file_put_contents($tujuanGz, ''); // berkas kosong, tanpa error
            }
        });

        $this->artisan('sistem:backup')->assertFailed();
    }

    public function test_gagal_kirim_email_peringatan_tidak_menutupi_error_backup(): void
    {
        User::factory()->create(['role' => 'admin']);
        $this->app->bind(DatabaseDumper::class, fn() => new class extends DatabaseDumper {
            public function dump(string $tujuanGz): void
            {
                throw new \RuntimeException('disk penuh');
            }
        });
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->artisan('sistem:backup')->assertFailed();
    }

    public function test_email_peringatan_dirender_tanpa_error(): void
    {
        $html = (new NotifikasiLanggananMail('Tes', 'backup-gagal', ['pesan' => 'disk penuh', 'waktu' => '21-11-2026 02:30']))->render();

        $this->assertStringContainsString('disk penuh', $html);
        $this->assertStringContainsString('php artisan sistem:backup', $html);
    }

    // ===== DatabaseDumper (SQLite) =====

    public function test_dumper_sqlite_menyalin_dan_mengompresi_berkas_database(): void
    {
        $sumber = $this->tmp . '/contoh.sqlite';
        file_put_contents($sumber, str_repeat('ISI-DATABASE-', 100));
        config([
            'database.default' => 'sqlite_uji',
            'database.connections.sqlite_uji' => ['driver' => 'sqlite', 'database' => $sumber],
        ]);

        $tujuan = $this->tmp . '/hasil.sql.gz';
        (new DatabaseDumper())->dump($tujuan);

        $this->assertSame(file_get_contents($sumber), gzdecode(file_get_contents($tujuan)));
    }

    public function test_dumper_menolak_driver_yang_tidak_didukung(): void
    {
        config([
            'database.default' => 'pgsql_uji',
            'database.connections.pgsql_uji' => ['driver' => 'pgsql'],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('belum didukung');
        (new DatabaseDumper())->dump($this->tmp . '/x.gz');
    }

    // ===== Jadwal =====

    public function test_backup_terdaftar_di_jadwal_harian(): void
    {
        $this->artisan('list'); // memuat routes/console.php

        $perintah = collect(app(Schedule::class)->events())->map(fn($e) => (string) $e->command);

        $this->assertTrue($perintah->contains(fn($c) => str_contains($c, 'sistem:backup')), 'sistem:backup belum dijadwalkan');
    }

    // ===== Pengaman produksi =====

    public function test_perintah_destruktif_diblokir_di_produksi_dan_tidak_di_lingkungan_lain(): void
    {
        $baca = fn() => (new \ReflectionClass(FreshCommand::class))->getStaticPropertyValue('prohibitedFromRunning');

        try {
            $this->app['env'] = 'production';
            (new AppServiceProvider($this->app))->boot();
            $this->assertTrue($baca(), 'migrate:fresh harus diblokir di produksi');

            $this->app['env'] = 'local';
            (new AppServiceProvider($this->app))->boot();
            $this->assertFalse($baca(), 'migrate:fresh tidak diblokir di lokal');
        } finally {
            DB::prohibitDestructiveCommands(false);
            $this->app['env'] = 'testing';
        }
    }
}
