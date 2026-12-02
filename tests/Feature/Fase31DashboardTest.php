<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\RekeningDonasi;
use App\Models\Sekolah;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\MasterBarang;
use App\Models\BarangMasuk;
use App\Models\BarangMasukItem;
use App\Services\AksesTriwulanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class Fase31DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected Sekolah $sekolah;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3 Rangkasbitung Timur',
            'kode_sekolah' => 'SDN3RKST',
            'nama_pemerintah' => 'X',
            'nama_dinas' => 'Y',
            'alamat' => 'Z',
            'tempat' => 'W',
        ]);
        $this->user = User::factory()->create(['sekolah_id' => $this->sekolah->id]);
    }

    protected function dashboard()
    {
        return Volt::actingAs($this->user)->test('pages.dashboard');
    }

    protected function buatDraft(string $ref, array $extra = []): Transaksi
    {
        return Transaksi::create($extra + [
            'sekolah_id' => $this->sekolah->id,
            'nomor_referensi_asal' => $ref,
            'tanggal_npb' => '2026-02-01',
            'status' => 'draft',
        ]);
    }

    protected function buatPegawai(string $nama, ?string $ttd = null): Pegawai
    {
        return Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama' => $nama,
            'jabatan' => 'Guru',
            'kategori' => 'guru',
            'ttd_path' => $ttd,
        ]);
    }

    // ===== Dasar =====

    public function test_dashboard_render_normal_walau_data_kosong(): void
    {
        $this->dashboard()
            ->assertOk()
            ->assertSee('Belum ada transaksi')
            ->assertSee('Belum ada surat yang digenerate');
    }

    public function test_dashboard_tidak_crash_buat_user_yang_belum_punya_sekolah(): void
    {
        $user = User::factory()->create(['sekolah_id' => null]);

        Volt::actingAs($user)->test('pages.dashboard')->assertOk();
    }

    public function test_data_sekolah_lain_tidak_ikut_ke_dashboard(): void
    {
        $lain = Sekolah::create([
            'nama_sekolah' => 'SDN Lain', 'kode_sekolah' => 'SDNLAIN',
            'nama_pemerintah' => 'X', 'nama_dinas' => 'Y', 'alamat' => 'Z', 'tempat' => 'W',
        ]);
        Pegawai::create(['sekolah_id' => $lain->id, 'nama' => 'Pegawai Orang Lain', 'jabatan' => 'Guru', 'kategori' => 'guru']);
        Transaksi::create([
            'sekolah_id' => $lain->id, 'nomor_referensi_asal' => 'REF-X', 'nomor_npb' => 'NPB-MILIK-LAIN',
            'tanggal_npb' => '2026-02-01', 'status' => 'selesai',
        ]);

        $this->dashboard()
            ->assertDontSee('NPB-MILIK-LAIN')
            ->assertSee('Belum ada surat yang digenerate');
    }

    public function test_halaman_dashboard_bisa_dibuka_lewat_url(): void
    {
        $this->actingAs($this->user)->get('/dashboard')->assertOk();
    }

    // ===== 4 kartu + keterangan kecil =====

    public function test_kartu_pegawai_menampilkan_jumlah_yang_sudah_punya_ttd(): void
    {
        $this->buatPegawai('Budi', 'ttd/budi.png');
        $this->buatPegawai('Siti');

        $this->dashboard()->assertSee('1 sudah punya TTD');
    }

    public function test_kartu_draft_menandai_draft_tanpa_pihak_peminta(): void
    {
        $this->buatDraft('REF-1');
        $this->buatDraft('REF-2');

        $this->dashboard()->assertSee('2 belum ada pihak peminta');
    }

    public function test_kartu_draft_siap_generate_kalau_semua_sudah_ada_peminta(): void
    {
        $pegawai = $this->buatPegawai('Budi');
        $this->buatDraft('REF-1', ['pihak_peminta_id' => $pegawai->id]);

        $this->dashboard()
            ->assertSee('Siap di-generate')
            ->assertDontSee('belum ada pihak peminta');
    }

    // ===== Nomor surat terakhir =====

    public function test_kartu_nomor_surat_terakhir_menampilkan_nomor_urut_dan_tautan_pengaturan(): void
    {
        $this->sekolah->tahunAnggaran()->first()->update(['nomor_urut_terakhir' => 12]);

        $this->dashboard()
            ->assertSee('Nomor Surat Terakhir')
            ->assertSee('0012')
            ->assertSee('0013')
            ->assertSee('pengaturan-sekolah#penomoran', false);
    }

    // ===== Langganan =====

    public function test_kartu_langganan_tersembunyi_saat_pengunci_mati(): void
    {
        config(['langganan.pengunci_aktif' => false]);

        $this->dashboard()->assertDontSee('Status Langganan');
    }

    public function test_kartu_langganan_menampilkan_status_tiap_triwulan(): void
    {
        config([
            'langganan.pengunci_aktif' => true,
            'langganan.gratis.tahun' => 2026,
            'langganan.gratis.sampai_triwulan' => 3,
        ]);
        $ta = $this->sekolah->tahunAnggaran()->first();
        $ta->update(['tahun' => 2026]);

        // TW4 dibeli/diberikan admin -> aktif
        app(AksesTriwulanService::class)->berikanHak($this->sekolah, $ta, 4, 'manual');

        $this->dashboard()
            ->assertSee('Status Langganan')
            ->assertSee('data-tw="1" data-status="gratis"', false)
            ->assertSee('data-tw="3" data-status="gratis"', false)
            ->assertSee('data-tw="4" data-status="aktif"', false);
    }

    public function test_kartu_langganan_menandai_triwulan_yang_belum_aktif(): void
    {
        config([
            'langganan.pengunci_aktif' => true,
            'langganan.gratis.tahun' => 2026,
            'langganan.gratis.sampai_triwulan' => 3,
        ]);
        $this->sekolah->tahunAnggaran()->first()->update(['tahun' => 2026]);

        $this->dashboard()->assertSee('data-tw="4" data-status="belum"', false);
    }

    // ===== Checklist =====

    public function test_checklist_langkah_awal_muncul_untuk_sekolah_baru(): void
    {
        $this->dashboard()
            ->assertSee('Langkah Awal')
            ->assertSee('data-checklist="pegawai" data-selesai="false"', false);
    }

    public function test_checklist_menandai_langkah_yang_sudah_selesai(): void
    {
        $this->buatPegawai('Budi');
        $this->sekolah->update([
            'npsn' => '12345678', 'kontak_wa' => '6281234567890', 'email' => 'sd@contoh.sch.id',
        ]);

        $this->dashboard()
            ->assertSee('data-checklist="pegawai" data-selesai="true"', false)
            ->assertSee('data-checklist="profil" data-selesai="true"', false)
            ->assertSee('data-checklist="barang" data-selesai="false"', false);
    }

    // ===== Surat terakhir =====

    public function test_surat_terakhir_menampilkan_nomor_dan_pihak_peminta(): void
    {
        $pegawai = $this->buatPegawai('Budi Peminta');
        $this->buatDraft('REF-9', [
            'status' => 'selesai',
            'nomor_npb' => '000.2.3.1/0001/NPB-SDN3RKST/II/2026',
            'pihak_peminta_id' => $pegawai->id,
        ]);

        $this->dashboard()
            ->assertSee('000.2.3.1/0001/NPB-SDN3RKST/II/2026')
            ->assertSee('Budi Peminta');
    }

    // ===== Blok lama sudah dihapus =====

    public function test_blok_lama_stok_menipis_tren_top5_dan_dukung_kami_tidak_ada_lagi(): void
    {
        // barang dengan stok menipis + rekening donasi, supaya blok lama PASTI muncul kalau masih ada
        $barang = MasterBarang::create([
            'sekolah_id' => $this->sekolah->id, 'kode_barang' => 'A1',
            'nama_barang' => 'Kertas Menipis', 'satuan_default' => 'Rim',
        ]);
        $bpu = BarangMasuk::create(['sekolah_id' => $this->sekolah->id, 'nomor_bpu' => 'BPU-1', 'tanggal' => '2026-01-01']);
        BarangMasukItem::create(['barang_masuk_id' => $bpu->id, 'master_barang_id' => $barang->id, 'spesifikasi' => 'x', 'satuan' => 'Rim', 'jumlah' => 3]);
        RekeningDonasi::create(['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'Delix Studio', 'urutan' => 1]);

        $this->dashboard()
            ->assertDontSee('Stok Menipis')
            ->assertDontSee('Kertas Menipis')
            ->assertDontSee('Top 5 Barang')
            ->assertDontSee('Tren Barang Masuk')
            ->assertDontSee('Dukung Kami')
            ->assertDontSee('1234567890');
    }
}
