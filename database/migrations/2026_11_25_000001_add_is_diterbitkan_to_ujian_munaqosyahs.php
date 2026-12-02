<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujian_munaqosyahs', function (Blueprint $table) {
            // Hanya ujian yang diterbitkan admin yang tampil di menu munaqosyah siswa
            $table->boolean('is_diterbitkan')->default(false)->after('status_pendaftaran');
        });
    }

    public function down(): void
    {
        Schema::table('ujian_munaqosyahs', function (Blueprint $table) {
            $table->dropColumn('is_diterbitkan');
        });
    }
};
