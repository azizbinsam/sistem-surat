<?php

use App\Models\Sekolah;
use App\Support\NomorTelepon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Registrasi sekolah: wizard 3 langkah.
 *  1. Data sekolah   2. Kontak   3. Pengaturan surat (+ nomor urut terakhir)
 * Tombol "Lanjut" memvalidasi langkah yang sedang tampil; "Simpan" memvalidasi ketiganya berurutan
 * dan melompat ke langkah pertama yang bermasalah.
 */
new #[Layout('layouts.app')] class extends Component {
    public int $langkah = 1;

    // Langkah 1 — data sekolah
    public string $nama_sekolah = '';
    public string $npsn = '';
    public string $kode_sekolah = '';
    public string $alamat = '';
    public string $tempat = '';

    // Langkah 2 — kontak
    public string $kontak_wa = '';
    public string $email = '';

    // Langkah 3 — pengaturan surat
    public string $nama_pemerintah = '';
    public string $nama_dinas = '';
    public string $nama_korwil = '';
    public string $nomor_urut_terakhir = '0';

    protected function aturanLangkah(int $langkah): array
    {
        return match ($langkah) {
            1 => [
                'nama_sekolah' => ['required', 'string', 'max:255'],
                'npsn' => ['required', 'regex:/^\d{8}$/', 'unique:sekolah,npsn'],
                'kode_sekolah' => ['required', 'string', 'max:50'],
                'alamat' => ['required', 'string'],
                'tempat' => ['required', 'string', 'max:100'],
            ],
            2 => [
                'kontak_wa' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                    if (NomorTelepon::normalisasi($value) === null) {
                        $fail('Nomor WhatsApp tidak valid. Contoh: 081234567890.');
                    }
                }],
                'email' => ['required', 'email', 'max:255'],
            ],
            default => [
                'nama_pemerintah' => ['required', 'string', 'max:255'],
                'nama_dinas' => ['required', 'string', 'max:255'],
                'nama_korwil' => ['nullable', 'string', 'max:255'],
                'nomor_urut_terakhir' => ['required', 'integer', 'min:0'],
            ],
        };
    }

    protected function pesan(): array
    {
        return [
            'npsn.unique' => 'NPSN ini sudah terdaftar dengan akun lain. Satu sekolah cuma boleh punya satu akun — kalau ini sekolahmu, hubungi admin buat bantuan akses.',
            'npsn.regex' => 'NPSN harus 8 digit angka.',
        ];
    }

    protected function atribut(): array
    {
        return [
            'kontak_wa' => 'Nomor WhatsApp',
            'email' => 'Email sekolah',
            'nomor_urut_terakhir' => 'Nomor urut terakhir',
        ];
    }

    public function lanjut(): void
    {
        $this->validate($this->aturanLangkah($this->langkah), $this->pesan(), $this->atribut());

        $this->langkah = min(3, $this->langkah + 1);
    }

    public function kembali(): void
    {
        $this->resetErrorBag();
        $this->langkah = max(1, $this->langkah - 1);
    }

    public function simpan(): void
    {
        // semua langkah divalidasi berurutan; kalau ada yang gagal, tampilkan langkah itu
        foreach ([1, 2, 3] as $n) {
            try {
                $this->validate($this->aturanLangkah($n), $this->pesan(), $this->atribut());
            } catch (ValidationException $e) {
                $this->langkah = $n;
                throw $e;
            }
        }

        $sekolah = Sekolah::create([
            'nama_sekolah' => $this->nama_sekolah,
            'npsn' => $this->npsn,
            'kode_sekolah' => strtoupper($this->kode_sekolah),
            'alamat' => $this->alamat,
            'tempat' => $this->tempat,
            'kontak_wa' => NomorTelepon::normalisasi($this->kontak_wa),
            'email' => $this->email,
            'nama_pemerintah' => $this->nama_pemerintah,
            'nama_dinas' => $this->nama_dinas,
            'nama_korwil' => $this->nama_korwil !== '' ? $this->nama_korwil : null,
        ]);

        // Tahun Anggaran awal dibuat otomatis oleh model Sekolah; isi nomor urut terakhir sesuai kebutuhan sekolah
        $sekolah->tahunAnggaran()->first()?->update(['nomor_urut_terakhir' => (int) $this->nomor_urut_terakhir]);

        $user = Auth::user();
        $user->sekolah_id = $sekolah->id;
        $user->save();

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
};
?>

