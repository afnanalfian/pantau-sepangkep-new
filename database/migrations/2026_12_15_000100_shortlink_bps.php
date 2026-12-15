<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lampiran link tugas: URL asli + hasil pemendekan s.bps.go.id
        Schema::table('task_attachments', function (Blueprint $t) {
            $t->text('original_url')->nullable()->after('url');
            $t->string('short_url')->nullable()->after('original_url');
            $t->unsignedBigInteger('sbps_link_id')->nullable()->after('short_url');
            $t->string('shorten_status', 12)->nullable()->after('sbps_link_id'); // shortened | skipped | failed
            $t->string('shorten_error')->nullable()->after('shorten_status');
        });

        // Catatan internal: satu token kantor dipakai bersama, jadi PANTAU mencatat siapa pembuat tiap link
        Schema::create('shortlinks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sbps_link_id')->unique();
            $t->string('keyword');
            $t->string('short_url');
            $t->text('target_url')->nullable();
            $t->string('title')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('task_attachment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('sumber', 12)->default('menu'); // menu | lampiran
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shortlinks');
        Schema::table('task_attachments', function (Blueprint $t) {
            $t->dropColumn(['original_url', 'short_url', 'sbps_link_id', 'shorten_status', 'shorten_error']);
        });
    }
};
