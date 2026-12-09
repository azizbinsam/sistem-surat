<?php

namespace Tests\Feature;

use App\Models\AppSettings;
use App\Models\Banner;
use App\Models\VideoTutorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 33 — Landing page dari desain HTML buatan sendiri, disambungkan ke data admin:
 * logo & nama aplikasi, banner (tepat di bawah hero), playlist video tutorial, harga & jendela gratis.
 */
class Fase33LandingTest extends TestCase
{
    use RefreshDatabase;

    protected function banner(array $attr = []): Banner
    {
        return Banner::create($attr + [
            'judul' => 'Promo', 'gambar_desktop' => 'banners/d.jpg', 'gambar_mobile' => 'banners/m.jpg',
            'teks_alt' => 'Banner Landing Fase 33', 'lokasi' => 'landing', 'urutan' => 0, 'aktif' => true,
        ]);
    }

    protected function video(string $judul, string $url, int $urutan, ?string $deskripsi = null): VideoTutorial
    {
        return VideoTutorial::create(['judul' => $judul, 'deskripsi' => $deskripsi, 'url_youtube' => $url, 'urutan' => $urutan]);
    }

    // ===== Gaya desain =====

    public function test_stylesheet_landing_dimuat_dan_halaman_dibungkus_kelas_ls(): void
    {
        $this->assertFileExists(public_path('css/landing.css'));

        $this->get('/')
            ->assertOk()
            ->assertSee('css/landing.css', false)
            ->assertSee('<div class="ls">', false);
    }

    // ===== Logo & nama dari admin =====

    public function test_nama_aplikasi_dari_admin_dipakai_di_navbar_dan_footer(): void
    {
        AppSettings::current()->update(['nama_aplikasi' => 'SuratKu']);

        $content = $this->get('/')->assertOk()->getContent();

        $this->assertGreaterThanOrEqual(3, substr_count($content, 'SuratKu')); // title, navbar, footer
        $this->assertStringNotContainsString('Sistem Surat', $content);
    }

    public function test_logo_dari_admin_dipakai_di_navbar(): void
    {
        AppSettings::current()->update(['logo_aplikasi' => 'app/logo-uji.png']);
        $nama = AppSettings::current()->nama_aplikasi;

        // Navbar memakai komponen <x-app-logo>: gambar logo dengan alt = nama aplikasi.
        $this->get('/')
            ->assertOk()
            ->assertSee('<img src="/storage/app/logo-uji.png"', false)
            ->assertSee('alt="' . e($nama) . '"', false);
    }

    public function test_tanpa_logo_dipakai_nama_aplikasi_sebagai_teks(): void
    {
        $nama = AppSettings::current()->nama_aplikasi;

        $this->get('/')
            ->assertOk()
            ->assertSee('<span class="font-bold text-lg">' . e($nama) . '</span>', false)
            ->assertDontSee('logo-uji', false);
    }

    // ===== Banner di bawah hero =====

    public function test_banner_tampil_tepat_di_bawah_hero_sebelum_fitur(): void
    {
        $this->banner();

        $content = $this->get('/')->assertOk()->assertSee('Banner Landing Fase 33')->getContent();

        $hero = strpos($content, 'class="hero"');
        $banner = strpos($content, 'banner-section');
        $fitur = strpos($content, 'id="fitur"');

        $this->assertNotFalse($hero);
        $this->assertNotFalse($banner);
        $this->assertLessThan($banner, $hero);
        $this->assertLessThan($fitur, $banner);
    }

    public function test_tanpa_banner_seluruh_bagian_banner_tidak_dirender(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('banner-section', false)
            ->assertDontSee('data-banner-slider', false);
    }

