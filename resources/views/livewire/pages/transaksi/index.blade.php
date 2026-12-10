<?php

use App\Models\Pegawai;
use App\Models\Transaksi;
use App\Services\AksesTriwulanService;
use App\Services\NomorSuratService;
use App\Services\PersediaanService;
use App\Services\SuratWordGenerator;
use App\Support\UrutanNomorReferensi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use App\Livewire\Concerns\HasCustomPagination;
use App\Livewire\Concerns\FiltersByPeriode;

new #[Layout('layouts.app')] class extends Component {
    use WithPagination, HasCustomPagination, FiltersByPeriode;

    public string $search = '';
    public string $filterStatus = '';
    public string $sortBy = 'tanggal_npb';
    public string $sortDir = 'desc';
    public string $perPage = '10';

    protected array $kolomBolehSort = ['nomor_referensi_asal', 'nomor_npb', 'tanggal_npb'];

    public array $pihakPeminta = [];
    public array $selected = [];
    public ?string $errorMsg = null;

    /** Peringatan non-fatal saat unduh Word (mis. TTD/logo dilewati karena formatnya tidak didukung). */
    public ?string $peringatanMsg = null;
    /** true kalau generate ditolak karena triwulannya belum dibeli — buat nampilin tautan ke halaman Langganan. */
    public bool $perluBeli = false;

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function sortir(string $kolom): void
    {
        if (!in_array($kolom, $this->kolomBolehSort, true)) {
            return;
        }

        if ($this->sortBy === $kolom) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $kolom;
            $this->sortDir = 'asc';
        }
    }

    public function updated($name, $value): void
    {
        if (Str::startsWith($name, 'pihakPeminta.')) {
            $transaksiId = (int) Str::after($name, 'pihakPeminta.');

            $transaksi = Transaksi::where('sekolah_id', auth()->user()->sekolah_id)->findOrFail($transaksiId);
            if ($value && !Pegawai::where('sekolah_id', auth()->user()->sekolah_id)->whereKey($value)->exists()) {
                abort(403);
            }

            $transaksi->update(['pihak_peminta_id' => $value ?: null]);

            session()->flash('success', 'Pihak peminta berhasil diperbarui.');
        }
    }

    // ===== Hapus (satuan & bulk), lewat modal konfirmasi =====
    public ?int $idHapusSatuan = null;
    public bool $modeHapusBulk = false;
    public bool $modalHapusTampil = false;
    /** Ringkasan transaksi yang bakal kena hapus, buat ditampilin di modal (termasuk yang nomor suratnya bakal hilang). */
    public array $transaksiTerpengaruh = [];

    public function mintaHapusSatuan(int $id): void
    {
        $this->idHapusSatuan = $id;
        $this->modeHapusBulk = false;
        $this->transaksiTerpengaruh = $this->ambilRingkasanTransaksi([$id]);
        $this->modalHapusTampil = true;
    }

    public function mintaHapusBulk(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $this->modeHapusBulk = true;
        $this->transaksiTerpengaruh = $this->ambilRingkasanTransaksi($this->selected);
        $this->modalHapusTampil = true;
    }

    protected function ambilRingkasanTransaksi(array $ids): array
    {
        return Transaksi::where('sekolah_id', auth()->user()->sekolah_id)
            ->whereIn('id', $ids)
            ->get(['id', 'nomor_referensi_asal', 'nomor_npb'])
            ->map(fn($t) => ['nomor_referensi_asal' => $t->nomor_referensi_asal, 'nomor_npb' => $t->nomor_npb])
            ->toArray();
    }

    public function batalHapus(): void
    {
        $this->idHapusSatuan = null;
        $this->modeHapusBulk = false;
        $this->modalHapusTampil = false;
        $this->transaksiTerpengaruh = [];
    }

    public function eksekusiHapus(): void
    {
        $sekolahId = auth()->user()->sekolah_id;

        if ($this->modeHapusBulk) {
            $jumlah = Transaksi::where('sekolah_id', $sekolahId)->whereIn('id', $this->selected)->count();
            // items ikut kehapus via cascade, otomatis ngefek ke ledger (live-computed)
            Transaksi::where('sekolah_id', $sekolahId)->whereIn('id', $this->selected)->delete();
            session()->flash('success', "{$jumlah} transaksi berhasil dihapus.");
            $this->selected = [];
        } else {
            $transaksi = Transaksi::where('sekolah_id', $sekolahId)->findOrFail($this->idHapusSatuan);
            $transaksi->delete();
            session()->flash('success', 'Transaksi berhasil dihapus.');
        }

        $this->batalHapus();
    }

    // ===== Batalkan nomor surat (satuan & bulk) — buat kasus salah generate
    // (kode sekolah/nomor urut yang keliru pas surat itu dibuat) =====
    public ?int $idBatalkanNomor = null;
    public bool $modeBatalkanNomorBulk = false;
    public bool $modalBatalkanNomorTampil = false;
    public bool $nomorBisaDikembalikan = false; // dipakai mode satuan
    public string $nomorNpbAkanDibatalkan = ''; // dipakai mode satuan
    public array $ringkasanBatalkanNomorBulk = ['bisa' => [], 'tidak_bisa' => []]; // dipakai mode bulk

    public function mintaBatalkanNomor(int $id): void
    {
        $transaksi = Transaksi::where('sekolah_id', auth()->user()->sekolah_id)
            ->with('tahunAnggaran')
            ->findOrFail($id);

        if (!$transaksi->nomor_npb) {
            return;
        }

        $urutTransaksiIni = app(NomorSuratService::class)->urutDariNomor($transaksi->nomor_npb);

        $this->idBatalkanNomor = $id;
        $this->modeBatalkanNomorBulk = false;
        $this->nomorNpbAkanDibatalkan = $transaksi->nomor_npb;
        // Cuma boleh "dikembalikan" ke antrian urut kalau ini beneran nomor
        // TERAKHIR yang dikeluarin di tahun anggaran itu — kalau udah ada surat
        // lain sesudahnya, jangan disentuh sama sekali (hindari nomor bentrok).
        $this->nomorBisaDikembalikan = $urutTransaksiIni !== null && $urutTransaksiIni === (int) $transaksi->tahunAnggaran->nomor_urut_terakhir;
        $this->modalBatalkanNomorTampil = true;
    }

    public function mintaBatalkanNomorBulk(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $sekolahId = auth()->user()->sekolah_id;
        $transaksiList = Transaksi::where('sekolah_id', $sekolahId)->whereIn('id', $this->selected)->whereNotNull('nomor_npb')->with('tahunAnggaran')->get();

        if ($transaksiList->isEmpty()) {
            $this->errorMsg = 'Transaksi yang dipilih belum ada yang punya nomor surat.';
            return;
        }

        $this->ringkasanBatalkanNomorBulk = $this->simulasikanBatalkanNomorBulk($transaksiList);
        $this->modeBatalkanNomorBulk = true;
        $this->modalBatalkanNomorTampil = true;
    }

    /**
     * Simulasi urutan reclaim nomor TANPA nulis ke DB — buat preview di modal
     * konfirmasi sebelum user beneran eksekusi. Diproses per tahun anggaran
     * (jaga-jaga kalau yang di-select ada dari tahun anggaran beda), dan
     * dalam tiap grup diurutkan dari nomor TERBESAR ke TERKECIL biar reclaim-nya
     * maksimal (misal 3 nomor terakhir yang dibatalkan sekaligus, semuanya bisa
     * kereclaim beruntun, bukan cuma yang paling besar doang).
     */
    protected function simulasikanBatalkanNomorBulk(\Illuminate\Support\Collection $transaksiList): array
    {
        $bisa = [];
        $tidakBisa = [];

        foreach ($transaksiList->groupBy('tahun_anggaran_id') as $grup) {
            $counterSimulasi = (int) $grup->first()->tahunAnggaran->nomor_urut_terakhir;
            $terurut = $grup->sortByDesc(fn($t) => app(NomorSuratService::class)->urutDariNomor($t->nomor_npb) ?? 0);

            foreach ($terurut as $t) {
                $urut = app(NomorSuratService::class)->urutDariNomor($t->nomor_npb);
                if ($urut === $counterSimulasi) {
                    $bisa[] = $t->nomor_npb;
                    $counterSimulasi--;
                } else {
                    $tidakBisa[] = $t->nomor_npb;
                }
            }
        }

        return ['bisa' => $bisa, 'tidak_bisa' => $tidakBisa];
    }

    public function batalBatalkanNomor(): void
    {
        $this->idBatalkanNomor = null;
        $this->modeBatalkanNomorBulk = false;
        $this->nomorNpbAkanDibatalkan = '';
        $this->nomorBisaDikembalikan = false;
        $this->ringkasanBatalkanNomorBulk = ['bisa' => [], 'tidak_bisa' => []];
        $this->modalBatalkanNomorTampil = false;
    }

    public function eksekusiBatalkanNomor(): void
    {
        $sekolahId = auth()->user()->sekolah_id;

        if ($this->modeBatalkanNomorBulk) {
            $transaksiList = Transaksi::where('sekolah_id', $sekolahId)->whereIn('id', $this->selected)->whereNotNull('nomor_npb')->with('tahunAnggaran')->get();

            foreach ($transaksiList->groupBy('tahun_anggaran_id') as $grup) {
                $tahunAnggaran = $grup->first()->tahunAnggaran;
                $terurut = $grup->sortByDesc(fn($t) => app(NomorSuratService::class)->urutDariNomor($t->nomor_npb) ?? 0);

                foreach ($terurut as $t) {
                    $urut = app(NomorSuratService::class)->urutDariNomor($t->nomor_npb);
                    if ($urut === (int) $tahunAnggaran->nomor_urut_terakhir) {
                        $tahunAnggaran->decrement('nomor_urut_terakhir');
                        $tahunAnggaran->refresh();
                    }
                }
            }

            Transaksi::where('sekolah_id', $sekolahId)
                ->whereIn('id', $this->selected)
                ->whereNotNull('nomor_npb')
                ->update(['nomor_npb' => null, 'nomor_spb' => null, 'nomor_sppb' => null, 'tanggal_spb' => null, 'tanggal_sppb' => null, 'status' => 'draft']);

            session()->flash('success', 'Generate transaksi terpilih berhasil dibatalkan. Statusnya kembali menjadi draft.');
            $this->selected = [];
        } else {
            $transaksi = Transaksi::where('sekolah_id', $sekolahId)->with('tahunAnggaran')->findOrFail($this->idBatalkanNomor);

            if ($transaksi->nomor_npb) {
                $urutTransaksiIni = app(NomorSuratService::class)->urutDariNomor($transaksi->nomor_npb);

                if ($urutTransaksiIni === (int) $transaksi->tahunAnggaran->nomor_urut_terakhir) {
                    $transaksi->tahunAnggaran->decrement('nomor_urut_terakhir');
                }
            }

            $transaksi->update(['nomor_npb' => null, 'nomor_spb' => null, 'nomor_sppb' => null, 'tanggal_spb' => null, 'tanggal_sppb' => null, 'status' => 'draft']);
            session()->flash('success', 'Generate berhasil dibatalkan. Statusnya kembali menjadi draft; generate ulang untuk mendapat nomor baru.');
        }

        $this->batalBatalkanNomor();
    }

    // ===== GENERATE (buat nomor surat) — TIDAK mengunduh file. Unduh Word ada di method terpisah di bawah.
    // Satu klik "Generate" = beri nomor NPB/SPB/SPPB + ubah status jadi "selesai".

    public function generate(int $transaksiId, NomorSuratService $nomorService): void
    {
        $this->errorMsg = null;
        $this->perluBeli = false;

        $this->jalankanGenerate([$transaksiId], $nomorService, false);
    }

    public function generateBulk(NomorSuratService $nomorService): void
    {
        $this->errorMsg = null;
        $this->perluBeli = false;

        if (empty($this->selected)) {
            $this->errorMsg = 'Pilih minimal 1 transaksi untuk generate.';
            return;
        }

        $this->jalankanGenerate($this->selected, $nomorService, true);
    }

    /**
     * Inti generate satuan & bulk. Semua perubahan dibungkus DB::transaction: kalau ada satu
     * yang gagal di tengah jalan, SEMUANYA dibatalkan (nomor urut tidak "bolong" separuh jalan).
     */
    protected function jalankanGenerate(array $ids, NomorSuratService $nomorService, bool $bulk): void
    {
        $daftar = Transaksi::where('sekolah_id', auth()->user()->sekolah_id)
            ->whereIn('id', $ids)
            ->with('sekolah', 'tahunAnggaran')
            // Nomor urut surat harus ngikutin kronologis tanggal transaksi, BUKAN urutan
            // klik/pilih/halaman user pas nge-select checkbox. generateNomorNpb() cuma
            // nge-increment counter polos sesuai urutan dipanggil, jadi urutan di sini
            // yang nentuin urutan penomoran akhirnya.
            // Di dalam tanggal yang SAMA, urutannya ngikutin nomor referensi terkecil (0388 sebelum 0389),
            // BUKAN urutan baris Excel. Diurutkan di PHP (angka depan dibaca sebagai bilangan) supaya
            // hasilnya sama di SQLite dan MySQL.
            ->get()
            ->sort(fn($a, $b) => strcmp($a->tanggal_npb->format('Y-m-d'), $b->tanggal_npb->format('Y-m-d'))
                ?: UrutanNomorReferensi::bandingkan($a->nomor_referensi_asal, $b->nomor_referensi_asal)
                ?: $a->id <=> $b->id)
            ->values();

        // yang sudah "selesai" dilewati (nomornya sudah ada, tidak boleh dibuat ulang)
        $belumGenerate = $daftar->where('status', '!=', 'selesai')->values();

        if ($belumGenerate->isEmpty()) {
            $this->errorMsg = $bulk
                ? 'Semua transaksi yang dipilih sudah di-generate.'
                : 'Transaksi ini sudah di-generate.';
            return;
        }

        $belumMapping = $belumGenerate->filter(fn($t) => !$t->pihak_peminta_id);
        if ($belumMapping->isNotEmpty()) {
            $this->errorMsg = $bulk
                ? 'Generate dibatalkan. Ada transaksi yang pihak pemintanya belum dipilih: ' . $belumMapping->pluck('nomor_referensi_asal')->implode(', ')
                : 'Pihak yang meminta belum dipilih. Lengkapi dulu sebelum generate surat.';
            return;
        }

        // Pengunci langganan (doc/LANGGANAN.md §4): triwulan dari tanggal transaksi harus sudah dibeli,
        // atau masih ada kuota percobaan. Kalau saklar config('langganan.pengunci_aktif') mati, selalu lolos.
        $sekolah = auth()->user()->sekolah;
        $cek = app(AksesTriwulanService::class)->periksaGenerate($sekolah, $belumGenerate);

        if (!$cek['boleh']) {
            $this->errorMsg = $cek['pesan'];
            $this->perluBeli = true;
            return;
        }

        DB::transaction(function () use ($belumGenerate, $nomorService, $sekolah, $cek) {
            foreach ($belumGenerate as $transaksi) {
                // Muat ulang + kunci baris ini: kalau proses lain (tab lain / klik ganda) sudah
                // men-generate transaksi ini, lewati — jangan buat nomor kedua yang menimpa nomor pertama.
                $segar = Transaksi::whereKey($transaksi->id)->lockForUpdate()->first();
                if (!$segar || $segar->status === 'selesai') {
                    continue;
                }

                // nomor_npb bisa sudah terisi (data historis dari Excel) — kalau begitu jangan dibuat ulang
                if (!$segar->nomor_npb) {
                    $nomorNpb = $nomorService->generateNomorNpb($transaksi->sekolah, $transaksi->tahunAnggaran, $transaksi->tanggal_npb);

                    $transaksi->update([
                        'nomor_npb' => $nomorNpb,
                        'nomor_spb' => $nomorService->turunanSpb($nomorNpb),
                        'nomor_sppb' => $nomorService->turunanSppb($nomorNpb),
                        'tanggal_spb' => $transaksi->tanggal_npb,
                        'tanggal_sppb' => $transaksi->tanggal_npb,
                    ]);
                }

                $transaksi->update(['status' => 'selesai']);
            }

            // kuota percobaan dicatat di transaksi DB yang sama: kalau generate gagal, kuota ikut batal.
            // Batal Generate TIDAK mengembalikan kuota (supaya tidak bisa diakali).
            if ($cek['pakai_kuota'] > 0) {
                $sekolah->increment('generate_percobaan_terpakai', $cek['pakai_kuota']);
            }
        });

        $jumlah = $belumGenerate->count();
        $dilewati = $daftar->count() - $jumlah;
        $infoLogo = $sekolah->logo_kabupaten ? '' : ' Catatan: logo kabupaten belum diunggah, kop surat akan kosong di bagian itu.';
        $infoKuota = $cek['pakai_kuota'] > 0
            ? ' Memakai ' . $cek['pakai_kuota'] . ' kuota percobaan gratis (sisa ' . ($cek['sisa_kuota'] - $cek['pakai_kuota']) . ').'
            : '';

        if ($bulk) {
            $pesan = "{$jumlah} transaksi berhasil di-generate. Klik \"Unduh Word (ZIP)\" untuk mengunduh suratnya.";
            if ($dilewati > 0) {
                $pesan .= " ({$dilewati} transaksi yang sudah di-generate dilewati.)";
            }
            session()->flash('success', $pesan . $infoKuota . $infoLogo);
        } else {
            session()->flash('success', 'Surat berhasil di-generate dengan nomor ' . $belumGenerate->first()->nomor_npb . '. Pakai menu aksi → Unduh Word untuk mengunduhnya.' . $infoKuota . $infoLogo);
        }
    }

    // ===== UNDUH WORD — bikin file dari data yang SUDAH di-generate, lalu download. Tidak mengubah nomor/status.

    protected function teksPeringatanGambar(SuratWordGenerator $wordGenerator): ?string
    {
        $daftar = $wordGenerator->peringatan();

        return $daftar
            ? 'Surat tetap dibuat, tetapi ada gambar yang dilewati: ' . implode(' ', $daftar) . ' Perbaiki gambarnya (Pengaturan Sekolah / data Pegawai), lalu unduh ulang.'
            : null;
    }

    public function unduhWord(int $transaksiId, SuratWordGenerator $wordGenerator)
    {
        $this->errorMsg = null;
        $this->peringatanMsg = null;

        $transaksi = Transaksi::where('sekolah_id', auth()->user()->sekolah_id)
            ->with('sekolah', 'tahunAnggaran')
            ->findOrFail($transaksiId);

        if ($transaksi->status !== 'selesai' || !$transaksi->nomor_npb) {
            $this->errorMsg = 'Surat ini belum di-generate. Klik Generate dulu sebelum mengunduh.';
            return;
        }

        if (!$transaksi->pihak_peminta_id || !$transaksi->pihakPeminta) {
            $this->errorMsg = 'Pihak yang meminta belum dipilih untuk surat ini. Pilih dulu di kolom Pihak Peminta, lalu unduh lagi.';
            return;
        }

        $path = $wordGenerator->generate($transaksi);
        $this->peringatanMsg = $this->teksPeringatanGambar($wordGenerator);

        return response()->download($path)->deleteFileAfterSend(true);
    }

    public function unduhWordBulk(SuratWordGenerator $wordGenerator)
    {
        $this->errorMsg = null;
        $this->peringatanMsg = null;

        if (empty($this->selected)) {
            $this->errorMsg = 'Pilih minimal 1 transaksi untuk diunduh.';
            return;
        }

        $daftar = Transaksi::where('sekolah_id', auth()->user()->sekolah_id)
            ->whereIn('id', $this->selected)
            ->where('status', 'selesai')
            ->whereNotNull('nomor_npb')
            ->with('sekolah', 'tahunAnggaran')
            ->orderBy('tanggal_npb')
            ->orderBy('id')
            ->get();

        if ($daftar->isEmpty()) {
            $this->errorMsg = 'Belum ada transaksi terpilih yang sudah di-generate. Generate dulu sebelum mengunduh.';
            return;
        }

        $dilewati = count($this->selected) - $daftar->count();

        $tanpaPeminta = $daftar->filter(fn($t) => !$t->pihak_peminta_id);
        if ($tanpaPeminta->isNotEmpty()) {
            $this->errorMsg = 'Unduh dibatalkan. Pihak peminta belum dipilih untuk: ' . $tanpaPeminta->pluck('nomor_referensi_asal')->implode(', ');
            return;
        }

        $paths = [];
        $zipPath = storage_path('app/generated/bulk_surat_' . auth()->id() . '_' . Str::random(10) . '.zip');

        try {
            foreach ($daftar as $transaksi) {
                $paths[] = $wordGenerator->generate($transaksi);
            }
            $this->peringatanMsg = $this->teksPeringatanGambar($wordGenerator);

            File::ensureDirectoryExists(storage_path('app/generated'));
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Gagal membuat file ZIP.');
            }
            foreach ($paths as $path) {
                $zip->addFile($path, basename($path));
            }
            $zip->close();
        } catch (\Throwable $e) {
            report($e);
            $this->errorMsg = 'Gagal menyiapkan file Word. Coba lagi, atau unduh satu per satu untuk menemukan transaksi yang bermasalah.';
            return;
        } finally {
            foreach ($paths as $path) {
                @unlink($path);
            }
        }

        if ($dilewati > 0) {
            session()->flash('success', "{$daftar->count()} surat diunduh. {$dilewati} transaksi masih draft sehingga dilewati — generate dulu kalau mau ikut diunduh.");
        }

        return response()->download($zipPath)->deleteFileAfterSend(true);
    }

    public function with(PersediaanService $service): array
    {
        $sekolahId = auth()->user()->sekolah_id;

        $query = Transaksi::where('sekolah_id', $sekolahId)
            // orWhere WAJIB dibungkus closure: tanpa itu SQL jadi "sekolah_id=? AND ref LIKE ? OR nomor_npb LIKE ?"
            // dan OR-nya melonggarkan filter sekolah_id.
            ->when($this->search, fn($q) => $q->where(fn($w) => $w
                ->where('nomor_referensi_asal', 'like', "%{$this->search}%")
                ->orWhere('nomor_npb', 'like', "%{$this->search}%")))
            ->when($this->filterStatus, fn($q) => $q->where('status', $this->filterStatus))
            ->withCount('items')
            ->with('items.masterBarang', 'pihakPeminta', 'tahunAnggaran');

        $query = $this->terapkanFilterPeriode($query, 'tanggal_npb');

        $daftarTransaksi = $query->orderBy($this->sortBy, $this->sortDir)->paginate($this->perPage === 'semua' ? 100000 : (int) $this->perPage);

        foreach ($daftarTransaksi as $t) {
            if ($t->status === 'draft' && !array_key_exists($t->id, $this->pihakPeminta)) {
                $this->pihakPeminta[$t->id] = $t->pihak_peminta_id;
            }

            foreach ($t->items as $item) {
                $item->sisa_sebelum = $service->sisaSebelumTransaksi($item->master_barang_id, $t);
            }
        }

        return [
            'daftarTransaksi' => $daftarTransaksi,
            'daftarPegawai' => Pegawai::where('sekolah_id', $sekolahId)->orderBy('nama')->get(),
            'jumlahDraft' => Transaksi::where('sekolah_id', $sekolahId)->where('status', 'draft')->count(),
            'jumlahSelesai' => Transaksi::where('sekolah_id', $sekolahId)->where('status', 'selesai')->count(),
            'tahunPeriode' => $this->tahunPeriode(),
            'pengunciAktif' => app(AksesTriwulanService::class)->pengunciAktif(),
            'hakMap' => app(AksesTriwulanService::class)->hakAktifMap(auth()->user()->sekolah),
            'sisaKuota' => app(AksesTriwulanService::class)->kuotaPercobaanSisa(auth()->user()->sekolah),
        ];
    }
}; ?>

