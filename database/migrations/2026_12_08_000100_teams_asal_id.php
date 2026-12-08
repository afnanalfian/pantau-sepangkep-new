<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tim utama hasil pemecahan: catat tim induk lamanya (untuk saran pindah tugas & riwayat). */
    public function up(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->foreignId('asal_id')->nullable()->after('parent_id')->constrained('teams')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->dropConstrainedForeignId('asal_id'));
    }
};
