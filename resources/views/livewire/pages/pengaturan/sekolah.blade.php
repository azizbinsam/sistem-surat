<?php

use App\Models\Sekolah;
use App\Models\TahunAnggaran;
use App\Services\TahunAnggaranResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component {
    use WithFileUploads;

    public Sekolah $sekolah;
    public TahunAnggaran $tahunAnggaranAktif;

    public string $nama_sekolah = '';
    public string $kode_sekolah = '';
    public string $npsn = '';
    public string $nama_pemerintah = '';
    public string $nama_dinas = '';
    public string $nama_korwil = '';
    public string $alamat = '';
    public string $tempat = '';
    public string $kontak_wa = '';
    public string $email = '';
    public string $jabatan_resmi_sppb = '';
    public string $kode_klasifikasi_surat = '';
    public int $nomor_urut_terakhir = 0;

    public $logo_sekolah_baru;
    public $logo_kabupaten_baru;

    /** Logo yang sedang menunggu konfirmasi hapus: null | 'sekolah' | 'kabupaten' (dipakai x-modal-konfirmasi-hapus). */
    public ?string $hapusLogoJenis = null;

    public string $password_baru = '';
    public string $password_baru_confirmation = '';

    // Akun login pengguna (User) — beda dengan $email di atas yang merupakan
    // email kontak Sekolah. Dipisah nama variabelnya biar nggak ketuker.
    public string $nama_pengguna = '';
    public string $email_pengguna = '';

    public function mount(TahunAnggaranResolver $resolver): void
    {
        $this->sekolah = auth()->user()->sekolah;
        $this->tahunAnggaranAktif = $resolver->aktif($this->sekolah);

        $this->nama_sekolah = $this->sekolah->nama_sekolah;
        $this->kode_sekolah = $this->sekolah->kode_sekolah;
        $this->npsn = $this->sekolah->npsn ?? '';
        $this->nama_pemerintah = $this->sekolah->nama_pemerintah;
        $this->nama_dinas = $this->sekolah->nama_dinas;
        $this->nama_korwil = $this->sekolah->nama_korwil ?? '';
        $this->alamat = $this->sekolah->alamat;
        $this->tempat = $this->sekolah->tempat;
        $this->kontak_wa = $this->sekolah->kontak_wa ?? '';
        $this->email = $this->sekolah->email ?? '';
        $this->jabatan_resmi_sppb = $this->sekolah->jabatan_resmi_sppb;
        $this->kode_klasifikasi_surat = $this->sekolah->kode_klasifikasi_surat;
        $this->nomor_urut_terakhir = $this->tahunAnggaranAktif->nomor_urut_terakhir;

        $this->nama_pengguna = auth()->user()->name;
        $this->email_pengguna = auth()->user()->email;
    }

    public function simpanAkun(): void
    {
        $user = auth()->user();

        $validated = $this->validate(
            [
                'nama_pengguna' => ['required', 'string', 'max:255'],
                'email_pengguna' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            ],
            [],
            ['nama_pengguna' => 'nama', 'email_pengguna' => 'email'],
        );

        $user->name = $validated['nama_pengguna'];

        // Kalau email login berubah, tandai belum terverifikasi lagi — konsisten
        // dengan behavior form profil bawaan Breeze sebelumnya, meski verifikasi
        // email sendiri belum di-enforce di app ini (User belum implements
        // MustVerifyEmail).
        if ($user->email !== $validated['email_pengguna']) {
            $user->email_verified_at = null;
        }
        $user->email = $validated['email_pengguna'];
        $user->save();

        session()->flash('success_akun', 'Profil akun berhasil diperbarui.');
    }

    public function simpanProfil(): void
    {
        $validated = $this->validate(
            [
                'nama_sekolah' => ['required', 'string', 'max:255'],
                'kode_sekolah' => ['required', 'string', 'max:50'],
                'npsn' => ['required', 'string', 'max:20', Rule::unique('sekolah', 'npsn')->ignore($this->sekolah->id)],
                'nama_pemerintah' => ['required', 'string', 'max:255'],
                'nama_dinas' => ['required', 'string', 'max:255'],
                'nama_korwil' => ['nullable', 'string', 'max:255'],
                'alamat' => ['required', 'string'],
                'tempat' => ['required', 'string', 'max:100'],
                'kontak_wa' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                    if (\App\Support\NomorTelepon::normalisasi($value) === null) {
                        $fail('Nomor WhatsApp tidak valid. Contoh: 081234567890.');
                    }
                }],
                'email' => ['nullable', 'email', 'max:255'],
                'jabatan_resmi_sppb' => ['required', 'string', 'max:255'],
                'kode_klasifikasi_surat' => ['required', 'string', 'max:50'],
                'nomor_urut_terakhir' => ['required', 'integer', 'min:0'],
                'logo_sekolah_baru' => ['nullable', 'mimes:jpg,jpeg,png', 'max:2048'],
                'logo_kabupaten_baru' => ['nullable', 'mimes:jpg,jpeg,png', 'max:2048'],
            ],
            [
                'npsn.unique' => 'NPSN ini sudah dipakai akun lain. Satu sekolah cuma boleh punya satu akun.',
                'logo_sekolah_baru.mimes' => 'Logo sekolah harus berformat JPG atau PNG.',
                'logo_kabupaten_baru.mimes' => 'Logo kabupaten harus berformat JPG atau PNG.',
            ],
        );

        // Paksa uppercase di server — jangan andalkan transformasi client-side
        // (pernah ada bug: kombinasi wire:model + wire:input yang saling rebutan
        // nentuin nilai final, kadang hasil akhirnya nggak ke-uppercase).
        $validated['kode_sekolah'] = strtoupper($validated['kode_sekolah']);
        $this->kode_sekolah = $validated['kode_sekolah'];

        // nomor WhatsApp disimpan dalam format internasional (62…) supaya tautan wa.me selalu benar
        if (filled($validated['kontak_wa'] ?? null)) {
            $validated['kontak_wa'] = \App\Support\NomorTelepon::normalisasi($validated['kontak_wa']);
            $this->kontak_wa = $validated['kontak_wa'];
        }

        if ($this->logo_sekolah_baru) {
            if ($this->sekolah->logo_sekolah) {
                Storage::disk('public')->delete($this->sekolah->logo_sekolah);
            }
            $validated['logo_sekolah'] = $this->logo_sekolah_baru->store('logo', 'public');
        }

        if ($this->logo_kabupaten_baru) {
            if ($this->sekolah->logo_kabupaten) {
                Storage::disk('public')->delete($this->sekolah->logo_kabupaten);
            }
            $validated['logo_kabupaten'] = $this->logo_kabupaten_baru->store('logo', 'public');
        }

        unset($validated['logo_sekolah_baru'], $validated['logo_kabupaten_baru']);

        // nomor_urut_terakhir sekarang milik Tahun Anggaran aktif (PRD §12.3), bukan Sekolah
        $nomorUrutBaru = $validated['nomor_urut_terakhir'];
        unset($validated['nomor_urut_terakhir']);

        $this->sekolah->update($validated);
        $this->tahunAnggaranAktif->update(['nomor_urut_terakhir' => $nomorUrutBaru]);

        session()->flash('success_profil', 'Profil sekolah berhasil diperbarui.');
        $this->logo_sekolah_baru = null;
        $this->logo_kabupaten_baru = null;
    }

    protected const JENIS_LOGO = ['sekolah', 'kabupaten'];

    /** Buka modal konfirmasi hapus untuk logo 'sekolah' atau 'kabupaten'. */
    public function mintaHapusLogo(string $jenis): void
    {
        if (in_array($jenis, self::JENIS_LOGO, true)) {
            $this->hapusLogoJenis = $jenis;
        }
    }

    public function batalHapusLogo(): void
    {
        $this->hapusLogoJenis = null;
    }

    /**
     * Hapus logo yang sudah tersimpan (file di storage + kolomnya), sekaligus membatalkan file baru yang dipilih
     * tapi belum disimpan. Surat berikutnya dibuat tanpa logo itu (SuratWordGenerator mengosongkan penanda
     * logo di template kalau logonya tidak ada). Nilai $hapusLogoJenis datang dari klien, jadi divalidasi ulang.
     */
    public function eksekusiHapusLogo(): void
    {
        $jenis = $this->hapusLogoJenis;
        $this->hapusLogoJenis = null;

        if (!in_array($jenis, self::JENIS_LOGO, true)) {
            return;
        }

        $kolom = 'logo_' . $jenis;
        $kolomBaru = $kolom . '_baru';

        if ($this->sekolah->{$kolom}) {
            Storage::disk('public')->delete($this->sekolah->{$kolom});
            $this->sekolah->update([$kolom => null]);
        }

        $this->{$kolomBaru} = null;
        $this->resetErrorBag($kolomBaru);

        session()->flash('success_profil', 'Logo ' . $jenis . ' dihapus. Surat berikutnya dibuat tanpa logo ini.');
    }

    /** Batalkan file logo yang baru dipilih tapi belum disimpan. Tidak menyentuh logo yang sudah tersimpan. */
    public function batalPilihLogo(string $jenis): void
    {
        if (!in_array($jenis, self::JENIS_LOGO, true)) {
            return;
        }

        $this->{'logo_' . $jenis . '_baru'} = null;
        $this->resetErrorBag('logo_' . $jenis . '_baru');
    }

    public function gantiPassword(): void
    {
        // Akun yang login via Google nggak punya "password" yang pernah
        // dipakai buat login — nggak masuk akal (dan nggak aman) buat
        // ngasih mereka jalan ubah password di sini.
        abort_if(auth()->user()->google_id, 403, 'Akun Google nggak bisa ubah password lewat sini.');

        $this->validate([
            'password_baru' => ['required', 'confirmed', 'min:8'],
        ]);

        Auth::user()->update([
            'password' => Hash::make($this->password_baru),
        ]);

        $this->reset(['password_baru', 'password_baru_confirmation']);
        session()->flash('success_password', 'Password berhasil diubah.');
    }
}; ?>

