<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom "guru lama": guru pengampu pada semester sebelumnya, dicatat
     * otomatis saat semester baru diaktifkan agar perbandingan &
     * pergantian guru antar semester mudah terlihat.
     */
    public function up(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            if (! Schema::hasColumn('kelas', 'guru_lama_id')) {
                $table->foreignId('guru_lama_id')->nullable()->after('guru_id')
                    ->constrained('guru_tartils')->nullOnDelete();
            }
        });

        Schema::table('kelas_regulers', function (Blueprint $table) {
            if (! Schema::hasColumn('kelas_regulers', 'guru_lama_id')) {
                $table->foreignId('guru_lama_id')->nullable()->after('guru_pengampu_id')
                    ->constrained('guru_regulers')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guru_lama_id');
        });
        Schema::table('kelas_regulers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guru_lama_id');
        });
    }
};
