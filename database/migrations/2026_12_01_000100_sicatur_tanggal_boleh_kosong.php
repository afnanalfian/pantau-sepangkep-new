<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Register lama: nomor yang tanggalnya kosong tetap diimpor dengan tanggal kosong. */
    public function up(): void
    {
        Schema::table('surats', fn (Blueprint $t) => $t->date('tanggal')->nullable()->change());
    }

    public function down(): void
    {
        // Baris tanpa tanggal harus dilengkapi dulu sebelum kolom dikembalikan ke NOT NULL.
        Schema::table('surats', fn (Blueprint $t) => $t->date('tanggal')->nullable(false)->change());
    }
};
