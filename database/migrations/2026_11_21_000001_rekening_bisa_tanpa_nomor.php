<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sejak v2.0 tabel ini = "Rekening Pembayaran". Satu entri bisa hanya berupa gambar QRIS
        // (tanpa nomor rekening & atas nama), jadi dua kolom itu boleh kosong.
        Schema::table('rekening_donasi', function (Blueprint $table) {
            $table->string('nomor_rekening')->nullable()->change();
            $table->string('atas_nama')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('rekening_donasi', function (Blueprint $table) {
            $table->string('nomor_rekening')->nullable(false)->change();
            $table->string('atas_nama')->nullable(false)->change();
        });
    }
};
