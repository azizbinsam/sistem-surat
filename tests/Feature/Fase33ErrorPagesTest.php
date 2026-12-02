<?php

namespace Tests\Feature;

use App\Models\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 33 — halaman error bermerek (404, 403, 401, 419, 429, 500, 503 + cadangan 4xx/5xx).
 * Rute uji "/_uji-error/{kode}" dibuat di setiap test supaya kita bisa memicu abort(kode) apa saja.
 */
class Fase33ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_uji-error/{kode}', fn(int $kode) => abort($kode));
        Route::get('/_uji-error-429', fn() => abort(429, '', ['Retry-After' => 30]));
    }

    public function test_404_menampilkan_halaman_bermerek(): void
    {
        $this->get('/halaman-yang-tidak-ada-123')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('css/landing.css', false)
            ->assertSee('class="ls err-wrap"', false)
            ->assertSee(url('/dashboard'), false)
            ->assertSee('noindex', false);
    }

    #[DataProvider('daftarKode')]
    public function test_setiap_kode_punya_judul_sendiri(int $kode, string $judul): void
    {
        $this->get("/_uji-error/{$kode}")
            ->assertStatus($kode)
            ->assertSee((string) $kode)
            ->assertSee($judul);
    }

    public static function daftarKode(): array
    {
        return [
            '401' => [401, 'Perlu masuk dulu'],
            '403' => [403, 'Akses ditolak'],
            '404' => [404, 'Halaman tidak ditemukan'],
            '419' => [419, 'Halaman kedaluwarsa'],
            '429' => [429, 'Terlalu banyak permintaan'],
            '500' => [500, 'Terjadi kesalahan di server'],
            '503' => [503, 'Sedang dalam pemeliharaan'],
            '405 (cadangan 4xx)' => [405, 'Permintaan tidak dapat diproses'],
            '502 (cadangan 5xx)' => [502, 'Layanan sedang bermasalah'],
        ];
    }

    public function test_429_menampilkan_lama_menunggu_dari_header_retry_after(): void
    {
        $this->get('/_uji-error-429')
            ->assertStatus(429)
            ->assertSee('sekitar 30 detik');
    }

    public function test_429_tanpa_retry_after_tetap_tampil_wajar(): void
    {
        $this->get('/_uji-error/429')
            ->assertStatus(429)
            ->assertSee('Tunggu')
            ->assertDontSee('sekitar');
    }

    public function test_nama_dan_logo_aplikasi_dari_admin_dipakai(): void
    {
        AppSettings::current()->update(['nama_aplikasi' => 'SuratKu']);
        $this->get('/tidak-ada')->assertNotFound()->assertSee('SuratKu')->assertDontSee('brand-logo', false);

        AppSettings::current()->update(['logo_aplikasi' => 'app/logo-uji.png']);
        $this->get('/tidak-ada')->assertNotFound()->assertSee('<img class="brand-logo"', false)->assertSee('app/logo-uji.png', false);
    }

    public function test_tautan_whatsapp_admin_muncul_di_403_dan_500_bila_nomor_diatur(): void
    {
        config(['langganan.whatsapp' => '0812-3456-7890']);

        foreach ([403, 500] as $kode) {
            $this->get("/_uji-error/{$kode}")->assertStatus($kode)->assertSee('https://wa.me/6281234567890', false);
        }
        // 404 tidak perlu ajakan menghubungi admin
        $this->get('/tidak-ada')->assertNotFound()->assertDontSee('wa.me', false);
    }

    public function test_tanpa_nomor_whatsapp_tidak_ada_tautan_bantuan(): void
    {
        config(['langganan.whatsapp' => null]);

        $this->get('/_uji-error/500')->assertStatus(500)->assertDontSee('wa.me', false)->assertDontSee('Butuh bantuan?');
    }

    public function test_halaman_error_tetap_tampil_saat_database_bermasalah(): void
    {
        // Koneksi database "dibuat rusak": pembacaan nama aplikasi gagal, halaman harus jatuh ke nama bawaan, bukan ikut error.
        $koneksiAsli = config('database.default');
        config(['database.default' => 'koneksi-yang-tidak-ada']);

        try {
            $respons = $this->get('/_uji-error/500');
        } finally {
            // WAJIB dikembalikan sebelum test selesai: RefreshDatabase memakai koneksi bawaan untuk membatalkan
            // transaksi di akhir test, dan akan error kalau koneksi bawaannya masih yang rusak.
            config(['database.default' => $koneksiAsli]);
        }

        $respons->assertStatus(500)
            ->assertSee('Terjadi kesalahan di server')
            ->assertSee('Sistem Surat');
    }

    public function test_permintaan_json_tetap_dijawab_json_bukan_html(): void
    {
        $this->getJson('/tidak-ada')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
