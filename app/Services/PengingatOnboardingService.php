<?php

namespace App\Services;

use App\Mail\NotifikasiLanggananMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mengingatkan pengguna yang sudah mendaftar (email terverifikasi) tetapi belum menyelesaikan registrasi sekolah.
 * Dikirim tepat 2 dan 6 hari setelah mendaftar — kondisi tanggalnya membuat setiap orang hanya diingatkan
 * dua kali tanpa perlu kolom penanda.
 */
class PengingatOnboardingService
{
    public const HARI_PENGINGAT = [2, 6];

    public function kirim(Carbon $hariIni): int
    {
        $terkirim = 0;

        foreach (self::HARI_PENGINGAT as $hari) {
            $pengguna = User::where('role', 'sekolah')
                ->whereNull('sekolah_id')
                ->whereNotNull('email_verified_at')
                ->whereNotNull('email')
                ->whereDate('created_at', $hariIni->copy()->subDays($hari)->toDateString())
                ->get();

            foreach ($pengguna as $user) {
                try {
                    Mail::to($user->email)->send(new NotifikasiLanggananMail(
                        'Tinggal selangkah lagi: lengkapi registrasi sekolahmu',
                        'lengkapi-profil',
                        ['nama' => $user->name, 'url' => route('lengkapi-profil')],
                    ));
                    $terkirim++;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $terkirim;
    }
}
