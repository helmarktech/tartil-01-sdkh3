<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class PenilaianRaporNilai extends Model
{
    use Auditable;

    protected $table = 'penilaian_rapor_nilais';

    protected $fillable = [
        'penilaian_id', 'siswa_id', 'indikator_penilaian_id',
        'nilai', 'catatan', 'diisi_oleh', 'tanggal_diisi',
    ];

    // ── Relations ──

    public function penilaian()
    {
        return $this->belongsTo(PenilaianRaporInternal::class, 'penilaian_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }

    public function indikator()
    {
        return $this->belongsTo(IndikatorPenilaian::class, 'indikator_penilaian_id');
    }

    public function pengisi()
    {
        return $this->belongsTo(Guru::class, 'diisi_oleh');
    }

    /**
     * Predikat nilai rapor (skala 0-100, dikonversi dari formula skala 0-10):
     * <=7.7 BELUM TERCAPAI, <=8.2 CUKUP BAIK, <=8.7 BAIK,
     * <=9.2 SANGAT BAIK, >9.2 ISTIMEWA.
     */
    public static function predikat(float|int|null $nilai): string
    {
        if ($nilai === null) {
            return '-';
        }

        return match (true) {
            $nilai <= 77 => 'BELUM TERCAPAI',
            $nilai <= 82 => 'CUKUP BAIK',
            $nilai <= 87 => 'BAIK',
            $nilai <= 92 => 'SANGAT BAIK',
            default => 'ISTIMEWA',
        };
    }

    /**
     * Warna badge predikat pada rapor PDF.
     */
    public static function predikatBadge(float|int|null $nilai): string
    {
        return match (self::predikat($nilai)) {
            'BELUM TERCAPAI' => 'bk',
            'CUKUP BAIK' => 'bc',
            default => 'bb',
        };
    }
}
