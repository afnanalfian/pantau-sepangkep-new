<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Register lama: derajat "Segera"/"Sangat Segera" dan perihal panjang. */
    public function up(): void
    {
        Schema::table('surats', function (Blueprint $t) {
            $t->string('sifat', 30)->nullable()->change();
            $t->text('perihal')->change();
        });
    }

    public function down(): void
    {
        Schema::table('surats', function (Blueprint $t) {
            $t->string('sifat', 5)->nullable()->change();
            $t->string('perihal')->change();
        });
    }
};
