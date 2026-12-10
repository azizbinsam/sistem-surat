<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\Pegawai;
use App\Models\Sekolah;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\SuratWordGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GambarFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function pngBytes(): string
    {
        $im = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    protected function gifBytes(): string
    {
        $im = imagecreatetruecolor(20, 20);
        ob_start();
        imagegif($im);

        return ob_get_clean();
    }

    protected function sekolah(array $override = []): Sekolah
    {
        return Sekolah::create($override + [
            'nama_sekolah' => 'SDN 3', 'kode_sekolah' => 'SDN3', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
        ]);
    }

    // ===== Validasi upload: hanya JPG/PNG =====

    public function test_ttd_pegawai_gif_ditolak_dan_png_diterima(): void
    {
        $user = User::factory()->create(['sekolah_id' => $this->sekolah()->id]);
        $isi = ['nama' => 'Budi', 'jabatan' => 'Guru', 'kategori' => 'guru'];

        $komponen = Volt::actingAs($user)->test('pages.pegawai.create');
        foreach ($isi as $k => $v) {
            $komponen->set($k, $v);
        }

        $komponen->set('ttd', UploadedFile::fake()->image('ttd.gif'))->call('simpan')->assertHasErrors(['ttd' => 'mimes']);

        $komponen->set('ttd', UploadedFile::fake()->image('ttd.png'))->call('simpan')->assertHasNoErrors(['ttd']);
    }

    public function test_logo_sekolah_dan_kabupaten_gif_ditolak_png_diterima(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['sekolah_id' => $this->sekolah()->id]);

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->set('logo_sekolah_baru', UploadedFile::fake()->image('a.gif'))
            ->set('logo_kabupaten_baru', UploadedFile::fake()->image('b.gif'))
            ->call('simpanProfil')
            ->assertHasErrors(['logo_sekolah_baru' => 'mimes', 'logo_kabupaten_baru' => 'mimes']);

        Volt::actingAs($user)->test('pages.pengaturan.sekolah')
            ->set('logo_sekolah_baru', UploadedFile::fake()->image('a.png'))
            ->set('logo_kabupaten_baru', UploadedFile::fake()->image('b.jpg'))
            ->call('simpanProfil')
            ->assertHasNoErrors(['logo_sekolah_baru', 'logo_kabupaten_baru']);
    }

    // ===== Generator Word: gambar tidak didukung dilewati, surat tetap jadi =====

    protected function buatTransaksi(Sekolah $sekolah, Pegawai $peminta): Transaksi
    {
        $barang = MasterBarang::create(['sekolah_id' => $sekolah->id, 'kode_barang' => 'ATK-001', 'nama_barang' => 'Kertas HVS', 'satuan_default' => 'Rim']);

        $t = Transaksi::create([
            'sekolah_id' => $sekolah->id,
            'nomor_referensi_asal' => 'REF-1',
            'tanggal_npb' => '2026-01-10', 'tanggal_spb' => '2026-01-10', 'tanggal_sppb' => '2026-01-10',
            'nomor_npb' => '000/0001/NPB-SDN3/I/2026', 'nomor_spb' => '000/0001.1/SPB-SDN3/I/2026', 'nomor_sppb' => '000/0001.2/SPPB-SDN3/I/2026',
            'pihak_peminta_id' => $peminta->id,
            'status' => 'selesai',
        ]);
        $t->items()->create(['master_barang_id' => $barang->id, 'spesifikasi' => 'Standar', 'jumlah' => 1, 'satuan' => 'Rim', 'keperluan' => 'x']);

        return $t->fresh();
    }

    public function test_generator_melewati_ttd_gif_memberi_peringatan_dan_tetap_menghasilkan_docx(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/kab.png', $this->pngBytes());
        Storage::disk('public')->put('ttd/budi.gif', $this->gifBytes());

        $sekolah = $this->sekolah(['logo_kabupaten' => 'logo/kab.png']);
        $peminta = Pegawai::create(['sekolah_id' => $sekolah->id, 'nama' => 'Budi', 'nip' => '123', 'jabatan' => 'Guru', 'kategori' => 'guru', 'ttd_path' => 'ttd/budi.gif']);
        $transaksi = $this->buatTransaksi($sekolah, $peminta);

        $generator = app(SuratWordGenerator::class);
        $path = $generator->generate($transaksi);

        $this->assertFileExists($path);
        $peringatan = $generator->peringatan();
        $this->assertCount(1, $peringatan);
        $this->assertStringContainsString('TTD Budi', $peringatan[0]);
        $this->assertStringContainsString('JPG atau PNG', $peringatan[0]);

        // logo kabupaten (PNG) tetap dimasukkan: ada berkas gambar di dalam docx
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $media = array_filter(range(0, $zip->numFiles - 1), fn($i) => str_starts_with($zip->getNameIndex($i), 'word/media/'));
        $zip->close();
        $this->assertNotEmpty($media);

        @unlink($path);
    }

    public function test_generator_dengan_ttd_png_tidak_ada_peringatan(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('ttd/budi.png', $this->pngBytes());

        $sekolah = $this->sekolah();
        $peminta = Pegawai::create(['sekolah_id' => $sekolah->id, 'nama' => 'Budi', 'nip' => '123', 'jabatan' => 'Guru', 'kategori' => 'guru', 'ttd_path' => 'ttd/budi.png']);

        $generator = app(SuratWordGenerator::class);
        $path = $generator->generate($this->buatTransaksi($sekolah, $peminta));

        $this->assertFileExists($path);
        $this->assertSame([], $generator->peringatan());

        @unlink($path);
    }

    // ===== Perintah gambar:periksa =====

    public function test_perintah_periksa_mendaftar_gambar_berformat_tidak_didukung(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('ttd/lama.gif', $this->gifBytes());
        Storage::disk('public')->put('logo/ok.png', $this->pngBytes());

        $sekolah = $this->sekolah(['logo_sekolah' => 'logo/ok.png']);
        Pegawai::create(['sekolah_id' => $sekolah->id, 'nama' => 'Budi', 'nip' => '123', 'jabatan' => 'Guru', 'kategori' => 'guru', 'ttd_path' => 'ttd/lama.gif']);

        // Tiap expectsOutputToContain memakai satu panggilan tulis keluaran. Alasan ada di baris tabel,
        // lalu satu harapan lagi untuk baris ringkasan di bawahnya.
        $this->artisan('gambar:periksa')
            ->expectsOutputToContain('Format GIF tidak didukung')
            ->expectsOutputToContain('1 gambar perlu diunggah ulang')
            ->assertExitCode(0);
    }

    public function test_perintah_periksa_melapor_bersih_kalau_semua_jpg_png(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logo/ok.png', $this->pngBytes());
        $this->sekolah(['logo_sekolah' => 'logo/ok.png']);

        $this->artisan('gambar:periksa')
            ->expectsOutputToContain('Semua logo dan TTD')
            ->assertExitCode(0);
    }
}
