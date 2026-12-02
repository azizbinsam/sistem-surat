<?php

namespace Tests\Feature;

use App\Filament\Resources\SekolahResource\Pages\ListSekolahs;
use App\Mail\NotifikasiLanggananMail;
use App\Models\Sekolah;
use App\Models\User;
use App\Support\NomorTelepon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Fase 30 — Registrasi ulang yang rapi: wizard 3 langkah, kontak wajib, nomor urut terakhir,
 * kelengkapan profil, pantauan admin, dan pengingat registrasi yang belum selesai.
 */
class Fase30OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected User $baru;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->baru = User::factory()->create(['sekolah_id' => null, 'role' => 'sekolah']);
    }

    protected function wizard()
    {
        return Volt::actingAs($this->baru)->test('pages.onboarding.lengkapi-profil');
    }

    protected function isiLangkah1($komponen)
    {
        return $komponen
            ->set('nama_sekolah', 'SDN 3 Rangkasbitung Timur')
            ->set('npsn', '20601936')
            ->set('kode_sekolah', 'sdn3rkst')
            ->set('alamat', 'Jl. Contoh No. 1')
            ->set('tempat', 'Rangkasbitung');
    }

    protected function isiLangkah2($komponen)
    {
        return $komponen->set('kontak_wa', '0812-3456-7890')->set('email', 'sdn3@contoh.id');
    }

    protected function isiLangkah3($komponen, string $nomorUrut = '0')
    {
        return $komponen
            ->set('nama_pemerintah', 'PEMERINTAH KABUPATEN LEBAK')
            ->set('nama_dinas', 'DINAS PENDIDIKAN')
            ->set('nomor_urut_terakhir', $nomorUrut);
    }

    // ===== Wizard =====

    public function test_mulai_di_langkah_1(): void
    {
        $this->wizard()->assertSet('langkah', 1)->assertSee('Langkah 1 dari 3')->assertSee('Data Sekolah');
    }

    public function test_langkah_1_kosong_tidak_bisa_lanjut(): void
    {
        $this->wizard()
            ->call('lanjut')
            ->assertSet('langkah', 1)
            ->assertHasErrors(['nama_sekolah', 'npsn', 'kode_sekolah', 'alamat', 'tempat']);
    }

    public function test_alur_lengkap_langkah_demi_langkah_dan_data_tersimpan(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k)->call('lanjut')->assertSet('langkah', 2)->assertHasNoErrors();
        $this->isiLangkah2($k)->call('lanjut')->assertSet('langkah', 3)->assertHasNoErrors();
        $this->isiLangkah3($k, '40')->call('simpan')->assertHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

        $sekolah = Sekolah::where('npsn', '20601936')->first();
        $this->assertNotNull($sekolah);
        $this->assertSame('SDN3RKST', $sekolah->kode_sekolah);          // huruf besar
        $this->assertSame('6281234567890', $sekolah->kontak_wa);        // dinormalisasi
        $this->assertSame('sdn3@contoh.id', $sekolah->email);
        $this->assertSame($sekolah->id, $this->baru->fresh()->sekolah_id);
        $this->assertSame(40, (int) $sekolah->tahunAnggaran()->first()->nomor_urut_terakhir);
    }

    public function test_nomor_urut_awal_nol_dan_boleh_dibiarkan(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k);
        $this->isiLangkah2($k);
        $this->isiLangkah3($k)->call('simpan')->assertHasNoErrors();

        $this->assertSame(0, (int) Sekolah::first()->tahunAnggaran()->first()->nomor_urut_terakhir);
    }

    public function test_kembali_menampilkan_langkah_sebelumnya_dengan_data_utuh(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k)->call('lanjut')->call('kembali')->assertSet('langkah', 1)->assertSet('npsn', '20601936');
    }

    public function test_kembali_di_langkah_1_tidak_error(): void
    {
        $this->wizard()->call('kembali')->assertSet('langkah', 1);
    }

    // ===== Validasi =====

    public function test_whatsapp_dan_email_wajib_di_langkah_2(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k)->call('lanjut');

        $k->call('lanjut')->assertSet('langkah', 2)->assertHasErrors(['kontak_wa', 'email']);
    }

    public function test_whatsapp_tidak_valid_ditolak_dengan_pesan_jelas(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k)->call('lanjut');

        $k->set('kontak_wa', '12345')->set('email', 'sdn3@contoh.id')
            ->call('lanjut')
            ->assertHasErrors('kontak_wa')
            ->assertSee('Nomor WhatsApp tidak valid');
    }

    public function test_email_harus_format_email(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k)->call('lanjut');

        $k->set('kontak_wa', '081234567890')->set('email', 'bukan-email')->call('lanjut')->assertHasErrors(['email' => 'email']);
    }

    public function test_npsn_harus_8_digit_angka(): void
    {
        foreach (['123', '2060193a', '206019366', ''] as $salah) {
            $this->wizard()->set('npsn', $salah)->call('lanjut')->assertHasErrors('npsn');
        }
    }

    public function test_npsn_yang_sudah_terdaftar_ditolak(): void
    {
        Sekolah::create([
            'nama_sekolah' => 'SDN Lain', 'kode_sekolah' => 'LAIN', 'npsn' => '20601936',
            'nama_pemerintah' => 'X', 'nama_dinas' => 'Y', 'alamat' => 'Z', 'tempat' => 'W',
        ]);

        $this->isiLangkah1($this->wizard())->call('lanjut')->assertHasErrors(['npsn' => 'unique']);
    }

    public function test_nomor_urut_harus_bilangan_bulat_tidak_negatif(): void
    {
        foreach (['-1', '1.5', 'abc', ''] as $salah) {
            $k = $this->wizard();
            $this->isiLangkah1($k);
            $this->isiLangkah2($k);
            $this->isiLangkah3($k, $salah)->call('simpan')->assertHasErrors('nomor_urut_terakhir');
        }
    }

    public function test_simpan_melompat_ke_langkah_pertama_yang_bermasalah(): void
    {
        $k = $this->wizard();
        $this->isiLangkah1($k);              // langkah 1 benar
        $this->isiLangkah3($k);              // langkah 3 benar, langkah 2 (kontak) kosong

        $k->call('simpan')->assertSet('langkah', 2)->assertHasErrors(['kontak_wa', 'email']);
        $this->assertSame(0, Sekolah::count());
    }

    public function test_simpan_tidak_membuat_sekolah_kalau_ada_yang_kurang(): void
    {
        $this->wizard()->call('simpan')->assertSet('langkah', 1);

        $this->assertSame(0, Sekolah::count());
        $this->assertNull($this->baru->fresh()->sekolah_id);
    }

    // ===== Normalisasi nomor =====

    public function test_normalisasi_nomor_telepon(): void
    {
        foreach (['081234567890', '0812-3456-7890', '+62 812 3456 7890', '6281234567890', '81234567890'] as $mentah) {
            $this->assertSame('6281234567890', NomorTelepon::normalisasi($mentah), $mentah);
        }
        foreach ([null, '', 'abc', '123', '0'] as $salah) {
            $this->assertNull(NomorTelepon::normalisasi($salah), var_export($salah, true));
        }
    }

    // ===== Pengaturan Sekolah =====

    public function test_pengaturan_sekolah_menormalkan_whatsapp_dan_menolak_yang_salah(): void
    {
        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3', 'kode_sekolah' => 'SDN3', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
        ]);
        $user = User::factory()->create(['sekolah_id' => $sekolah->id]);

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->set('kontak_wa', 'abc')
            ->call('simpanProfil')
            ->assertHasErrors('kontak_wa');

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->set('kontak_wa', '0812-3456-7890')
            ->call('simpanProfil')
            ->assertHasNoErrors();

        $this->assertSame('6281234567890', $sekolah->fresh()->kontak_wa);
    }

    // ===== Kelengkapan profil =====

    protected function sekolahLengkap(array $override = []): Sekolah
    {
        return Sekolah::create($override + [
            'nama_sekolah' => 'SDN 3', 'kode_sekolah' => 'SDN3', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
            'kontak_wa' => '6281234567890', 'email' => 'sdn3@contoh.id',
        ]);
    }

    public function test_kelengkapan_profil_lengkap_100_persen(): void
    {
        $k = $this->sekolahLengkap()->kelengkapan();

        $this->assertSame(100, $k['persen']);
        $this->assertTrue($k['lengkap']);
        $this->assertSame([], $k['kurang']);
    }

    public function test_kelengkapan_menyebut_data_yang_kosong(): void
    {
        $k = $this->sekolahLengkap(['npsn' => '20601937', 'kontak_wa' => null, 'email' => ''])->kelengkapan();

        $this->assertFalse($k['lengkap']);
        $this->assertSame(['WhatsApp', 'Email sekolah'], $k['kurang']);
        $this->assertSame(75, $k['persen']); // 6 dari 8 data wajib
    }

    public function test_scope_profil_belum_lengkap(): void
    {
        $lengkap = $this->sekolahLengkap();
        $kurang = $this->sekolahLengkap(['npsn' => '20601937', 'kontak_wa' => null]);
        $kosongString = $this->sekolahLengkap(['npsn' => '20601938', 'email' => '']);

        $ids = Sekolah::profilBelumLengkap()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$kurang->id, $kosongString->id], $ids);
        $this->assertNotContains($lengkap->id, $ids);
    }

    // ===== Admin =====

    public function test_admin_melihat_kelengkapan_filter_dan_tombol_whatsapp(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lengkap = $this->sekolahLengkap();
        $kurang = $this->sekolahLengkap(['nama_sekolah' => 'SDN Kurang', 'npsn' => '20601937', 'kontak_wa' => null]);

        Livewire::actingAs($admin)->test(ListSekolahs::class)
            ->assertCanSeeTableRecords([$lengkap, $kurang])
            ->assertTableColumnStateSet('kelengkapan', '100%', $lengkap)
            ->assertTableColumnStateSet('kelengkapan', '88%', $kurang) // 7 dari 8
            ->assertTableActionVisible('whatsapp', $lengkap)
            ->assertTableActionHidden('whatsapp', $kurang)
            ->filterTable('profil_belum_lengkap')
            ->assertCanSeeTableRecords([$kurang])
            ->assertCanNotSeeTableRecords([$lengkap]);
    }

    // ===== Pengingat registrasi belum selesai =====

    protected function penggunaDaftar(int $hariLalu, array $override = []): User
    {
        return User::factory()->create($override + [
            'sekolah_id' => null, 'role' => 'sekolah', 'email_verified_at' => now(), 'created_at' => now()->subDays($hariLalu),
        ]);
    }

    public function test_pengingat_dikirim_2_dan_6_hari_setelah_mendaftar(): void
    {
        $dua = $this->penggunaDaftar(2);
        $enam = $this->penggunaDaftar(6);
        $this->penggunaDaftar(4);   // bukan hari pengingat
        $this->penggunaDaftar(0);

        $this->artisan('sekolah:ingatkan-onboarding')->assertSuccessful();

        Mail::assertSent(NotifikasiLanggananMail::class, 2);
        Mail::assertSent(NotifikasiLanggananMail::class, fn($m) => $m->tampilan === 'lengkapi-profil' && $m->hasTo($dua->email));
        Mail::assertSent(NotifikasiLanggananMail::class, fn($m) => $m->hasTo($enam->email));
    }

    public function test_pengingat_tidak_dikirim_ke_yang_sudah_punya_sekolah_atau_belum_verifikasi_email(): void
    {
        $sekolah = $this->sekolahLengkap();
        $this->penggunaDaftar(2, ['sekolah_id' => $sekolah->id]);
        $this->penggunaDaftar(2, ['email_verified_at' => null]);
        $this->penggunaDaftar(2, ['role' => 'admin']);

        $this->artisan('sekolah:ingatkan-onboarding')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_email_pengingat_dirender_dan_memuat_tautan_registrasi(): void
    {
        $html = (new NotifikasiLanggananMail('Tes', 'lengkapi-profil', ['nama' => 'Budi', 'url' => 'https://contoh.test/lengkapi-profil']))->render();

        $this->assertStringContainsString('Halo Budi', $html);
        $this->assertStringContainsString('https://contoh.test/lengkapi-profil', $html);
    }

    public function test_perintah_menolak_format_tanggal_salah(): void
    {
        $this->artisan('sekolah:ingatkan-onboarding', ['--tanggal' => '20-11-2026'])->assertFailed();
    }
}
