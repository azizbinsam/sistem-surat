<?php

namespace Tests\Feature;

use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\RekeningDonasiResource\Pages\CreateRekeningDonasi;
use App\Mail\NotifikasiLanggananMail;
use App\Models\Invoice;
use App\Models\RekeningDonasi;
use App\Models\Sekolah;
use App\Models\TahunAnggaran;
use App\Models\User;
use App\Services\InvoiceService;
use App\Support\KonfirmasiWhatsapp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Fase 29 — Menu Langganan: QRIS besar, salin nominal/nomor, konfirmasi WhatsApp, bukti transfer privat
 * dengan tautan bertanda tangan, dan email instan ke admin.
 */
class Fase29LanggananUiTest extends TestCase
{
    use RefreshDatabase;

    protected Sekolah $sekolah;
    protected TahunAnggaran $ta;
    protected User $user;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        config(['langganan.whatsapp' => '085156632609']);

        $this->sekolah = Sekolah::create([
            'nama_sekolah' => 'SDN 3 Rangkasbitung Timur', 'kode_sekolah' => 'SDN3RKST', 'npsn' => '20601936',
            'nama_pemerintah' => 'PEMKAB LEBAK', 'nama_dinas' => 'DISDIK', 'alamat' => 'Jl. Contoh', 'tempat' => 'Rangkasbitung',
        ]);
        $this->ta = $this->sekolah->tahunAnggaran()->first();
        $this->user = User::factory()->create(['sekolah_id' => $this->sekolah->id]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    protected function service(): InvoiceService
    {
        return app(InvoiceService::class);
    }

    protected function invoiceBaru(array $triwulan = [1]): Invoice
    {
        return $this->service()->buatInvoice($this->sekolah, $this->ta, $triwulan);
    }

    protected function invoiceMenungguVerifikasi(array $triwulan = [1]): Invoice
    {
        $invoice = $this->invoiceBaru($triwulan);
        $this->service()->uploadBukti($invoice, UploadedFile::fake()->image('bukti.jpg'));

        return $invoice->fresh();
    }

    /** Ambil tautan bukti dari isi pesan WhatsApp. */
    protected function urlBuktiDariWa(Invoice $invoice): string
    {
        parse_str((string) parse_url(KonfirmasiWhatsapp::url($invoice), PHP_URL_QUERY), $query);
        $this->assertSame(1, preg_match('~Bukti transfer: (\S+)~', $query['text'], $m));

        return $m[1];
    }

    // ===== Nomor WhatsApp =====

    public function test_nomor_whatsapp_dinormalisasi_ke_format_internasional(): void
    {
        foreach (['085156632609', '+62 851-5663-2609', '6285156632609', '85156632609', ' 0851 5663 2609 '] as $mentah) {
            $this->assertSame('6285156632609', KonfirmasiWhatsapp::nomor($mentah), "gagal untuk: {$mentah}");
        }
    }

    public function test_nomor_whatsapp_tidak_valid_menghasilkan_null(): void
    {
        foreach (['', 'abc', '123', '0', null] as $mentah) {
            $this->assertNull(KonfirmasiWhatsapp::nomor($mentah === null ? '' : $mentah), 'harus null untuk: ' . var_export($mentah, true));
        }
    }

    public function test_nomor_diambil_dari_konfigurasi_env(): void
    {
        config(['langganan.whatsapp' => '081234567890']);

        $this->assertSame('6281234567890', KonfirmasiWhatsapp::nomor());
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', KonfirmasiWhatsapp::url($this->invoiceBaru()));
    }

    public function test_tanpa_nomor_admin_tidak_ada_tautan(): void
    {
        config(['langganan.whatsapp' => '']);

        $this->assertNull(KonfirmasiWhatsapp::url($this->invoiceBaru()));
    }

    // ===== Isi pesan =====

    public function test_label_pembelian_satu_beberapa_dan_tahunan(): void
    {
        $tahun = $this->ta->tahun;

        $this->assertSame("TW4 {$tahun}", KonfirmasiWhatsapp::pembelian($this->invoiceBaru([4])));
        $this->assertSame("TW1, TW2 {$tahun}", KonfirmasiWhatsapp::pembelian($this->invoiceBaru([1, 2])->fresh()));
    }

    public function test_label_tahunan_bila_empat_triwulan(): void
    {
        $invoice = $this->invoiceBaru([1, 2, 3, 4]);

        $this->assertSame("Tahunan {$this->ta->tahun}", KonfirmasiWhatsapp::pembelian($invoice));
    }

    public function test_pesan_memuat_semua_data_yang_diminta(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi([4]);
        $invoice->update(['dibayar_at' => '2026-11-20 09:30:00']);

        $pesan = KonfirmasiWhatsapp::pesan($invoice->fresh());

        $this->assertStringContainsString('Sekolah: SDN 3 Rangkasbitung Timur', $pesan);
        $this->assertStringContainsString('No. Invoice: ' . $invoice->nomor, $pesan);
        $this->assertStringContainsString('Tanggal transaksi: 20-11-2026', $pesan);
        $this->assertStringContainsString("Pembelian: TW4 {$this->ta->tahun}", $pesan);
        $this->assertStringContainsString('Total transfer: Rp' . number_format($invoice->total_bayar, 0, ',', '.'), $pesan);
        $this->assertMatchesRegularExpression('~Bukti transfer: https?://\S+signature=\S+~', $pesan);
    }

    public function test_tautan_wa_ter_encode_dan_isi_pesan_bisa_dibaca_kembali(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();
        $url = KonfirmasiWhatsapp::url($invoice);

        $this->assertStringStartsWith('https://wa.me/6285156632609?text=', $url);
        $this->assertStringNotContainsString("\n", $url);
        $this->assertStringNotContainsString(' ', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString("Halo Admin, saya konfirmasi pembayaran langganan.\n\nSekolah:", $query['text']);
    }

    // ===== Bukti transfer: privat + tautan bertanda tangan =====

    public function test_bukti_disimpan_di_disk_privat_bukan_publik(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        Storage::disk('local')->assertExists($invoice->bukti_transfer);
        $this->assertFalse(file_exists(storage_path('app/public/' . $invoice->bukti_transfer)));
    }

    public function test_tautan_bertanda_tangan_bisa_membuka_bukti_tanpa_login(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        $this->get($this->urlBuktiDariWa($invoice))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_bukti_tanpa_tanda_tangan_ditolak(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        $this->get(route('bukti.invoice', $invoice))->assertForbidden();
    }

    public function test_bukti_dengan_tanda_tangan_dipalsukan_ditolak(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();
        $url = $this->urlBuktiDariWa($invoice);

        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
    }

    public function test_tautan_bukti_kedaluwarsa_ditolak(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();
        $url = $this->urlBuktiDariWa($invoice);

        $this->travelTo(now()->addDays(15)); // masa berlaku tautan WhatsApp 14 hari

        $this->get($url)->assertForbidden();
    }

    public function test_tautan_untuk_invoice_lain_tidak_bisa_dipakai_membuka_bukti_ini(): void
    {
        $a = $this->invoiceMenungguVerifikasi([1]);
        $b = $this->invoiceMenungguVerifikasi([2]);
        $urlA = $this->urlBuktiDariWa($a);

        // ganti id invoice di tautan -> tanda tangan tidak cocok lagi
        $this->get(str_replace('/bukti-transfer/' . $a->id, '/bukti-transfer/' . $b->id, $urlA))->assertForbidden();
    }

    // ===== Halaman invoice =====

    public function test_tombol_whatsapp_hanya_saat_menunggu_verifikasi(): void
    {
        $baru = $this->invoiceBaru([1]);
        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $baru])
            ->assertDontSee('Konfirmasi via WhatsApp');

        $menunggu = $this->invoiceMenungguVerifikasi([2]);
        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $menunggu])
            ->assertSee('Konfirmasi via WhatsApp')
            ->assertSee('https://wa.me/6285156632609?text=', false);

