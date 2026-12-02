<?php

namespace App\Console\Commands;

use App\Services\PengingatOnboardingService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class IngatkanOnboarding extends Command
{
    protected $signature = 'sekolah:ingatkan-onboarding {--tanggal= : Anggap hari ini = tanggal ini (YYYY-MM-DD), untuk uji coba}';

    protected $description = 'Ingatkan pengguna yang sudah mendaftar tetapi belum melengkapi registrasi sekolah (2 dan 6 hari setelah mendaftar)';

    public function handle(PengingatOnboardingService $service): int
    {
        $tanggal = $this->option('tanggal');

        if ($tanggal !== null && !Carbon::hasFormat($tanggal, 'Y-m-d')) {
            $this->error('Format --tanggal harus YYYY-MM-DD.');

            return self::FAILURE;
        }

        $hariIni = $tanggal ? Carbon::createFromFormat('Y-m-d', $tanggal)->startOfDay() : now()->startOfDay();

        $this->info($service->kirim($hariIni) . ' email pengingat registrasi terkirim.');

        return self::SUCCESS;
    }
}