<div class="mx-auto w-full max-w-3xl">
    {{-- Intro --}}
    <div class="mb-6">
        <h1 class="text-xl font-bold text-zinc-900 sm:text-2xl">Registrasi Sekolah</h1>
        <p class="mt-1 max-w-2xl text-sm leading-6 text-zinc-500">
            Tiga langkah singkat supaya aplikasi siap dipakai. Data bisa diubah lagi nanti di menu Pengaturan Sekolah.
        </p>
    </div>

    {{-- Indikator langkah --}}
    <ol class="mb-6 grid grid-cols-3 gap-2 text-xs sm:text-sm">
        @foreach ([1 => 'Data Sekolah', 2 => 'Kontak', 3 => 'Pengaturan Surat'] as $no => $nama)
            <li class="rounded-lg border px-3 py-2 text-center font-medium
                {{ $langkah === $no ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : ($langkah > $no ? 'border-emerald-200 bg-white text-emerald-700' : 'border-zinc-200 bg-white text-zinc-400') }}">
                <span class="mr-1">{{ $langkah > $no ? '✓' : $no }}</span> {{ $nama }}
            </li>
        @endforeach
    </ol>

    <div class="overflow-hidden rounded-xl border border-zinc-100 bg-white shadow-sm">
        <form wire:submit="{{ $langkah < 3 ? 'lanjut' : 'simpan' }}">
            <div class="p-5 sm:p-6 space-y-5">

                {{-- ===== LANGKAH 1: Data sekolah ===== --}}
                @if ($langkah === 1)
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Data Sekolah</h2>
                        <p class="mt-1 text-xs text-zinc-500">Identitas dasar sekolah yang akan tercetak di surat.</p>
                    </div>

                    <div>
                        <x-input-label for="nama_sekolah" value="Nama Sekolah" />
                        <x-text-input wire:model="nama_sekolah" id="nama_sekolah" type="text" class="mt-1.5 block w-full"
                            placeholder="Contoh: SEKOLAH DASAR NEGERI 3 RANGKASBITUNG TIMUR" autocomplete="organization" />
                        <x-input-error :messages="$errors->get('nama_sekolah')" class="mt-1.5" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="npsn" value="NPSN" />
                            <x-text-input wire:model="npsn" id="npsn" type="text" class="mt-1.5 block w-full"
                                placeholder="8 digit, contoh: 20601936" autocomplete="off" inputmode="numeric" maxlength="8" />
                            <x-input-error :messages="$errors->get('npsn')" class="mt-1.5" />
                        </div>
                        <div>
                            <x-input-label for="kode_sekolah" value="Kode Sekolah" />
                            <x-text-input wire:model="kode_sekolah" id="kode_sekolah" type="text"
                                class="mt-1.5 block w-full uppercase" placeholder="Contoh: SDN3RKST" autocomplete="off" />
                            <p class="mt-1.5 text-xs text-zinc-500">Singkatan yang dipakai di nomor surat.</p>
                            <x-input-error :messages="$errors->get('kode_sekolah')" class="mt-1.5" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="alamat" value="Alamat Sekolah" />
                        <textarea wire:model="alamat" id="alamat" rows="3"
                            class="mt-1.5 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-zinc-500 focus:ring-zinc-500"
                            placeholder="Masukkan alamat lengkap sekolah..." autocomplete="street-address"></textarea>
                        <x-input-error :messages="$errors->get('alamat')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="tempat" value="Kota / Kabupaten" />
                        <x-text-input wire:model="tempat" id="tempat" type="text" class="mt-1.5 block w-full"
                            placeholder="Contoh: Rangkasbitung" autocomplete="address-level2" />
                        <p class="mt-1.5 text-xs text-zinc-500">Dipakai sebagai tempat pada bagian tanda tangan surat.</p>
                        <x-input-error :messages="$errors->get('tempat')" class="mt-1.5" />
                    </div>
                @endif

                {{-- ===== LANGKAH 2: Kontak ===== --}}
                @if ($langkah === 2)
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Kontak</h2>
                        <p class="mt-1 text-xs text-zinc-500">Dipakai admin untuk membantu bila ada kendala, dan untuk mengirim
                            notifikasi serta kwitansi pembayaran.</p>
                    </div>

                    <div>
                        <x-input-label for="kontak_wa" value="Nomor WhatsApp" />
                        <x-text-input wire:model="kontak_wa" id="kontak_wa" type="tel" class="mt-1.5 block w-full"
                            placeholder="Contoh: 081234567890" autocomplete="tel" inputmode="tel" />
                        <p class="mt-1.5 text-xs text-zinc-500">Nomor operator/bendahara yang aktif di WhatsApp.</p>
                        <x-input-error :messages="$errors->get('kontak_wa')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="email" value="Email Sekolah" />
                        <x-text-input wire:model="email" id="email" type="email" class="mt-1.5 block w-full"
                            placeholder="Contoh: sdn3rangkasbitung@gmail.com" autocomplete="email" />
                        <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
                    </div>
                @endif

                {{-- ===== LANGKAH 3: Pengaturan surat ===== --}}
                @if ($langkah === 3)
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Pengaturan Surat</h2>
                        <p class="mt-1 text-xs text-zinc-500">Kop dan penomoran surat NPB, SPB, dan SPPB.</p>
                    </div>

                    <div>
                        <x-input-label for="nama_pemerintah" value="Nama Pemerintah Daerah" />
                        <x-text-input wire:model="nama_pemerintah" id="nama_pemerintah" type="text"
                            class="mt-1.5 block w-full" placeholder="Contoh: PEMERINTAH KABUPATEN LEBAK" autocomplete="off" />
                        <x-input-error :messages="$errors->get('nama_pemerintah')" class="mt-1.5" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="nama_dinas" value="Nama Dinas" />
                            <x-text-input wire:model="nama_dinas" id="nama_dinas" type="text" class="mt-1.5 block w-full"
                                placeholder="Contoh: DINAS PENDIDIKAN" autocomplete="organization" />
                            <x-input-error :messages="$errors->get('nama_dinas')" class="mt-1.5" />
                        </div>
                        <div>
                            <x-input-label for="nama_korwil" value="Nama Korwil / UPTD (opsional)" />
                            <x-text-input wire:model="nama_korwil" id="nama_korwil" type="text" class="mt-1.5 block w-full"
                                placeholder="Contoh: KORWIL SATUAN PENDIDIKAN" autocomplete="off" />
                            <x-input-error :messages="$errors->get('nama_korwil')" class="mt-1.5" />
                        </div>
                    </div>

                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <x-input-label for="nomor_urut_terakhir" value="Nomor Urut Surat Terakhir" />
                        <x-text-input wire:model="nomor_urut_terakhir" id="nomor_urut_terakhir" type="number" min="0"
                            class="mt-1.5 block w-full sm:w-40" inputmode="numeric" />
                        <p class="mt-2 text-xs leading-5 text-emerald-900">
                            Isi nomor urut surat <strong>terakhir yang sudah terbit</strong>, supaya nomor di aplikasi
                            melanjutkannya. Contoh: surat terakhir sekolahmu bernomor 40, isi <strong>40</strong> — surat
                            pertama dari aplikasi akan bernomor 41. Baru mulai tahun ini? Biarkan <strong>0</strong>.
                            Bisa diubah lagi di Pengaturan Sekolah.
                        </p>
                        <x-input-error :messages="$errors->get('nomor_urut_terakhir')" class="mt-1.5" />
                    </div>
                @endif
            </div>

            {{-- Tombol --}}
            <div class="flex items-center justify-between gap-3 border-t border-zinc-100 bg-zinc-50/70 px-5 py-4 sm:px-6">
                @if ($langkah > 1)
                    <button type="button" wire:click="kembali"
                        class="rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50">
                        ← Kembali
                    </button>
                @else
                    <span class="text-xs text-zinc-500">Langkah 1 dari 3</span>
                @endif

                <x-primary-button type="submit" wire:loading.attr="disabled" wire:target="lanjut,simpan" class="justify-center">
                    <span wire:loading.remove wire:target="lanjut,simpan">
                        {{ $langkah < 3 ? 'Lanjut →' : 'Simpan & Mulai' }}
                    </span>
                    <span wire:loading wire:target="lanjut,simpan">Memproses...</span>
                </x-primary-button>
            </div>
        </form>
    </div>
</div>