        $this->service()->setujui($menunggu, $this->admin);
        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $menunggu->fresh()])
            ->assertDontSee('Konfirmasi via WhatsApp');
    }

    public function test_tombol_whatsapp_tidak_tampil_bila_nomor_admin_tidak_diatur(): void
    {
        config(['langganan.whatsapp' => '']);
        $invoice = $this->invoiceMenungguVerifikasi();

        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $invoice])
            ->assertDontSee('Konfirmasi via WhatsApp');
    }

    public function test_qris_tampil_besar_di_atas_dengan_keterangan_di_bawah(): void
    {
        RekeningDonasi::create(['nama_bank' => 'QRIS', 'nomor_rekening' => null, 'atas_nama' => null, 'foto' => 'rekening-donasi/qris.png', 'urutan' => 1]);
        $invoice = $this->invoiceBaru();

        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $invoice])
            ->assertSee(asset('storage/rekening-donasi/qris.png'), false)
            ->assertSee('Perbesar')
            ->assertSee('Unduh')
            ->assertSee('Salin nominal')
            ->assertDontSee('a.n.')                    // atas nama kosong tidak ditampilkan
            ->assertDontSee('Salin nomor rekening')   // nomor kosong: tidak ada tombol salin
            ->assertSeeInOrder(['qris.png', 'Unduh', 'text-zinc-900 text-base'], false); // gambar → tombol → keterangan
    }

    public function test_rekening_biasa_menampilkan_nomor_dan_tombol_salin(): void
    {
        RekeningDonasi::create(['nama_bank' => 'BCA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'Delix Studio', 'urutan' => 1]);
        $invoice = $this->invoiceBaru();

        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $invoice])
            ->assertSee('1234567890')
            ->assertSee('a.n. Delix Studio')
            ->assertSee('Salin nomor rekening');
    }

    public function test_tombol_salin_nominal_membawa_angka_polos_tanpa_titik(): void
    {
        $invoice = $this->invoiceBaru();

        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $invoice])
            ->assertSee('data-teks="' . $invoice->total_bayar . '"', false);
    }

    public function test_link_lihat_bukti_di_halaman_invoice_bertanda_tangan(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        Volt::actingAs($this->user)->test('pages.langganan.invoice', ['invoice' => $invoice])
            ->assertSee('Lihat bukti')
            ->assertSee('/bukti-transfer/' . $invoice->id, false)
            ->assertSee('signature=', false);
    }

    // ===== Riwayat invoice =====

    public function test_riwayat_menampilkan_konfirmasi_whatsapp_hanya_untuk_menunggu_verifikasi(): void
    {
        $this->invoiceBaru([1]); // menunggu pembayaran

        Volt::actingAs($this->user)->test('pages.langganan.index')
            ->assertDontSee('Konfirmasi WhatsApp');

        $this->invoiceMenungguVerifikasi([2]);

        Volt::actingAs($this->user)->test('pages.langganan.index')
            ->assertSee('Konfirmasi WhatsApp')
            ->assertSee('https://wa.me/6285156632609?text=', false);
    }

    // ===== Email instan ke admin =====

    public function test_upload_bukti_mengirim_email_instan_ke_admin_dengan_tautan_bertanda_tangan(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi([4]);

        Mail::assertSent(NotifikasiLanggananMail::class, fn($m) => $m->tampilan === 'bukti-diunggah'
            && $m->hasTo($this->admin->email)
            && $m->data['nomorInvoice'] === $invoice->nomor
            && $m->data['namaSekolah'] === 'SDN 3 Rangkasbitung Timur'
            && str_contains($m->data['buktiUrl'], 'signature='));
    }

    public function test_email_admin_dirender_tanpa_error(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        $html = (new NotifikasiLanggananMail('Tes', 'bukti-diunggah', [
            'nomorInvoice' => $invoice->nomor, 'namaSekolah' => 'SDN Contoh', 'daftarTriwulan' => 'TW1 2026',
            'totalBayar' => '39.017', 'buktiUrl' => 'https://contoh.test/bukti', 'adminUrl' => 'https://contoh.test/admin/invoices',
        ]))->render();

        $this->assertStringContainsString('SDN Contoh', $html);
        $this->assertStringContainsString('Lihat bukti transfer', $html);
    }

    public function test_gagal_kirim_email_admin_tidak_menggagalkan_upload(): void
    {
        $invoice = $this->invoiceBaru();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->service()->uploadBukti($invoice, UploadedFile::fake()->image('bukti.jpg'));

        $this->assertSame(Invoice::MENUNGGU_VERIFIKASI, $invoice->fresh()->status);
    }

    // ===== Panel admin =====

    public function test_tombol_lihat_bukti_admin_memakai_tautan_bertanda_tangan(): void
    {
        $invoice = $this->invoiceMenungguVerifikasi();

        $url = $invoice->urlBukti(now()->addHours((int) config('langganan.bukti.tautan_admin_jam')));
        $this->assertStringContainsString('signature=', $url);

        Livewire::actingAs($this->admin)->test(ListInvoices::class)
            ->assertTableActionVisible('bukti', $invoice);
    }

    public function test_rekening_pembayaran_boleh_hanya_gambar_qris(): void
    {
        Storage::fake('public');

        Livewire::actingAs($this->admin)->test(CreateRekeningDonasi::class)
            ->fillForm(['nama_bank' => 'QRIS', 'urutan' => 1])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('rekening_donasi', ['nama_bank' => 'QRIS', 'nomor_rekening' => null, 'atas_nama' => null]);
    }
}
