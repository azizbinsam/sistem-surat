<?php

use App\Models\BarangMasuk;
use App\Models\Invoice;
use App\Models\MasterBarang;
use App\Models\Pegawai;
use App\Models\Transaksi;
use App\Services\AksesTriwulanService;
use App\Services\TahunAnggaranResolver;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public function with(AksesTriwulanService $akses, TahunAnggaranResolver $resolver): array
    {
        $sekolah = auth()->user()->sekolah;

        // User yang belum punya sekolah (harusnya sudah di-redirect middleware ke wizard registrasi,
        // ini cuma jaga-jaga supaya halaman tidak error) -> kirim data kosong.
        if (!$sekolah) {
            return [
                'tahunAnggaran' => null,
                'jumlahBarang' => 0,
                'jumlahPegawai' => 0,
                'pegawaiBerTtd' => 0,
                'draftMenunggu' => 0,
                'draftTanpaPeminta' => 0,
                'suratBulanIni' => 0,
                'selesaiTotal' => 0,
                'nomorUrutTerakhir' => 0,
                'langganan' => null,
                'draftVsSelesai' => [0, 0],
                'suratTerakhir' => collect(),
                'checklist' => [],
                'checklistSelesai' => 0,
            ];
        }

        $sekolahId = $sekolah->id;
        $tahunAnggaran = $resolver->aktif($sekolah);

        // Catatan: model Transaksi, Pegawai, MasterBarang, BarangMasuk memakai trait BelongsToTahunAnggaran (Fase 15),
        // jadi semua hitungan di bawah OTOMATIS hanya untuk tahun anggaran yang sedang dipilih.

        // ===== 4 kartu ringkasan (angka + keterangan kecil) =====
        $jumlahBarang = MasterBarang::where('sekolah_id', $sekolahId)->count();
        $jumlahPegawai = Pegawai::where('sekolah_id', $sekolahId)->count();
        $pegawaiBerTtd = Pegawai::where('sekolah_id', $sekolahId)->whereNotNull('ttd_path')->where('ttd_path', '!=', '')->count();

        $draftMenunggu = Transaksi::where('sekolah_id', $sekolahId)->where('status', 'draft')->count();
        // Draft yang belum dipilih pihak pemintanya akan MENGHENTIKAN bulk generate, jadi layak diberi tahu.
        $draftTanpaPeminta = Transaksi::where('sekolah_id', $sekolahId)->where('status', 'draft')->whereNull('pihak_peminta_id')->count();

        $selesaiTotal = Transaksi::where('sekolah_id', $sekolahId)->where('status', 'selesai')->count();
        $suratBulanIni = Transaksi::where('sekolah_id', $sekolahId)->where('status', 'selesai')->whereMonth('updated_at', now()->month)->whereYear('updated_at', now()->year)->count();

        // ===== Kartu Nomor Surat Terakhir =====
        $nomorUrutTerakhir = (int) ($tahunAnggaran?->nomor_urut_terakhir ?? 0);

        // ===== Kartu Langganan =====
        // Hanya ditampilkan kalau pengunci generate aktif (kalau mati, menu Langganan juga disembunyikan).
        $langganan = null;
        if ($akses->pengunciAktif() && $tahunAnggaran) {
            $hakMap = $akses->hakAktifMap($sekolah); // kunci: "{tahun_anggaran_id}-{triwulan}"
            $status = [];
            foreach ([1, 2, 3, 4] as $tw) {
                if ($akses->gratisBerdasarkanAturan((int) $tahunAnggaran->tahun, $tw)) {
                    $status[$tw] = 'gratis';
                } elseif (isset($hakMap[$tahunAnggaran->id . '-' . $tw])) {
                    $status[$tw] = 'aktif';
                } else {
                    $status[$tw] = 'belum';
                }
            }

            $langganan = [
                'status' => $status,
                // triwulan berjalan hanya relevan kalau tahun anggaran yang dipilih = tahun ini
                'triwulanSekarang' => (int) $tahunAnggaran->tahun === now()->year ? now()->quarter : null,
                'sisaKuota' => $akses->kuotaPercobaanSisa($sekolah),
                'menungguVerifikasi' => Invoice::where('sekolah_id', $sekolahId)->where('status', Invoice::MENUNGGU_VERIFIKASI)->count(),
                'menungguPembayaran' => Invoice::where('sekolah_id', $sekolahId)->where('status', Invoice::MENUNGGU_PEMBAYARAN)->count(),
            ];
        }

        // ===== Surat terakhir digenerate =====
        $suratTerakhir = Transaksi::where('sekolah_id', $sekolahId)->where('status', 'selesai')->with('pihakPeminta')->latest('updated_at')->take(5)->get();

        // ===== Checklist langkah awal =====
        $kelengkapan = $sekolah->kelengkapan();
        $jumlahBpu = BarangMasuk::where('sekolah_id', $sekolahId)->count();

        $checklist = [
            [
                'kunci' => 'profil',
                'label' => 'Lengkapi profil sekolah',
                'selesai' => $kelengkapan['lengkap'],
                'petunjuk' => $kelengkapan['lengkap'] ? null : 'Kurang: ' . implode(', ', $kelengkapan['kurang']),
                'url' => route('pengaturan.sekolah'),
            ],
            [
                'kunci' => 'logo',
                'label' => 'Unggah logo kabupaten untuk kop surat (logo sekolah opsional)',
                'selesai' => filled($sekolah->logo_kabupaten),
                'petunjuk' => null,
                'url' => route('pengaturan.sekolah') . '#kop-surat',
            ],
            [
                'kunci' => 'pegawai',
                'label' => 'Tambah pegawai (pihak peminta & penandatangan)',
                'selesai' => $jumlahPegawai > 0,
                'petunjuk' => null,
                'url' => route('pegawai.index'),
            ],
            [
                'kunci' => 'barang',
                'label' => 'Isi master barang',
                'selesai' => $jumlahBarang > 0,
                'petunjuk' => null,
                'url' => route('master-barang.index'),
            ],
            [
                'kunci' => 'bpu',
                'label' => 'Catat penerimaan barang pertama',
                'selesai' => $jumlahBpu > 0,
                'petunjuk' => null,
                'url' => route('barang-masuk.index'),
            ],
            [
                'kunci' => 'pengeluaran',
                'label' => 'Buat pengeluaran barang pertama',
                'selesai' => $draftMenunggu + $selesaiTotal > 0,
                'petunjuk' => null,
                'url' => route('transaksi.index'),
            ],
            [
                'kunci' => 'generate',
                'label' => 'Generate surat pertama',
                'selesai' => $selesaiTotal > 0,
                'petunjuk' => null,
                'url' => route('transaksi.index'),
            ],
        ];

        return [
            'tahunAnggaran' => $tahunAnggaran,
            'jumlahBarang' => $jumlahBarang,
            'jumlahPegawai' => $jumlahPegawai,
            'pegawaiBerTtd' => $pegawaiBerTtd,
            'draftMenunggu' => $draftMenunggu,
            'draftTanpaPeminta' => $draftTanpaPeminta,
            'suratBulanIni' => $suratBulanIni,
            'selesaiTotal' => $selesaiTotal,
            'nomorUrutTerakhir' => $nomorUrutTerakhir,
            'langganan' => $langganan,
            'draftVsSelesai' => [$draftMenunggu, $selesaiTotal],
            'suratTerakhir' => $suratTerakhir,
            'checklist' => $checklist,
            'checklistSelesai' => collect($checklist)->where('selesai', true)->count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-zinc-900">Selamat datang, {{ auth()->user()->name }} 👋</h1>
        <p class="text-zinc-500 text-sm mt-1">
            Ringkasan aktivitas sekolah kamu
            @if ($tahunAnggaran)
                — Tahun Anggaran {{ $tahunAnggaran->tahun }}
            @endif
        </p>
    </div>

    {{-- Banner dari admin (menu Banner). Tidak tampil kalau tidak ada yang sedang tayang. --}}
    <x-banner-slider lokasi="dashboard" />

    {{-- Checklist langkah awal: hilang sendiri kalau semua langkah sudah selesai --}}
    @if ($checklist !== [] && $checklistSelesai < count($checklist))
        <div class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="font-semibold text-zinc-900">Langkah Awal</h2>
                    <p class="text-xs text-zinc-500 mt-0.5">{{ $checklistSelesai }} dari {{ count($checklist) }} langkah
                        selesai</p>
                </div>
                <div class="w-32 sm:w-48 h-2 bg-zinc-100 rounded-full overflow-hidden" aria-hidden="true">
                    <div class="h-full bg-emerald-500 rounded-full"
                        style="width: {{ round(($checklistSelesai / count($checklist)) * 100) }}%"></div>
                </div>
            </div>
            <ul class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-1">
                @foreach ($checklist as $item)
                    <li data-checklist="{{ $item['kunci'] }}" data-selesai="{{ $item['selesai'] ? 'true' : 'false' }}">
                        <a href="{{ $item['url'] }}" wire:navigate
                            class="flex items-start gap-3 rounded-lg px-2 py-2 hover:bg-zinc-50">
                            @if ($item['selesai'])
                                <span
                                    class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white text-xs">✓</span>
                            @else
                                <span class="mt-0.5 h-5 w-5 shrink-0 rounded-full border-2 border-zinc-300"></span>
                            @endif
                            <span class="min-w-0">
                                <span
                                    class="block text-sm {{ $item['selesai'] ? 'text-zinc-400 line-through' : 'text-zinc-800 font-medium' }}">{{ $item['label'] }}</span>
                                @if ($item['petunjuk'])
                                    <span class="block text-xs text-amber-700 mt-0.5">{{ $item['petunjuk'] }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 4 kartu ringkasan (semua bisa diklik) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('master-barang.index') }}" wire:navigate
            class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5 hover:border-emerald-200 hover:shadow-md transition-all">
            <p class="text-sm text-zinc-500">Master Barang</p>
            <p class="text-3xl font-bold text-zinc-900 mt-1">{{ $jumlahBarang }}</p>
            <p class="text-xs text-zinc-400 mt-1">
                @if ($jumlahBarang > 0)
                    Barang terdaftar di tahun anggaran ini
                @else
                    Belum ada barang — mulai dari sini
                @endif
            </p>
        </a>

        <a href="{{ route('pegawai.index') }}" wire:navigate
            class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5 hover:border-emerald-200 hover:shadow-md transition-all">
            <p class="text-sm text-zinc-500">Pegawai Terdaftar</p>
            <p class="text-3xl font-bold text-zinc-900 mt-1">{{ $jumlahPegawai }}</p>
            <p class="text-xs text-zinc-400 mt-1">
                @if ($jumlahPegawai > 0)
                    {{ $pegawaiBerTtd }} sudah punya TTD
                @else
                    Belum ada pegawai
                @endif
            </p>
        </a>

        <a href="{{ route('transaksi.index', ['status' => 'draft']) }}" wire:navigate
            class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5 hover:border-emerald-200 hover:shadow-md transition-all">
            <p class="text-sm text-zinc-500">Draft Menunggu</p>
            <p class="text-3xl font-bold text-zinc-900 mt-1">{{ $draftMenunggu }}</p>
            <p class="text-xs mt-1 {{ $draftTanpaPeminta > 0 ? 'text-amber-700' : 'text-zinc-400' }}">
                @if ($draftMenunggu === 0)
                    Tidak ada antrean generate
                @elseif ($draftTanpaPeminta > 0)
                    {{ $draftTanpaPeminta }} belum ada pihak peminta
                @else
                    Siap di-generate
                @endif
            </p>
        </a>

        <a href="{{ route('transaksi.index', ['status' => 'selesai']) }}" wire:navigate
            class="bg-emerald-600 rounded-xl shadow-sm p-5 hover:bg-emerald-700 transition-all">
            <p class="text-sm text-emerald-100">Surat Selesai Bulan Ini</p>
            <p class="text-3xl font-bold text-white mt-1">{{ $suratBulanIni }}</p>
            <p class="text-xs text-emerald-100 mt-1">Total {{ $selesaiTotal }} surat selesai di tahun anggaran ini</p>
        </a>
    </div>

    {{-- Nomor surat terakhir + status langganan --}}
    <div class="grid grid-cols-1 {{ $langganan ? 'lg:grid-cols-2' : '' }} gap-4">
        <a href="{{ route('pengaturan.sekolah') }}#penomoran" wire:navigate
            class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5 hover:border-emerald-200 hover:shadow-md transition-all">
            <p class="text-sm text-zinc-500">Nomor Surat Terakhir</p>
            <p class="text-3xl font-bold text-zinc-900 mt-1 font-mono">
                {{ str_pad((string) $nomorUrutTerakhir, 4, '0', STR_PAD_LEFT) }}</p>
            <p class="text-xs text-zinc-400 mt-1">
                Surat berikutnya akan memakai nomor urut
                {{ str_pad((string) ($nomorUrutTerakhir + 1), 4, '0', STR_PAD_LEFT) }}.
                <span class="text-emerald-600">Ubah di Pengaturan Sekolah →</span>
            </p>
        </a>

        @if ($langganan)
            <a href="{{ route('langganan.index') }}" wire:navigate
                class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5 hover:border-emerald-200 hover:shadow-md transition-all">
                <p class="text-sm text-zinc-500">Status Langganan</p>
                <div class="mt-2 grid grid-cols-4 gap-2">
                    @foreach ($langganan['status'] as $tw => $st)
                        <div data-tw="{{ $tw }}" data-status="{{ $st }}"
                            class="rounded-lg border px-2 py-2 text-center
                                {{ $st === 'belum' ? 'border-zinc-200 bg-zinc-50 text-zinc-500' : 'border-emerald-200 bg-emerald-50 text-emerald-800' }}
                                {{ $langganan['triwulanSekarang'] === $tw ? 'ring-2 ring-zinc-900/10' : '' }}">
                            <p class="text-xs font-semibold">TW{{ $tw }}</p>
                            <p class="text-[11px] mt-0.5">
                                {{ $st === 'gratis' ? 'Gratis' : ($st === 'aktif' ? 'Aktif' : 'Belum') }}
                            </p>
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-zinc-400 mt-3">
                    @if ($langganan['menungguVerifikasi'] > 0)
                        <span class="text-amber-700">{{ $langganan['menungguVerifikasi'] }} pembayaran sedang
                            diverifikasi admin.</span>
                    @elseif ($langganan['menungguPembayaran'] > 0)
                        <span class="text-amber-700">{{ $langganan['menungguPembayaran'] }} invoice menunggu
                            pembayaran.</span>
                    @elseif (in_array('belum', $langganan['status'], true))
                        Triwulan yang belum aktif perlu dibeli sebelum surat bisa di-generate.
                        @if ($langganan['sisaKuota'] > 0)
                            Percobaan gratis tersisa: {{ $langganan['sisaKuota'] }}.
                        @endif
                    @else
                        Semua triwulan tahun ini sudah aktif.
                    @endif
                    <span class="text-emerald-600">Kelola langganan →</span>
                </p>
            </a>
        @endif
    </div>

    {{-- Aksi cepat --}}
    <div>
        <h2 class="font-semibold text-zinc-900 mb-3">Aksi Cepat</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
        [
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#059669" class="size-5">
  <path d="M9.97.97a.75.75 0 0 1 1.06 0l3 3a.75.75 0 0 1-1.06 1.06l-1.72-1.72v3.44h-1.5V3.31L8.03 5.03a.75.75 0 0 1-1.06-1.06l3-3ZM9.75 6.75v6a.75.75 0 0 0 1.5 0v-6h3a3 3 0 0 1 3 3v7.5a3 3 0 0 1-3 3h-7.5a3 3 0 0 1-3-3v-7.5a3 3 0 0 1 3-3h3Z" />
  <path d="M7.151 21.75a2.999 2.999 0 0 0 2.599 1.5h7.5a3 3 0 0 0 3-3v-7.5c0-1.11-.603-2.08-1.5-2.599v7.099a4.5 4.5 0 0 1-4.5 4.5H7.151Z" />
</svg>


',
            'Upload Pengeluaran Barang',
            route('transaksi.upload'),
        ],
        [
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#059669" class="size-5">
  <path fill-rule="evenodd" d="M12 2.25c-5.385 0-9.75 4.365-9.75 9.75s4.365 9.75 9.75 9.75 9.75-4.365 9.75-9.75S17.385 2.25 12 2.25ZM12.75 9a.75.75 0 0 0-1.5 0v2.25H9a.75.75 0 0 0 0 1.5h2.25V15a.75.75 0 0 0 1.5 0v-2.25H15a.75.75 0 0 0 0-1.5h-2.25V9Z" clip-rule="evenodd" />
</svg>
',
            'Tambah Penerimaan Barang',
            route('barang-masuk.create'),
        ],
        [
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#059669" class="size-5">
  <path d="M9.97.97a.75.75 0 0 1 1.06 0l3 3a.75.75 0 0 1-1.06 1.06l-1.72-1.72v3.44h-1.5V3.31L8.03 5.03a.75.75 0 0 1-1.06-1.06l3-3ZM9.75 6.75v6a.75.75 0 0 0 1.5 0v-6h3a3 3 0 0 1 3 3v7.5a3 3 0 0 1-3 3h-7.5a3 3 0 0 1-3-3v-7.5a3 3 0 0 1 3-3h3Z" />
  <path d="M7.151 21.75a2.999 2.999 0 0 0 2.599 1.5h7.5a3 3 0 0 0 3-3v-7.5c0-1.11-.603-2.08-1.5-2.599v7.099a4.5 4.5 0 0 1-4.5 4.5H7.151Z" />
</svg>',
            'Upload Penerimaan Barang',
            route('barang-masuk.upload'),
        ],
        [
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#059669" class="size-5">
  <path d="M11.644 1.59a.75.75 0 0 1 .712 0l9.75 5.25a.75.75 0 0 1 0 1.32l-9.75 5.25a.75.75 0 0 1-.712 0l-9.75-5.25a.75.75 0 0 1 0-1.32l9.75-5.25Z" />
  <path d="m3.265 10.602 7.668 4.129a2.25 2.25 0 0 0 2.134 0l7.668-4.13 1.37.739a.75.75 0 0 1 0 1.32l-9.75 5.25a.75.75 0 0 1-.71 0l-9.75-5.25a.75.75 0 0 1 0-1.32l1.37-.738Z" />
  <path d="m10.933 19.231-7.668-4.13-1.37.739a.75.75 0 0 0 0 1.32l9.75 5.25c.221.12.489.12.71 0l9.75-5.25a.75.75 0 0 0 0-1.32l-1.37-.738-7.668 4.13a2.25 2.25 0 0 1-2.134-.001Z" />
</svg>
',
            'Lihat Persediaan',
            route('persediaan.index'),
        ],
    ] as [$ikon, $teks, $url])
                <a href="{{ $url }}" wire:navigate
                    class="flex items-center gap-3 bg-white rounded-xl border border-zinc-100 shadow-sm px-4 py-5 text-sm font-medium text-zinc-700 hover:border-emerald-200 hover:shadow-md transition-all">
                    <span aria-hidden="true">{!! $ikon !!}</span>
                    <span>{{ $teks }}</span>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Donat Draft vs Selesai + surat terakhir --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-zinc-100 shadow-sm p-5">
            <h2 class="font-semibold text-zinc-900 mb-4">Draft vs Selesai</h2>
            @if (array_sum($draftVsSelesai) === 0)
                <p class="text-sm text-zinc-400 text-center py-16">Belum ada transaksi.</p>
            @else
                <x-chart type="doughnut" height="200px" :labels="['Draft', 'Selesai']" :datasets="[
                    ['data' => $draftVsSelesai, 'backgroundColor' => ['#fbbf24', '#059669'], 'borderWidth' => 0],
                ]" :options="['cutout' => '68%']" />
                <div class="mt-4 flex items-center justify-center gap-6 text-sm">
                    <span class="flex items-center gap-2 text-zinc-600">
                        <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                        Draft <strong class="text-zinc-900">{{ $draftVsSelesai[0] }}</strong>
                    </span>
                    <span class="flex items-center gap-2 text-zinc-600">
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-600"></span>
                        Selesai <strong class="text-zinc-900">{{ $draftVsSelesai[1] }}</strong>
                    </span>
                </div>
            @endif
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-zinc-100 shadow-sm">
            <div class="px-5 py-4 border-b border-zinc-100 flex items-center justify-between">
                <h2 class="font-semibold text-zinc-900">Surat Terakhir Digenerate</h2>
                @if ($suratTerakhir->isNotEmpty())
                    <a href="{{ route('transaksi.index', ['status' => 'selesai']) }}" wire:navigate
                        class="text-xs text-emerald-600 hover:underline">Lihat semua →</a>
                @endif
            </div>
            <div class="divide-y divide-zinc-100">
                @forelse ($suratTerakhir as $t)
                    <div class="px-5 py-3 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-zinc-900 truncate">{{ $t->nomor_npb }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ $t->tanggal_npb->format('d-m-Y') }}
                                @if ($t->pihakPeminta)
                                    · {{ $t->pihakPeminta->nama }}
                                @endif
                            </p>
                        </div>
                        <span
                            class="shrink-0 text-xs bg-emerald-50 text-emerald-700 px-2 py-1 rounded-full font-medium">Selesai</span>
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-zinc-400">Belum ada surat yang digenerate.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