<div>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-zinc-900">Pengeluaran Barang</h1>
            <p class="text-sm text-zinc-500 mt-1">Kelola permintaan barang, generate nomor surat, lalu unduh suratnya dalam format Word.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('transaksi.create') }}" wire:navigate>
                <x-secondary-button>+ Tambah Manual</x-secondary-button>
            </a>
            <a href="{{ route('transaksi.upload') }}" wire:navigate>
                <x-primary-button>+ Upload Excel</x-primary-button>
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="mb-4 p-3 bg-emerald-50 text-emerald-700 rounded-lg text-sm border border-emerald-100">
            {{ session('success') }}</div>
    @endif
    @if (!auth()->user()->sekolah?->logo_kabupaten)
        <div data-peringatan="logo-kabupaten" class="mb-4 p-3 bg-amber-50 text-amber-800 rounded-lg text-sm border border-amber-200">
            Logo kabupaten belum diunggah, jadi kop surat akan kosong di bagian itu.
            <a href="{{ route('pengaturan.sekolah') }}#kop-surat" wire:navigate class="font-semibold underline ml-1">Unggah di Pengaturan Sekolah</a>
        </div>
    @endif
    @if ($errorMsg)
        <div class="mb-4 p-3 bg-red-50 text-red-700 rounded-lg text-sm border border-red-100">{{ $errorMsg }}
            @if ($perluBeli)
                <a href="{{ route('langganan.index') }}" wire:navigate class="font-semibold underline ml-1">Beli paket di menu
                    Langganan</a>
            @endif
        </div>
    @endif

    @if ($peringatanMsg)
        <div data-peringatan="gambar" class="mb-4 p-3 bg-amber-50 text-amber-800 rounded-lg text-sm border border-amber-200">{{ $peringatanMsg }}</div>
    @endif

    <div class="mb-4 flex flex-col sm:flex-row gap-3">
        <div class="relative max-w-sm flex-1">
            <svg class="w-4 h-4 text-zinc-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none"
                stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input wire:model.live.debounce.300ms="search" type="text"
                placeholder="Cari no. referensi/nomor surat..."
                class="w-full pl-10 pr-4 py-2.5 border-zinc-200 rounded-lg shadow-sm text-sm focus:border-emerald-500 focus:ring-emerald-500">
        </div>
        <select wire:model.live="filterStatus"
            class="w-full sm:w-56 py-2.5 border-zinc-200 rounded-lg shadow-sm text-sm focus:border-emerald-500 focus:ring-emerald-500">
            <option value="">Semua Status</option>
            <option value="draft">Draft ({{ $jumlahDraft }})</option>
            <option value="selesai">Sudah di-generate ({{ $jumlahSelesai }})</option>
        </select>
        <x-per-page-selector />
    </div>

    <div class="mb-4">
        <x-filter-periode :tahun="$tahunPeriode" :aktif="$this->sedangFilterPeriode()" />
    </div>

    @if (count($selected) > 0)
        <div class="mb-3 p-3 bg-zinc-100 rounded-lg flex items-center justify-between">
            <span class="text-sm text-zinc-700">{{ count($selected) }} transaksi dipilih</span>
            <div class="space-x-2">
                <button wire:click="generateBulk" wire:loading.attr="disabled"
                    class="px-3 py-1.5 bg-zinc-800 text-white text-xs rounded-lg hover:bg-zinc-700">Generate
                    Terpilih</button>
                <button wire:click="unduhWordBulk" wire:loading.attr="disabled"
                    class="px-3 py-1.5 bg-emerald-600 text-white text-xs rounded-lg hover:bg-emerald-500">Unduh Word
                    (ZIP)</button>
                <button wire:click="mintaHapusBulk"
                    class="px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-500">Hapus
                    Terpilih</button>
                <button wire:click="mintaBatalkanNomorBulk"
                    class="px-3 py-1.5 bg-amber-600 text-white text-xs font-medium rounded-lg hover:bg-amber-500">Batal
                    Generate Terpilih</button>
            </div>
        </div>
    @endif

    <div class="bg-white rounded-xl border border-zinc-100 shadow-sm overflow-visible">
        <table class="min-w-full divide-y divide-zinc-100">
            <thead class="bg-zinc-50">
                <tr>
                    <th class="pl-4 pr-2 py-3 w-10">
                        <input type="checkbox" class="rounded"
                            wire:click="$set('selected', $event.target.checked ? {{ $daftarTransaksi->pluck('id') }} : [])">
                    </th>
                    <x-th-sortable column="nomor_referensi_asal" :sortBy="$sortBy" :sortDir="$sortDir">No.
                        Referensi</x-th-sortable>
                    <x-th-sortable column="nomor_npb" :sortBy="$sortBy" :sortDir="$sortDir">Nomor Surat</x-th-sortable>
                    <x-th-sortable column="tanggal_npb" :sortBy="$sortBy" :sortDir="$sortDir">Tanggal</x-th-sortable>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-zinc-500 uppercase tracking-wider">Rincian
                        Barang</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-zinc-500 uppercase tracking-wider">Pihak
                        Meminta</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-zinc-500 uppercase tracking-wider">Status
                    </th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-zinc-500 uppercase tracking-wider">Aksi
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($daftarTransaksi as $t)
                    <tr wire:key="transaksi-{{ $t->id }}" class="hover:bg-zinc-50">
                        <td class="pl-4 pr-2 py-2"><input type="checkbox" class="rounded" wire:model.live="selected"
                                value="{{ $t->id }}">
                        </td>
                        <td class="px-4 py-3 text-sm font-medium text-zinc-900">{{ $t->nomor_referensi_asal }}</td>
                        <td class="px-4 py-3 text-sm text-zinc-500">{{ $t->nomor_npb ?? '-' }}</td>
                        <td class="px-4 py-3 text-sm text-zinc-500">{{ $t->tanggal_npb->format('d-m-Y') }}</td>
                        <td class="px-4 py-3 text-sm text-zinc-600">
                            <ul class="space-y-0.5">
                                @foreach ($t->items as $item)
                                    <li>
                                        {{ $item->masterBarang->nama_barang }} — {{ $item->jumlah }}
                                        {{ $item->satuan }}
                                        @if ($item->sisa_sebelum < $item->jumlah)
                                            <a href="{{ route('persediaan.riwayat', $item->masterBarang) }}"
                                                wire:navigate class="text-red-600 text-xs underline">⚠ stok kurang, cek
                                                riwayat BPU</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </td>
                        <td class="px-4 py-3 text-sm w-56">
                            @if ($t->status === 'draft')
                                <x-combobox :options="$daftarPegawai->map(
                                    fn($p) => ['id' => $p->id, 'label' => $p->nama . ' (' . $p->jabatan . ')'],
                                )" :model="'pihakPeminta.' . $t->id" placeholder="Cari pegawai..." />
                            @else
                                {{ $t->pihakPeminta->nama ?? '-' }}
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm">
                            <span
                                class="px-2 py-0.5 rounded-full text-xs font-medium
                                {{ $t->status === 'selesai' ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-100 text-zinc-600' }}">
                                {{ $t->status === 'selesai' ? 'Sudah di-generate' : 'Draft' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-sm text-right">
                            <x-action-dropdown>
                                <a href="{{ route('transaksi.edit', $t) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-zinc-700 hover:bg-zinc-50">Edit</a>
                                @if ($t->status !== 'selesai')
                                    @php
                                        $twBaris = $t->tanggal_npb->quarter;
                                        $terkunci = $pengunciAktif && $sisaKuota < 1 && !isset($hakMap[$t->tahun_anggaran_id . '-' . $twBaris])
                                            && !app(\App\Services\AksesTriwulanService::class)->gratisBerdasarkanAturan((int) ($t->tahunAnggaran->tahun ?? 0), $twBaris);
                                    @endphp
                                    <button wire:click="generate({{ $t->id }})" wire:loading.attr="disabled"
                                        wire:target="generate({{ $t->id }})"
                                        class="block w-full text-left px-4 py-2 text-sm text-zinc-700 hover:bg-zinc-50">Generate
                                        @if ($terkunci)
                                            <span class="text-xs text-amber-600">🔒 beli TW{{ $twBaris }}</span>
                                        @endif
                                    </button>
                                @else
                                    <button wire:click="unduhWord({{ $t->id }})" wire:loading.attr="disabled"
                                        wire:target="unduhWord({{ $t->id }})"
                                        class="block w-full text-left px-4 py-2 text-sm text-emerald-700 hover:bg-emerald-50">Unduh
                                        Word</button>
                                @endif
                                @if ($t->nomor_npb)
                                    <button wire:click="mintaBatalkanNomor({{ $t->id }})"
                                        class="block w-full text-left px-4 py-2 text-sm text-amber-700 hover:bg-amber-50">Batal
                                        Generate</button>
                                @endif
                                <div class="border-t border-zinc-100 my-1"></div>
                                <button wire:click="mintaHapusSatuan({{ $t->id }})"
                                    class="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">Hapus</button>
                            </x-action-dropdown>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-5 py-16 text-center">
                            <svg class="w-10 h-10 text-zinc-300 mx-auto mb-3" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <p class="text-sm text-zinc-500">
                                @if ($search || $filterStatus || $this->sedangFilterPeriode())
                                    Tidak ada transaksi yang cocok dengan pencarian/filter.
                                @else
                                    Belum ada data transaksi.
                                @endif
                            </p>
                            @if (!$search && !$filterStatus && !$this->sedangFilterPeriode())
                                <a href="{{ route('transaksi.create') }}" wire:navigate
                                    class="text-sm text-emerald-600 font-medium hover:underline mt-1 inline-block">+
                                    Tambah
                                    transaksi pertama</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $daftarTransaksi->links() }}</div>

    <x-modal-konfirmasi-hapus :show="$modalHapusTampil" :title="$modeHapusBulk ? 'Hapus ' . count($selected) . ' Transaksi?' : 'Hapus Transaksi Ini?'">
        @if ($modeHapusBulk)
            <p>{{ count($selected) }} transaksi yang dipilih akan dihapus. Tindakan ini tidak bisa dibatalkan.</p>
        @else
            <p>Transaksi <strong>{{ $transaksiTerpengaruh[0]['nomor_referensi_asal'] ?? '' }}</strong> akan dihapus.
                Tindakan ini
                tidak bisa dibatalkan.</p>
        @endif

        @php $punyaNomorSurat = array_filter($transaksiTerpengaruh, fn($t) => !empty($t['nomor_npb'])); @endphp
        @if (!empty($punyaNomorSurat))
            <div class="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                <p class="text-xs font-medium text-amber-800 mb-1">⚠ Nomor surat berikut akan ikut hilang:</p>
                <ul class="text-xs text-amber-700 list-disc list-inside space-y-0.5 max-h-40 overflow-y-auto">
                    @foreach ($punyaNomorSurat as $t)
                        <li>{{ $t['nomor_npb'] }} ({{ $t['nomor_referensi_asal'] }})</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </x-modal-konfirmasi-hapus>

    @if ($modalBatalkanNomorTampil)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-zinc-900/40" wire:click="batalBatalkanNomor"></div>

            <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md max-h-[calc(100dvh-2rem)] flex flex-col"
                @keydown.escape.window="$wire.batalBatalkanNomor()">
                <div class="flex items-start gap-3 mb-1 p-6 pb-0 shrink-0">
                    <div class="w-10 h-10 rounded-full bg-amber-50 flex items-center justify-center shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round" class="text-amber-600">
                            <path
                                d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z">
                            </path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    </div>
                    <div class="min-w-0 pt-1.5">
                        <h3 class="font-semibold text-zinc-900">
                            {{ $modeBatalkanNomorBulk ? 'Batal Generate ' . (count($ringkasanBatalkanNomorBulk['bisa']) + count($ringkasanBatalkanNomorBulk['tidak_bisa'])) . ' Transaksi?' : 'Batal Generate Surat Ini?' }}
                        </h3>
                    </div>
                </div>

                <div class="text-sm text-zinc-600 mt-3 pl-[76px] pr-6 space-y-3 overflow-y-auto min-h-0 flex-1">
                    @if ($modeBatalkanNomorBulk)
                        <p>Nomor surat pada transaksi yang dipilih akan dikosongkan, statusnya balik jadi
                            <strong>draft</strong>. Generate ulang buat dapat nomor baru setelah data diperbaiki.</p>

                        @if (!empty($ringkasanBatalkanNomorBulk['bisa']))
                            <div class="text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg p-2.5 text-xs">
                                <p class="font-medium mb-1">✓ {{ count($ringkasanBatalkanNomorBulk['bisa']) }} nomor
                                    bakal dikembalikan ke antrian urut:</p>
                                <ul class="list-disc list-inside space-y-0.5 max-h-40 overflow-y-auto">
                                    @foreach ($ringkasanBatalkanNomorBulk['bisa'] as $nomor)
                                        <li>{{ $nomor }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if (!empty($ringkasanBatalkanNomorBulk['tidak_bisa']))
                            <div class="text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5 text-xs">
                                <p class="font-medium mb-1">⚠ {{ count($ringkasanBatalkanNomorBulk['tidak_bisa']) }}
                                    nomor akan hilang permanen (sudah ada surat lain sesudahnya):</p>
                                <ul class="list-disc list-inside space-y-0.5 max-h-40 overflow-y-auto">
                                    @foreach ($ringkasanBatalkanNomorBulk['tidak_bisa'] as $nomor)
                                        <li>{{ $nomor }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @else
                        <p>Nomor <strong>{{ $nomorNpbAkanDibatalkan }}</strong> akan dikosongkan. Status transaksi
                            ini balik jadi <strong>draft</strong>, dan kamu bisa generate ulang buat dapat nomor baru
                            setelah data (kode sekolah, dsb.) diperbaiki.</p>

                        @if ($nomorBisaDikembalikan)
                            <p class="text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg p-2.5 text-xs">
                                ✓ Ini nomor <strong>terakhir</strong> yang dikeluarkan — nomor urutnya bakal
                                dikembalikan, jadi generate berikutnya bisa reuse nomor yang sama (nggak ada nomor
                                yang bolong/kelewat).
                            </p>
                        @else
                            <p class="text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5 text-xs">
                                ⚠ Sudah ada surat lain yang dibuat setelah ini — nomor urutnya <strong>tidak
                                    bisa</strong> dikembalikan (demi menghindari nomor bentrok/duplikat). Nomor ini
                                akan hilang permanen, generate berikutnya dapat nomor baru yang lebih besar.
                            </p>
                        @endif
                    @endif
                </div>

                <div class="flex justify-end gap-2 px-6 py-4 mt-4 border-t border-zinc-100 shrink-0">
                    <button type="button" wire:click="batalBatalkanNomor"
                        class="px-4 py-2 text-sm font-medium text-zinc-600 rounded-lg hover:bg-zinc-100">
                        Batal
                    </button>
                    <button type="button" wire:click="eksekusiBatalkanNomor"
                        class="px-4 py-2 text-sm font-medium text-white bg-amber-600 rounded-lg hover:bg-amber-500">
                        Ya, Batal Generate
                    </button>
                </div>
            </div>
        </div>
    @endif
    <x-loading-overlay target="generate,generateBulk" pesan="Sedang generate nomor surat, mohon tunggu…" />
    <x-loading-overlay target="unduhWord,unduhWordBulk" pesan="Sedang menyiapkan file Word, mohon tunggu…" />
</div>