<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nama merek aplikasi menjadi "Surat Kita". Migrasi awal menanam nama bawaan "Sistem Surat" di tabel
 * app_settings; migrasi ini menggantinya HANYA bila nama itu belum pernah diubah admin.
 *
 * Kalau admin sudah memakai nama lain lewat menu Pengaturan Aplikasi, barisnya tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('app_settings')
            ->where('nama_aplikasi', 'Sistem Surat')
            ->update(['nama_aplikasi' => 'Surat Kita']);
    }

    public function down(): void
    {
        // Sengaja kosong: tidak ada cara tahu apakah nama itu semula "Sistem Surat" atau diisi admin.
    }
};
