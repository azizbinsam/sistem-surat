<?php

namespace Tests\Feature;

use App\Models\Sekolah;
use App\Models\Transaksi;
use App\Services\NomorSuratService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NomorSuratUrutTest extends TestCase
{
    use RefreshDatabase;

    public function test_urut_dari_nomor_lengkap(): void
    {
        $s = new NomorSuratService();

        $this->assertSame(12, $s->urutDariNomor('000.2.3.1/0012/NPB-SDN3RKST/IV/2026'));
    }

    public function test_urut_null_untuk_format_tidak_dikenal_tanpa_crash(): void
    {
        $s = new NomorSuratService();

        $this->assertNull($s->urutDariNomor(null));
        $this->assertNull($s->urutDariNomor(''));
        $this->assertNull($s->urutDariNomor('12A'));
        $this->assertNull($s->urutDariNomor('A/B'));
        $this->assertNull($s->urutDariNomor('000/abc/NPB-X'));
    }

    public function test_turunan_menolak_nomor_tanpa_bagian_urut(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new NomorSuratService())->turunanSpb('12A');
    }

    public function test_turunan_nomor_standar_tetap_benar(): void
    {
        $s = new NomorSuratService();

        $this->assertSame('000.2.3.1/0012.1/SPB-SDN3RKST/IV/2026', $s->turunanSpb('000.2.3.1/0012/NPB-SDN3RKST/IV/2026'));
        $this->assertSame('000.2.3.1/0012.2/SPPB-SDN3RKST/IV/2026', $s->turunanSppb('000.2.3.1/0012/NPB-SDN3RKST/IV/2026'));
    }

    public function test_generate_melewati_urut_yang_sudah_dipakai_nomor_historis(): void
    {
        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3 Rangkasbitung Timur',
            'kode_sekolah' => 'SDN3RKST',
            'nama_pemerintah' => 'PEMKAB LEBAK',
            'nama_dinas' => 'DISDIK',
            'alamat' => 'Jl. Contoh',
            'tempat' => 'Rangkasbitung',
        ]);
        $ta = $sekolah->tahunAnggaran()->first(); // counter awal 0
        $service = app(NomorSuratService::class);

        foreach ([2, 4] as $urut) {
            Transaksi::create([
                'sekolah_id' => $sekolah->id,
                'nomor_referensi_asal' => "HIST-$urut",
                'nomor_npb' => $service->formatNpb($sekolah, Carbon::parse(now()->year . '-01-15'), $urut),
                'tanggal_npb' => now()->year . '-01-15',
                'status' => 'selesai',
            ]);
        }

        $hasil = [];
        for ($i = 0; $i < 3; $i++) {
            $hasil[] = $service->urutDariNomor($service->generateNomorNpb($sekolah->fresh(), $ta->fresh(), now()));
        }

        $this->assertSame([1, 3, 5], $hasil);
        $this->assertSame(5, $ta->fresh()->nomor_urut_terakhir);
    }

    public function test_urut_terpakai_mengabaikan_nomor_non_standar(): void
    {
        $sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN Uji',
            'kode_sekolah' => 'SDNUJI',
            'nama_pemerintah' => 'PEMKAB LEBAK',
            'nama_dinas' => 'DISDIK',
            'alamat' => 'Jl. Contoh',
            'tempat' => 'Rangkasbitung',
        ]);
        $ta = $sekolah->tahunAnggaran()->first();

        Transaksi::create([
            'sekolah_id' => $sekolah->id,
            'nomor_referensi_asal' => 'HIST-LAMA',
            'nomor_npb' => '005/BOS/2019',
            'tanggal_npb' => now()->year . '-01-15',
            'status' => 'selesai',
        ]);

        $this->assertSame([], app(NomorSuratService::class)->urutTerpakai($ta));
    }
}
