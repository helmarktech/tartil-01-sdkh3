<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            // Hanya kelas yang dipilih admin yang menampilkan poin C
            // (Capaian Hafalan Siswa) pada rapor PDF internal
            $table->boolean('tampil_capaian_hafalan')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            $table->dropColumn('tampil_capaian_hafalan');
        });
    }
};
