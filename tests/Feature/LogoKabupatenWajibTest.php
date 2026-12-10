<?php

namespace Tests\Feature;

use App\Models\Sekolah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoKabupatenWajibTest extends TestCase
{
    use RefreshDatabase;

    protected function userSekolah(array $override = []): User
    {
        $sekolah = Sekolah::create($override + [
            'nama_sekolah' => 'SDN 3', 'kode_sekolah' => 'SDN3', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
        ]);

        return User::factory()->create(['sekolah_id' => $sekolah->id]);
    }

    public function test_checklist_logo_belum_selesai_tanpa_logo_kabupaten_walau_logo_sekolah_ada(): void
    {
        $user = $this->userSekolah(['logo_sekolah' => 'logo/sekolah.png', 'logo_kabupaten' => null]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-checklist="logo" data-selesai="false"', false);
    }

    public function test_checklist_logo_selesai_dengan_logo_kabupaten_walau_tanpa_logo_sekolah(): void
    {
        $user = $this->userSekolah(['logo_sekolah' => null, 'logo_kabupaten' => 'logo/kabupaten.png']);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-checklist="logo" data-selesai="true"', false);
    }

    public function test_halaman_pengeluaran_menampilkan_peringatan_kalau_logo_kabupaten_kosong(): void
    {
        $user = $this->userSekolah(['logo_kabupaten' => null]);

        $this->actingAs($user)->get('/transaksi')
            ->assertOk()
            ->assertSee('data-peringatan="logo-kabupaten"', false);
    }

    public function test_halaman_pengeluaran_tanpa_peringatan_kalau_logo_kabupaten_ada(): void
    {
        $user = $this->userSekolah(['logo_kabupaten' => 'logo/kabupaten.png']);

        $this->actingAs($user)->get('/transaksi')
            ->assertOk()
            ->assertDontSee('data-peringatan="logo-kabupaten"', false);
    }
}