<div x-data="{ activeSection: 'identitas' }" class="max-w-7xl">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-zinc-900">Pengaturan Sekolah</h1>
        <p class="text-zinc-500 text-sm mt-1">Kelola identitas, kop surat, dan penomoran dokumen sekolah kamu.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        {{-- Sidebar navigasi section (desktop) --}}
        <aside class="hidden lg:block lg:col-span-1">
            <nav class="sticky top-20 space-y-1 bg-white rounded-xl border border-zinc-100 shadow-sm p-2">
                <a href="#identitas" @click="activeSection = 'identitas'"
                    class="block px-3 py-2 rounded-lg text-sm font-medium transition-colors"
                    :class="activeSection === 'identitas' ? 'bg-emerald-50 text-emerald-700' : 'text-zinc-600 hover:bg-zinc-50'">
                    Identitas Sekolah
                </a>
                <a href="#kop-surat" @click="activeSection = 'kop-surat'"
                    class="block px-3 py-2 rounded-lg text-sm font-medium transition-colors"
                    :class="activeSection === 'kop-surat' ? 'bg-emerald-50 text-emerald-700' : 'text-zinc-600 hover:bg-zinc-50'">
                    Logo & Kop Surat
                </a>
                <a href="#penomoran" @click="activeSection = 'penomoran'"
                    class="block px-3 py-2 rounded-lg text-sm font-medium transition-colors"
                    :class="activeSection === 'penomoran' ? 'bg-emerald-50 text-emerald-700' : 'text-zinc-600 hover:bg-zinc-50'">
                    Penomoran Surat
                </a>
                <a href="#akun" @click="activeSection = 'akun'"
                    class="block px-3 py-2 rounded-lg text-sm font-medium transition-colors"
                    :class="activeSection === 'akun' ? 'bg-emerald-50 text-emerald-700' : 'text-zinc-600 hover:bg-zinc-50'">
                    Akun Saya
                </a>
                <a href="#keamanan" @click="activeSection = 'keamanan'"
                    class="block px-3 py-2 rounded-lg text-sm font-medium transition-colors"
                    :class="activeSection === 'keamanan' ? 'bg-emerald-50 text-emerald-700' : 'text-zinc-600 hover:bg-zinc-50'">
                    Keamanan
                </a>
            </nav>
        </aside>

        {{-- Konten utama --}}
        <div class="lg:col-span-3 space-y-6">
            @if (session('success_profil'))
                <div x-data="{ show: true }" x-show="show" x-transition
                    class="flex items-center justify-between gap-3 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-sm">
                    <span class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round" class="shrink-0">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        {{ session('success_profil') }}
                    </span>
                    <button @click="show = false" type="button"
                        class="text-emerald-600 hover:text-emerald-800">✕</button>
                </div>
            @endif

            <form wire:submit="simpanProfil" class="space-y-6">
                {{-- Identitas Sekolah --}}
                <section id="identitas" class="bg-white rounded-xl border border-zinc-100 shadow-sm p-6 scroll-mt-6">
                    <h2 class="text-base font-semibold text-zinc-900">Identitas Sekolah</h2>
                    <p class="text-xs text-zinc-500 mt-0.5 mb-5">Data ini dipakai di kop surat dan dokumen resmi yang
                        digenerate.</p>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="nama_sekolah" value="Nama Sekolah" />
                                <x-text-input wire:model="nama_sekolah" id="nama_sekolah" class="block mt-1 w-full"
                                    type="text" />
                                <x-input-error :messages="$errors->get('nama_sekolah')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="npsn" value="NPSN" />
                                <x-text-input wire:model="npsn" id="npsn" class="block mt-1 w-full" type="text"
                                    inputmode="numeric" />
                                <p class="mt-1 text-xs text-zinc-500">Nomor Pokok Sekolah Nasional — identitas resmi,
                                    unik per sekolah.</p>
                                <x-input-error :messages="$errors->get('npsn')" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <x-input-label for="kode_sekolah" value="Kode Sekolah" />
                            <x-text-input wire:model="kode_sekolah" id="kode_sekolah" class="block mt-1 w-full sm:w-1/2"
                                type="text" />
                            <p class="mt-1 text-xs text-zinc-500">Singkatan yang dipakai di format nomor surat. Boleh
                                sama dengan sekolah lain.</p>
                            <x-input-error :messages="$errors->get('kode_sekolah')" class="mt-2" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="nama_pemerintah" value="Nama Pemerintah Daerah" />
                                <x-text-input wire:model="nama_pemerintah" id="nama_pemerintah"
                                    class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('nama_pemerintah')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="nama_dinas" value="Nama Dinas" />
                                <x-text-input wire:model="nama_dinas" id="nama_dinas" class="block mt-1 w-full"
                                    type="text" />
                                <x-input-error :messages="$errors->get('nama_dinas')" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <x-input-label for="nama_korwil" value="Nama Korwil/UPTD (opsional)" />
                            <x-text-input wire:model="nama_korwil" id="nama_korwil" class="block mt-1 w-full"
                                type="text" />
                            <x-input-error :messages="$errors->get('nama_korwil')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="alamat" value="Alamat Sekolah" />
                            <textarea wire:model="alamat" id="alamat" rows="3"
                                class="block mt-1 w-full border-zinc-300 rounded-md text-sm"></textarea>
                            <x-input-error :messages="$errors->get('alamat')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="tempat" value="Tempat (dipakai di tanda tangan surat)" />
                            <x-text-input wire:model="tempat" id="tempat" class="block mt-1 w-full"
                                type="text" />
                            <x-input-error :messages="$errors->get('tempat')" class="mt-2" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="kontak_wa" value="Kontak WA" />
                                <x-text-input wire:model="kontak_wa" id="kontak_wa" class="block mt-1 w-full"
                                    type="text" />
                                <x-input-error :messages="$errors->get('kontak_wa')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="email" value="Email" />
                                <x-text-input wire:model="email" id="email" class="block mt-1 w-full"
                                    type="email" />
                                <x-input-error :messages="$errors->get('email')" class="mt-2" />
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Logo & Kop Surat --}}
                <section id="kop-surat" class="bg-white rounded-xl border border-zinc-100 shadow-sm p-6 scroll-mt-6">
                    <h2 class="text-base font-semibold text-zinc-900">Logo & Kop Surat</h2>
                    <p class="text-xs text-zinc-500 mt-0.5 mb-5">Format gambar (JPG/PNG), maksimal 2MB per file. Logo kabupaten wajib ada di kop surat. Logo sekolah opsional — kalau sekolah tidak punya logo, biarkan kosong.</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        {{-- Logo Sekolah --}}
                        <div>
                            <x-input-label value="Logo Sekolah (opsional)" />
                            <label for="logo_sekolah_baru"
                                class="mt-1 flex flex-col items-center justify-center gap-2 border-2 border-dashed border-zinc-200 rounded-lg p-4 cursor-pointer hover:border-emerald-300 hover:bg-emerald-50/30 transition-colors">
                                @if ($logo_sekolah_baru)
                                    <img src="{{ $logo_sekolah_baru->temporaryUrl() }}" class="h-20 object-contain">
                                    <span class="text-xs text-emerald-700 font-medium">Logo baru — klik untuk
                                        ganti</span>
                                @elseif ($sekolah->logo_sekolah)
                                    <img src="{{ Storage::url($sekolah->logo_sekolah) }}" class="h-20 object-contain">
                                    <span class="text-xs text-zinc-500">Klik untuk ganti logo</span>
                                @else
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                                        stroke-linecap="round" stroke-linejoin="round" class="text-zinc-400">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                        <polyline points="17 8 12 3 7 8"></polyline>
                                        <line x1="12" y1="3" x2="12" y2="15"></line>
                                    </svg>
                                    <span class="text-xs text-zinc-500">Klik untuk upload logo sekolah</span>
                                @endif
                                <input id="logo_sekolah_baru" type="file" wire:model="logo_sekolah_baru"
                                    accept="image/png,image/jpeg" class="hidden">
                            </label>
                            @if ($sekolah->logo_sekolah)
                                <button type="button" wire:click="mintaHapusLogo('sekolah')"
                                    class="mt-2 text-xs text-red-600 hover:text-red-700 hover:underline">
                                    Hapus logo sekolah
                                </button>
                            @elseif ($logo_sekolah_baru)
                                <button type="button" wire:click="batalPilihLogo('sekolah')"
                                    class="mt-2 text-xs text-zinc-500 hover:text-zinc-700 hover:underline">
                                    Batalkan pilihan logo
                                </button>
                            @endif
                            <div wire:loading wire:target="logo_sekolah_baru" class="text-xs text-zinc-400 mt-1">
                                Mengunggah...</div>
                            <x-input-error :messages="$errors->get('logo_sekolah_baru')" class="mt-1" />
                        </div>

                        {{-- Logo Kabupaten --}}
                        <div>
                            <x-input-label value="Logo Kabupaten (wajib)" />
                            <label for="logo_kabupaten_baru"
                                class="mt-1 flex flex-col items-center justify-center gap-2 border-2 border-dashed border-zinc-200 rounded-lg p-4 cursor-pointer hover:border-emerald-300 hover:bg-emerald-50/30 transition-colors">
                                @if ($logo_kabupaten_baru)
                                    <img src="{{ $logo_kabupaten_baru->temporaryUrl() }}" class="h-20 object-contain">
                                    <span class="text-xs text-emerald-700 font-medium">Logo baru — klik untuk
                                        ganti</span>
                                @elseif ($sekolah->logo_kabupaten)
                                    <img src="{{ Storage::url($sekolah->logo_kabupaten) }}"
                                        class="h-20 object-contain">
                                    <span class="text-xs text-zinc-500">Klik untuk ganti logo</span>
                                @else
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                                        stroke-linecap="round" stroke-linejoin="round" class="text-zinc-400">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                        <polyline points="17 8 12 3 7 8"></polyline>
                                        <line x1="12" y1="3" x2="12" y2="15"></line>
                                    </svg>
                                    <span class="text-xs text-zinc-500">Klik untuk upload logo kabupaten</span>
                                @endif
                                <input id="logo_kabupaten_baru" type="file" wire:model="logo_kabupaten_baru"
                                    accept="image/png,image/jpeg" class="hidden">
                            </label>
                            @if ($sekolah->logo_kabupaten)
                                <button type="button" wire:click="mintaHapusLogo('kabupaten')"
                                    class="mt-2 text-xs text-red-600 hover:text-red-700 hover:underline">
                                    Hapus logo kabupaten
                                </button>
                            @elseif ($logo_kabupaten_baru)
                                <button type="button" wire:click="batalPilihLogo('kabupaten')"
                                    class="mt-2 text-xs text-zinc-500 hover:text-zinc-700 hover:underline">
                                    Batalkan pilihan logo
                                </button>
                            @endif
                            <div wire:loading wire:target="logo_kabupaten_baru" class="text-xs text-zinc-400 mt-1">
                                Mengunggah...</div>
                            <x-input-error :messages="$errors->get('logo_kabupaten_baru')" class="mt-1" />
                        </div>
                    </div>
                </section>

                {{-- Penomoran Surat --}}
                <section id="penomoran" class="bg-white rounded-xl border border-zinc-100 shadow-sm p-6 scroll-mt-6">
                    <h2 class="text-base font-semibold text-zinc-900">Penomoran Surat</h2>
                    <p class="text-xs text-zinc-500 mt-0.5 mb-5">Pengaturan penandatangan dan urutan nomor dokumen.</p>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="jabatan_resmi_sppb" value="Jabatan Resmi Penandatangan SPPB" />
                                <x-text-input wire:model="jabatan_resmi_sppb" id="jabatan_resmi_sppb"
                                    class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('jabatan_resmi_sppb')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="kode_klasifikasi_surat" value="Kode Klasifikasi Surat" />
                                <x-text-input wire:model="kode_klasifikasi_surat" id="kode_klasifikasi_surat"
                                    class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('kode_klasifikasi_surat')" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <x-input-label for="nomor_urut_terakhir" value="Nomor Urut Terakhir" />
                            <x-text-input wire:model="nomor_urut_terakhir" id="nomor_urut_terakhir"
                                class="block mt-1 w-full sm:w-48" type="number" min="0" />
                            <x-input-error :messages="$errors->get('nomor_urut_terakhir')" class="mt-2" />

                            <div class="mt-3 flex gap-2.5 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="text-amber-600 shrink-0 mt-0.5">
                                    <path
                                        d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z">
                                    </path>
                                    <line x1="12" y1="9" x2="12" y2="13"></line>
                                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                                </svg>
                                <p class="text-xs text-amber-800">
                                    Nomor NPB berikutnya akan mulai dari angka ini + 1 — khusus tahun anggaran
                                    <strong>{{ $tahunAnggaranAktif->tahun }}</strong> yang lagi aktif. Ubah cuma buat
                                    lanjutin urutan dari pencatatan kertas lama — salah isi bisa bikin nomor surat
                                    baru bentrok/melompat.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="flex justify-end">
                    <x-primary-button>Simpan Perubahan</x-primary-button>
                </div>
            </form>

            {{-- Akun Saya --}}
            <section id="akun" class="bg-white rounded-xl border border-zinc-100 shadow-sm p-6 scroll-mt-6">
                <h2 class="text-base font-semibold text-zinc-900">Akun Saya</h2>
                <p class="text-xs text-zinc-500 mt-0.5 mb-5">Nama dan email ini dipakai untuk login ke akun kamu —
                    beda dengan kontak sekolah di atas.</p>

                @if (session('success_akun'))
                    <div x-data="{ show: true }" x-show="show" x-transition
                        class="flex items-center justify-between gap-3 mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-sm">
                        <span class="flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                            </svg>
                            {{ session('success_akun') }}
                        </span>
                        <button @click="show = false" type="button"
                            class="text-emerald-600 hover:text-emerald-800">✕</button>
                    </div>
                @endif

                <form wire:submit="simpanAkun" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="nama_pengguna" value="Nama" />
                            <x-text-input wire:model="nama_pengguna" id="nama_pengguna" class="block mt-1 w-full"
                                type="text" autocomplete="name" />
                            <x-input-error :messages="$errors->get('nama_pengguna')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="email_pengguna" value="Email Login" />
                            <x-text-input wire:model="email_pengguna" id="email_pengguna" class="block mt-1 w-full"
                                type="email" autocomplete="username" />
                            <x-input-error :messages="$errors->get('email_pengguna')" class="mt-2" />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <x-primary-button>Simpan Perubahan</x-primary-button>
                    </div>
                </form>
            </section>

            {{-- Keamanan --}}
            <section id="keamanan" class="bg-white rounded-xl border border-zinc-100 shadow-sm p-6 scroll-mt-6">
                <h2 class="text-base font-semibold text-zinc-900">Keamanan</h2>
                <p class="text-xs text-zinc-500 mt-0.5 mb-5">Ubah password akun kamu secara berkala.</p>

                @if (session('success_password'))
                    <div x-data="{ show: true }" x-show="show" x-transition
                        class="flex items-center justify-between gap-3 mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-sm">
                        <span class="flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                            </svg>
                            {{ session('success_password') }}
                        </span>
                        <button @click="show = false" type="button"
                            class="text-emerald-600 hover:text-emerald-800">✕</button>
                    </div>
                @endif

                @if (auth()->user()->google_id)
                    <div class="flex items-start gap-3 p-4 bg-zinc-50 border border-zinc-200 rounded-lg">
                        <svg width="18" height="18" viewBox="0 0 24 24" class="shrink-0 mt-0.5">
                            <path fill="#4285F4"
                                d="M23.52 12.27c0-.85-.08-1.67-.22-2.45H12v4.63h6.47c-.28 1.5-1.13 2.77-2.4 3.63v3h3.89c2.28-2.1 3.56-5.2 3.56-8.81z" />
                            <path fill="#34A853"
                                d="M12 24c3.24 0 5.96-1.07 7.95-2.92l-3.89-3c-1.08.72-2.45 1.15-4.06 1.15-3.13 0-5.78-2.11-6.73-4.95H1.26v3.1C3.24 21.3 7.28 24 12 24z" />
                            <path fill="#FBBC05"
                                d="M5.27 14.28A7.2 7.2 0 0 1 4.88 12c0-.79.14-1.56.39-2.28V6.62H1.26A11.98 11.98 0 0 0 0 12c0 1.94.46 3.77 1.26 5.38l4.01-3.1z" />
                            <path fill="#EA4335"
                                d="M12 4.77c1.76 0 3.35.61 4.6 1.8l3.44-3.44C17.96 1.19 15.24 0 12 0 7.28 0 3.24 2.7 1.26 6.62l4.01 3.1C6.22 6.88 8.87 4.77 12 4.77z" />
                        </svg>
                        <p class="text-sm text-zinc-600">
                            Kamu login pakai akun Google, jadi nggak ada password yang perlu diatur di sini.
                            Keamanan akun kamu dikelola langsung lewat akun Google kamu.
                        </p>
                    </div>
                @else
                    <form wire:submit="gantiPassword" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="password_baru" value="Password Baru" />
                                <x-text-input wire:model="password_baru" id="password_baru" class="block mt-1 w-full"
                                    type="password" />
                                <x-input-error :messages="$errors->get('password_baru')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="password_baru_confirmation" value="Konfirmasi Password Baru" />
                                <x-text-input wire:model="password_baru_confirmation" id="password_baru_confirmation"
                                    class="block mt-1 w-full" type="password" />
                            </div>
                        </div>
                        <p class="text-xs text-zinc-500">Minimal 8 karakter.</p>

                        <div class="flex justify-end">
                            <x-primary-button>Ubah Password</x-primary-button>
                        </div>
                    </form>
                @endif
            </section>
        </div>
    </div>

    <x-modal-konfirmasi-hapus :show="$hapusLogoJenis !== null"
        :title="$hapusLogoJenis === 'kabupaten' ? 'Hapus Logo Kabupaten?' : 'Hapus Logo Sekolah?'"
        confirm-method="eksekusiHapusLogo" cancel-method="batalHapusLogo" confirm-label="Ya, Hapus Logo">
        @if ($hapusLogoJenis === 'kabupaten')
            <p>Logo kabupaten <strong>wajib</strong> ada di kop surat. Hapus hanya kalau salah unggah, dan segera
                unggah logo yang benar. Surat yang dibuat sebelum logo baru diunggah akan memiliki kop kosong di
                bagian itu.</p>
        @else
            <p>Logo sekolah akan dihapus dan surat berikutnya dibuat tanpa logo sekolah. Anda bisa mengunggah
                logo lagi kapan saja.</p>
        @endif
    </x-modal-konfirmasi-hapus>
</div>