<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - skipped_approval: tugas mandiri yang output-nya sudah diunggah sebelum pengajuannya disetujui
 *   → otomatis masuk "Menunggu verifikasi".
 * - taken_over_from: pelaksana awal tugas yang diambil alih ketua tim karena belum dikerjakan
 *   sampai deadline lewat (tetap dihitung tidak selesai untuk pelaksana awal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->boolean('skipped_approval')->default(false)->after('status');
            $t->foreignId('taken_over_from')->nullable()->after('assignee_id')->constrained('users')->nullOnDelete();
            $t->timestamp('taken_over_at')->nullable()->after('taken_over_from');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('taken_over_from');
            $t->dropColumn(['skipped_approval', 'taken_over_at']);
        });
    }
};
