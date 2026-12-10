<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\Pegawai;
use App\Models\Sekolah;
use App\Models\Transaksi;
use App\Models\User;
use App\Support\UrutanNomorReferensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UrutanNomorReferensiTest extends TestCase
{
    use RefreshDatabase;

    // ===== Pembanding murni =====

    public function test_nomor_referensi_terkecil_didahulukan(): void
    {
        $this->assertLessThan(0, UrutanNomorReferensi::bandingkan('0388/P/1.01.02.0293.001/2026', '0389/P/1.01.02.0293.001/2026'));
        $this->assertGreaterThan(0, UrutanNomorReferensi::bandingkan('0389/P/1.01.02.0293.001/2026', '0388/P/1.01.02.0293.001/2026'));
    }

    public function test_angka_depan_dibaca_sebagai_bilangan_bukan_teks(): void
    {
        $this->assertLessThan(0, UrutanNomorReferensi::bandingkan('99/P/2026', '100/P/2026'));
        $this->assertSame(0, UrutanNomorReferensi::bandingkan('0388/A', '388/A'));
    }

    public function test_angka_sama_dibandingkan_dari_sisa_nomor(): void
    {
        $this->assertLessThan(0, UrutanNomorReferensi::bandingkan('0388/P/1.01.02.0293.001/2026', '0388/P/1.01.02.0293.002/2026'));
    }

    public function test_nomor_tanpa_angka_depan_diurutkan_setelah_yang_berangka(): void
    {
        $this->assertLessThan(0, UrutanNomorReferensi::bandingkan('12/x', 'BOS-1'));
        $this->assertGreaterThan(0, UrutanNomorReferensi::bandingkan('BOS-1', '12/x'));
        $this->assertGreaterThan(0, UrutanNomorReferensi::bandingkan(null, '1/x'));
        $this->assertSame(0, UrutanNomorReferensi::bandingkan(null, null));
    }

    public function test_daftar_diurutkan_dari_nomor_terkecil(): void
    {
        $daftar = ['0390/P/2026', '0388/P/2026', '100/P/2026', '0389/P/2026', '99/P/2026'];
        usort($daftar, fn($a, $b) => UrutanNomorReferensi::bandingkan($a, $b));

        $this->assertSame(['99/P/2026', '100/P/2026', '0388/P/2026', '0389/P/2026', '0390/P/2026'], $daftar);
    }

    // ===== Penomoran saat generate =====

    protected function siapkan(): array
    {
        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3 Rangkasbitung Timur', 'kode_sekolah' => 'SDN3RKST', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
        ]);
        $ta = $sekolah->tahunAnggaran()->first();
        $ta->update(['nomor_urut_terakhir' => 5]);

        $user = User::factory()->create(['sekolah_id' => $sekolah->id]);
        $pegawai = Pegawai::create(['sekolah_id' => $sekolah->id, 'nama' => 'Budi', 'nip' => '123', 'jabatan' => 'Guru', 'kategori' => 'guru']);
        $barang = MasterBarang::create(['sekolah_id' => $sekolah->id, 'kode_barang' => 'ATK-001', 'nama_barang' => 'Kertas HVS', 'satuan_default' => 'Rim']);

        $buat = function (string $ref, string $tanggal) use ($sekolah, $pegawai, $barang) {
            $t = Transaksi::create([
                'sekolah_id' => $sekolah->id,
                'nomor_referensi_asal' => $ref,
                'tanggal_npb' => $tanggal,
                'pihak_peminta_id' => $pegawai->id,
                'status' => 'draft',
            ]);
            $t->items()->create(['master_barang_id' => $barang->id, 'spesifikasi' => 'Standar', 'jumlah' => 1, 'satuan' => 'Rim', 'keperluan' => 'x']);

            return $t;
        };

        return [$user, $buat];
    }

    public function test_tanggal_sama_urutan_ngikutin_nomor_referensi_bukan_baris_excel(): void
    {
        [$user, $buat] = $this->siapkan();

        // Baris Excel: 0389 lebih dulu (id lebih kecil), 0388 menyusul.
        $ref389 = $buat('0389/P/1.01.02.0293.001/2026', '2026-01-10');
        $ref388 = $buat('0388/P/1.01.02.0293.001/2026', '2026-01-10');

        Volt::actingAs($user)->test('pages.transaksi.index')
            ->set('selected', [$ref389->id, $ref388->id])
            ->call('generateBulk');

        $this->assertStringContainsString('/0006/', $ref388->fresh()->nomor_npb);
        $this->assertStringContainsString('/0007/', $ref389->fresh()->nomor_npb);
    }

    public function test_tanggal_tetap_didahulukan_walau_nomor_referensinya_lebih_besar(): void
    {
        [$user, $buat] = $this->siapkan();

        $awalTanggal = $buat('0399/P/2026', '2026-01-05');   // tanggal lebih awal, nomor referensi besar
        $akhirTanggal = $buat('0388/P/2026', '2026-02-05');  // tanggal lebih akhir, nomor referensi kecil

        Volt::actingAs($user)->test('pages.transaksi.index')
            ->set('selected', [$akhirTanggal->id, $awalTanggal->id])
            ->call('generateBulk');

        $this->assertStringContainsString('/0006/', $awalTanggal->fresh()->nomor_npb);
        $this->assertStringContainsString('/0007/', $akhirTanggal->fresh()->nomor_npb);
    }

    public function test_nomor_referensi_tanpa_padding_nol_diurutkan_sebagai_bilangan(): void
    {
        [$user, $buat] = $this->siapkan();

        $seratus = $buat('100/P/2026', '2026-01-10');
        $sembilanPuluhSembilan = $buat('99/P/2026', '2026-01-10');

        Volt::actingAs($user)->test('pages.transaksi.index')
            ->set('selected', [$seratus->id, $sembilanPuluhSembilan->id])
            ->call('generateBulk');

        $this->assertStringContainsString('/0006/', $sembilanPuluhSembilan->fresh()->nomor_npb);
        $this->assertStringContainsString('/0007/', $seratus->fresh()->nomor_npb);
    }
}
