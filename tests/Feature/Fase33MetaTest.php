<?php

namespace Tests\Feature;

use App\Models\AppSettings;
use App\Models\Sekolah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 33 — favicon, deskripsi, dan Open Graph (pratinjau saat tautan dibagikan).
 */
class Fase33MetaTest extends TestCase
{
    use RefreshDatabase;

    // ===== Berkas gambar =====

    public function test_berkas_favicon_dan_gambar_og_ada_dan_tidak_kosong(): void
    {
        foreach (['favicon.ico', 'favicon-32x32.png', 'icon-192.png', 'apple-touch-icon.png', 'og-image.png', 'images/logo-surat-kita.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
            $this->assertGreaterThan(0, filesize(public_path($berkas)), "$berkas kosong (0 byte)");
        }
    }

    public function test_ukuran_gambar_sesuai_standar(): void
    {
        [$lebar, $tinggi] = getimagesize(public_path('og-image.png'));
        $this->assertSame([1200, 630], [$lebar, $tinggi], 'og-image.png harus 1200x630 px');

        [$lebar, $tinggi] = getimagesize(public_path('apple-touch-icon.png'));
        $this->assertSame([180, 180], [$lebar, $tinggi], 'apple-touch-icon.png harus 180x180 px');

        $this->assertSame([32, 32], array_slice(getimagesize(public_path('favicon-32x32.png')), 0, 2));
        $this->assertSame([192, 192], array_slice(getimagesize(public_path('icon-192.png')), 0, 2));
    }

    public function test_logo_punya_latar_transparan_bukan_sudut_hitam(): void
    {
        // Logo asli berformat RGB dengan sudut hitam pekat; versi di repo harus transparan di keempat sudutnya.
        $gambar = imagecreatefrompng(public_path('images/logo-surat-kita.png'));
        $maks = imagesx($gambar) - 1;

        foreach ([[0, 0], [$maks, 0], [0, $maks], [$maks, $maks]] as [$x, $y]) {
            $alpha = (imagecolorat($gambar, $x, $y) >> 24) & 0x7F; // 127 = transparan penuh
            $this->assertSame(127, $alpha, "Piksel sudut ($x,$y) tidak transparan");
        }
    }

    public function test_nama_bawaan_aplikasi_adalah_surat_kita(): void
    {
        // Migrasi awal menanam "Sistem Surat"; migrasi 2026_12_03 menggantinya menjadi "Surat Kita".
        $this->assertSame('Surat Kita', AppSettings::current()->nama_aplikasi);

        $this->get('/')
            ->assertOk()
            ->assertSee('<meta property="og:site_name" content="Surat Kita">', false);
    }

    public function test_migrasi_nama_tidak_menimpa_nama_yang_sudah_diubah_admin(): void
    {
        AppSettings::current()->update(['nama_aplikasi' => 'SDN 3 Surat']);

        $migrasi = require database_path('migrations/2026_12_03_000001_rename_default_app_name_to_surat_kita.php');
        $migrasi->up();

        $this->assertSame('SDN 3 Surat', AppSettings::current()->nama_aplikasi);
    }

    // ===== Landing page =====

    public function test_landing_punya_favicon_deskripsi_dan_open_graph(): void
    {
        $content = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('rel="icon"', $content);
        $this->assertStringContainsString('favicon.ico', $content);
        $this->assertStringContainsString('favicon-32x32.png', $content);
        $this->assertStringContainsString('icon-192.png', $content);
        $this->assertStringContainsString('rel="apple-touch-icon"', $content);
        $this->assertStringContainsString('<meta name="description"', $content);
        $this->assertStringContainsString('<meta property="og:title"', $content);
        $this->assertStringContainsString('<meta property="og:description"', $content);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $content);
    }

    public function test_gambar_og_memakai_alamat_lengkap_https_bukan_alamat_relatif(): void
    {
        // Pratinjau WhatsApp/Facebook hanya bisa memuat gambar dari alamat lengkap (http/https), bukan "/og-image.png".
        $this->assertMatchesRegularExpression(
            '#<meta property="og:image" content="https?://[^"]+/og-image\.png(\?v=\d+)?">#',
            $this->get('/')->getContent()
        );
    }

    public function test_canonical_dan_og_url_menunjuk_ke_beranda(): void
    {
        $this->get('/')
            ->assertSee('<link rel="canonical" href="' . url('/') . '">', false)
            ->assertSee('<meta property="og:url" content="' . url('/') . '">', false);
    }

    public function test_landing_sengaja_tidak_diindeks_karena_aplikasi_internal_sekolah(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_nama_aplikasi_dari_admin_dipakai_di_title_dan_pratinjau(): void
    {
        AppSettings::current()->update(['nama_aplikasi' => 'SuratKu']);

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>SuratKu — Generate Surat NPB/SPB/SPPB Otomatis</title>', false)
            ->assertSee('<meta property="og:site_name" content="SuratKu">', false)
            ->assertSee('<meta property="og:title" content="SuratKu — Generate Surat NPB/SPB/SPPB Otomatis">', false);
    }

    public function test_landing_hanya_punya_satu_title_dan_satu_deskripsi(): void
    {
        $content = $this->get('/')->getContent();

        $this->assertSame(1, substr_count($content, '<title>'));
        $this->assertSame(1, substr_count($content, 'name="description"'));
    }

    // ===== Halaman lain =====

    public function test_halaman_login_punya_favicon_dan_boleh_diindeks(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('rel="icon"', false)
            ->assertSee('og:image', false)
            ->assertDontSee('noindex', false);
    }

    public function test_halaman_aplikasi_setelah_login_tidak_diindeks(): void
    {
        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN Meta', 'kode_sekolah' => 'SDNMETA',
            'nama_pemerintah' => 'X', 'nama_dinas' => 'Y', 'alamat' => 'Z', 'tempat' => 'W',
        ]);
        $user = User::factory()->create(['sekolah_id' => $sekolah->id]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('rel="icon"', false);
    }

    public function test_halaman_error_punya_favicon_dan_satu_tag_robots(): void
    {
        $content = $this->get('/halaman-yang-tidak-ada')->assertNotFound()->getContent();

        $this->assertStringContainsString('rel="icon"', $content);
        $this->assertSame(1, substr_count($content, 'name="robots"'));
        $this->assertStringContainsString('noindex', $content);
    }
}
