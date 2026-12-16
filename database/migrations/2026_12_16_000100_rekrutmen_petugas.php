<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekrutmen_petugas', function (Blueprint $t) {
            $t->id();
            $t->string('periode', 60)->index();          // mis. "Kepka 2026"
            $t->string('nama');
            $t->string('posisi', 100)->nullable()->index();
            $t->string('status_seleksi', 60)->nullable();
            $t->string('alamat')->nullable();
            $t->string('kec_kode', 5)->nullable()->index();
            $t->string('kecamatan', 100)->nullable();
            $t->string('desa_kode', 5)->nullable();
            $t->string('desa', 100)->nullable();
            $t->string('tempat_lahir', 100)->nullable();
            $t->date('tanggal_lahir')->nullable();
            $t->unsignedTinyInteger('umur')->nullable();
            $t->char('jk', 1)->nullable();                // L | P
            $t->string('status_kawin', 30)->nullable();
            $t->string('pendidikan', 40)->nullable()->index();
            $t->string('pekerjaan', 100)->nullable();
            $t->string('pekerjaan_lain')->nullable();
            $t->boolean('terikat_kldi')->default(false);
            $t->string('nama_kldi')->nullable();
            $t->string('ket_kldi')->nullable();
            $t->string('telp', 40)->nullable();
            $t->string('sobat_id', 30)->nullable()->index();
            $t->string('email')->nullable()->index();
            $t->boolean('punya_motor')->default(false);
            $t->boolean('bisa_motor')->default(false);
            $t->boolean('capi')->default(false);
            $t->boolean('android')->default(false);
            $t->string('merk_hp', 100)->nullable();
            $t->string('tipe_hp', 100)->nullable();
            $t->string('ram_hp', 20)->nullable();
            $t->boolean('bisa_komputer')->default(false);
            $t->boolean('punya_laptop')->default(false);
            $t->boolean('pernah_bps')->default(false);
            $t->json('pengalaman')->nullable();            // ["SP","ST","SE","Susenas","Sakernas","SBH"]
            $t->boolean('nik_terverifikasi')->default(false);
            $t->boolean('jalur_prestasi')->default(false);
            $t->string('nama_pj')->nullable();

            $t->timestamp('direkomendasikan_pada')->nullable();
            $t->foreignId('direkomendasikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('penawaran', 20)->default('belum')->index(); // belum | sudah | tidak_eligible
            $t->timestamp('penawaran_pada')->nullable();
            $t->foreignId('penawaran_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('rekrutmen_riwayats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('petugas_id')->constrained('rekrutmen_petugas')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('jenis', 20);   // rekomendasi | penawaran
            $t->string('dari', 30)->nullable();
            $t->string('ke', 30)->nullable();
            $t->string('catatan')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekrutmen_riwayats');
        Schema::dropIfExists('rekrutmen_petugas');
    }
};
