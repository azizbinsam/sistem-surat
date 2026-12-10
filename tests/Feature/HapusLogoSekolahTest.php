<?php

namespace Tests\Feature;

use App\Models\Sekolah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class HapusLogoSekolahTest extends TestCase
{
    use RefreshDatabase;

    protected function sekolahDenganLogo(): array
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/sekolah.png', 'x');
        Storage::disk('public')->put('logo/kabupaten.png', 'y');

        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3', 'kode_sekolah' => 'SDN3', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
            'logo_sekolah' => 'logo/sekolah.png', 'logo_kabupaten' => 'logo/kabupaten.png',
        ]);

        return [$sekolah, User::factory()->create(['sekolah_id' => $sekolah->id])];
    }

    public function test_minta_hapus_hanya_membuka_modal_dan_belum_menghapus(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'sekolah')
            ->assertSet('hapusLogoJenis', 'sekolah')
            ->assertSee('Hapus Logo Sekolah?');

        $this->assertSame('logo/sekolah.png', $sekolah->fresh()->logo_sekolah);
        Storage::disk('public')->assertExists('logo/sekolah.png');
    }

    public function test_modal_logo_kabupaten_menampilkan_peringatan_wajib(): void
    {
        [, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'kabupaten')
            ->assertSee('Hapus Logo Kabupaten?')
            ->assertSee('wajib');
    }

    public function test_batal_menutup_modal_tanpa_menghapus(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'kabupaten')
            ->call('batalHapusLogo')
            ->assertSet('hapusLogoJenis', null);

        $this->assertSame('logo/kabupaten.png', $sekolah->fresh()->logo_kabupaten);
        Storage::disk('public')->assertExists('logo/kabupaten.png');
    }

    public function test_konfirmasi_hapus_logo_sekolah_tidak_menyentuh_logo_kabupaten(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'sekolah')
            ->call('eksekusiHapusLogo')
            ->assertSet('hapusLogoJenis', null);

        $this->assertNull($sekolah->fresh()->logo_sekolah);
        Storage::disk('public')->assertMissing('logo/sekolah.png');
        $this->assertSame('logo/kabupaten.png', $sekolah->fresh()->logo_kabupaten);
        Storage::disk('public')->assertExists('logo/kabupaten.png');
    }

    public function test_konfirmasi_hapus_logo_kabupaten(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'kabupaten')
            ->call('eksekusiHapusLogo');

        $this->assertNull($sekolah->fresh()->logo_kabupaten);
        Storage::disk('public')->assertMissing('logo/kabupaten.png');
        $this->assertSame('logo/sekolah.png', $sekolah->fresh()->logo_sekolah);
    }

    public function test_eksekusi_tanpa_minta_dulu_tidak_menghapus_apa_pun(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')->call('eksekusiHapusLogo');

        $this->assertSame('logo/sekolah.png', $sekolah->fresh()->logo_sekolah);
        $this->assertSame('logo/kabupaten.png', $sekolah->fresh()->logo_kabupaten);
    }

    public function test_jenis_logo_tidak_dikenal_diabaikan(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'ttd')
            ->assertSet('hapusLogoJenis', null)
            ->set('hapusLogoJenis', 'ttd')   // dimanipulasi dari klien
            ->call('eksekusiHapusLogo');

        $this->assertSame('logo/sekolah.png', $sekolah->fresh()->logo_sekolah);
        $this->assertSame('logo/kabupaten.png', $sekolah->fresh()->logo_kabupaten);
    }

    public function test_hapus_saat_belum_ada_logo_tidak_error(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();
        $sekolah->update(['logo_sekolah' => null]);

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'sekolah')
            ->call('eksekusiHapusLogo')
            ->assertHasNoErrors();

        $this->assertNull($sekolah->fresh()->logo_sekolah);
    }

    public function test_logo_sekolah_lain_tidak_ikut_terhapus(): void
    {
        [, $user] = $this->sekolahDenganLogo();
        Storage::disk('public')->put('logo/lain.png', 'z');
        $lain = Sekolah::create([
            'nama_sekolah' => 'SDN 9', 'kode_sekolah' => 'SDN9', 'npsn' => '20600009',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Lain', 'tempat' => 'Rangkasbitung',
            'logo_sekolah' => 'logo/lain.png',
        ]);

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->call('mintaHapusLogo', 'sekolah')
            ->call('eksekusiHapusLogo');

        $this->assertSame('logo/lain.png', $lain->fresh()->logo_sekolah);
        Storage::disk('public')->assertExists('logo/lain.png');
    }

    public function test_batal_pilih_logo_tidak_menghapus_logo_tersimpan(): void
    {
        [$sekolah, $user] = $this->sekolahDenganLogo();

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')->call('batalPilihLogo', 'sekolah');

        $this->assertSame('logo/sekolah.png', $sekolah->fresh()->logo_sekolah);
        Storage::disk('public')->assertExists('logo/sekolah.png');
    }
}
