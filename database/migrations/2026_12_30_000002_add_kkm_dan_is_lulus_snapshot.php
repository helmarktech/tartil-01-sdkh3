<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot kelulusan per semester:
 * - semesters.kkm: KKM yang berlaku, dikunci saat semester ditutup agar
 *   perubahan KKM di masa depan tidak mengubah kelulusan historis.
 * - rekap_r2_akhirs.is_lulus: status lulus per siswa (null = belum dinilai),
 *   dihitung dari r2_akhir terhadap KKM semester saat rekap di-lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->unsignedSmallInteger('kkm')->nullable()->after('status');
        });

        Schema::table('rekap_r2_akhirs', function (Blueprint $table) {
            $table->boolean('is_lulus')->nullable()->after('r2_akhir');
        });
    }

    public function down(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->dropColumn('kkm');
        });

        Schema::table('rekap_r2_akhirs', function (Blueprint $table) {
            $table->dropColumn('is_lulus');
        });
    }
};
