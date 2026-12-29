<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Simpan gambar kop surat (logo kiri/kanan, stempel, ttd) sebagai blob
     * base64 di database. Filesystem container (Laravel Cloud) bersifat
     * ephemeral — file upload hilang setiap deploy, sedangkan baris
     * database permanen dan ikut terduplikat saat snapshot tutup semester.
     */
    public function up(): void
    {
        Schema::table('kop_surat_rapors', function (Blueprint $table) {
            $table->longText('logo_blob')->nullable()->after('logo_path');
            $table->longText('logo_kanan_blob')->nullable()->after('logo_kanan_path');
            $table->longText('stempel_blob')->nullable()->after('stempel_path');
            $table->longText('ttd_blob')->nullable()->after('ttd_path');
        });
    }

    public function down(): void
    {
        Schema::table('kop_surat_rapors', function (Blueprint $table) {
            $table->dropColumn(['logo_blob', 'logo_kanan_blob', 'stempel_blob', 'ttd_blob']);
        });
    }
};