    public function test_banner_khusus_dashboard_tidak_muncul_di_landing(): void
    {
        $this->banner(['teks_alt' => 'Hanya Dashboard', 'lokasi' => 'dashboard']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Hanya Dashboard')
            ->assertDontSee('banner-section', false);
    }

    public function test_banner_tidak_lagi_berupa_promo_tertulis_tangan(): void
    {
        // Promo desain lama ("31 Desember 2026", dst.) tidak sesuai aturan sistem; banner kini hanya dari admin.
        $this->get('/')
            ->assertOk()
            ->assertDontSee('31 Desember 2026')
            ->assertDontSee('28 Februari 2027')
            ->assertDontSee('GRATIS SEPENUHNYA');
    }

    // ===== Playlist video tutorial dari admin =====

    public function test_playlist_dibangun_dari_video_admin_dan_video_pertama_langsung_diputar(): void
    {
        $this->video('Video Pertama', 'https://youtu.be/dQw4w9WgXcQ', 1, 'Deskripsi pertama');
        $this->video('Video Kedua', 'https://www.youtube.com/watch?v=abcdefghijk', 2, 'Deskripsi kedua');

        $this->get('/')
            ->assertOk()
            ->assertSee('id="tutorial"', false)
            ->assertSee('href="#tutorial"', false)
            ->assertSee('VIDEO 1 DARI 2')
            ->assertSee('2 VIDEO')
            ->assertSee('<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0"', false)
            ->assertSee('data-embed="https://www.youtube.com/embed/abcdefghijk"', false)
            ->assertSee('Deskripsi kedua');
    }

    public function test_tanpa_video_bagian_dan_tautan_tutorial_hilang(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="tutorial"', false)
            ->assertDontSee('href="#tutorial"', false)
            ->assertDontSee('playlist-list', false);
    }

    public function test_video_dengan_link_tidak_valid_tidak_membuat_halaman_error(): void
    {
        $this->video('Video Rusak', 'https://example.com/bukan-video', 1);

        $this->get('/')
            ->assertOk()
            ->assertSee('Video Rusak')
            ->assertSee('Link video ini belum bisa dibaca')
            ->assertDontSee('<iframe', false);
    }

    public function test_judul_video_dari_admin_di_escape(): void
    {
        $this->video('<script>alert(1)</script>', 'https://youtu.be/dQw4w9WgXcQ', 1);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    // ===== Harga, gratis, dan kuota dari sistem =====

    public function test_kuota_percobaan_mengikuti_konfigurasi(): void
    {
        config(['langganan.kuota_percobaan' => 5]);

        $this->get('/')
            ->assertOk()
            ->assertSee('5 generate surat gratis')
            ->assertDontSee('3 generate surat gratis');
    }

    public function test_masa_berlaku_invoice_mengikuti_konfigurasi(): void
    {
        config(['langganan.jatuh_tempo_hari' => 10]);

        $this->get('/')->assertOk()->assertSee('Invoice berlaku 10 hari.');
    }

    public function test_pengumuman_atas_memakai_jendela_gratis_dari_konfigurasi(): void
    {
        config(['langganan.gratis' => ['tahun' => 2026, 'sampai_triwulan' => 3, 'tampil_di_landing' => true]]);

        $this->get('/')->assertOk()->assertSee('class="announcement"', false)->assertSee('Gratis untuk Triwulan 1–3 Tahun Anggaran 2026');
    }

    // ===== Klaim lama yang tidak sesuai fitur sekarang =====

    public function test_fitur_yang_sudah_dihapus_dari_dashboard_tidak_diiklankan(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('alert kalau menipis')
            ->assertDontSee('barang paling sering diminta')
            ->assertDontSee('tren barang masuk-keluar');
    }

    // ===== Kartu harga simetris =====

    public function test_kedua_kartu_harga_punya_baris_keterangan_supaya_sejajar(): void
    {
        $content = $this->get('/')->assertOk()->getContent();

        // satu baris keterangan di tiap kartu: "Bayar hanya saat dibutuhkan" (Triwulan) dan "≈ ... per triwulan" (Tahunan)
        $this->assertSame(2, substr_count($content, 'class="equiv'));
        $this->assertSame(2, substr_count($content, 'class="price-card'));
    }
}
