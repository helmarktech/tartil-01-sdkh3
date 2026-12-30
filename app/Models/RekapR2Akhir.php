<?php

namespace App\Models;

use App\Http\Controllers\PenilaianRaporInternalController;
use App\Services\JurnalSiswaService;
use Illuminate\Database\Eloquent\Model;

class RekapR2Akhir extends Model
{
    protected $table = 'rekap_r2_akhirs';

    protected $fillable = [
        'semester_id', 'kelas_id', 'siswa_id',
        'r2_harian', 'r2_penilaian', 'r2_akhir', 'is_lulus',
        'jumlah_indikator', 'jumlah_terisi', 'is_mutasi', 'last_calculated',
    ];

    protected $casts = [
        'is_lulus' => 'boolean',
        'is_mutasi' => 'boolean',
        'last_calculated' => 'datetime',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class);
    }

    public function semester()
    {
        return $this->belongsTo(Semester::class);
    }

    /**
     * Ambil atau buat rekap R2 untuk siswa.
     * Kalau sudah ada dan belum expired (24 jam), return cache.
     * Kalau tidak ada atau expired, hitung ulang.
     */
    public static function getOrCalculate(Siswa $siswa, Semester $semester, Kelas $kelas): self
    {
        $rekap = static::where('semester_id', $semester->id)
            ->where('kelas_id', $kelas->id)
            ->where('siswa_id', $siswa->id)
            ->first();

        // Kalau ada dan masih fresh (< 24 jam), return
        if ($rekap && $rekap->last_calculated->diffInHours(now()) < 24) {
            return $rekap;
        }

        // Hitung ulang
        return static::calculateAndSave($siswa, $semester, $kelas);
    }

    /**
     * Hitung R2 dan simpan ke cache.
     */
    public static function calculateAndSave(Siswa $siswa, Semester $semester, Kelas $kelas): self
    {
        $indikators = IndikatorPenilaian::byJenis($kelas->jenis);
        $penilaian = PenilaianRaporInternal::where('semester_id', $semester->id)
            ->whereIn('status', ['aktif', 'selesai'])
            ->first();

        // R2 Penilaian
        $nilaiFilled = collect();
        if ($penilaian) {
            $nilaiRows = PenilaianRaporNilai::where('penilaian_id', $penilaian->id)
                ->where('siswa_id', $siswa->id)
                ->whereIn('indikator_penilaian_id', $indikators->pluck('id'))
                ->whereNotNull('nilai')
                ->get();
            $nilaiFilled = $nilaiRows->pluck('nilai');
        }
        $r2Penilaian = $nilaiFilled->count() > 0 ? round($nilaiFilled->avg()) : 0;

        // R2 Harian — sistem poin: B=2, C=1, K=0. Hanya sebagai info rekap
        // mengaji harian; TIDAK masuk hitungan nilai rapor.
        // Via SSOT (JurnalSiswaService): 1 tanggal = 1 hari, hanya hari aktif
        // (Senin-Kamis), bukan hari libur kelas, dalam rentang semester.
        $jurnals = JurnalSiswaService::jurnalEfektif($siswa->id, $semester, $kelas->id)
            ->whereNotNull('penilaian');

        $totalJurnal = $jurnals->count();
        $r2Harian = 0;
        if ($totalJurnal > 0) {
            $bCount = $jurnals->where('penilaian', 'B')->count();
            $cCount = $jurnals->where('penilaian', 'C')->count();
            $totalPoin = ($bCount * 2) + ($cCount * 1);
            $maxPoin = $totalJurnal * 2;
            $r2Harian = round(($totalPoin / $maxPoin) * 100);
        }

        // Nilai rapor murni dari Penilaian Rapor Internal (per keputusan klien:
        // nilai B/C/K harian tidak lagi masuk penilaian rapor).
        $r2Akhir = $r2Penilaian;

        // Kelulusan terhadap KKM semester (snapshot KKM bila sudah dikunci saat
        // tutup semester; kalau belum, pakai KKM default yang berlaku).
        // null = belum ada nilai sama sekali (bukan "tidak lulus").
        $kkm = $semester->kkm ?? PenilaianRaporInternalController::KKM;
        $isLulus = $nilaiFilled->count() > 0 ? ($r2Akhir >= $kkm) : null;

        return static::updateOrCreate(
            ['semester_id' => $semester->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id],
            [
                'r2_harian' => $r2Harian,
                'r2_penilaian' => $r2Penilaian,
                'r2_akhir' => $r2Akhir,
                'is_lulus' => $isLulus,
                'jumlah_indikator' => $indikators->count(),
                'jumlah_terisi' => $nilaiFilled->count(),
                'is_mutasi' => $siswa->isMutasi,
                'last_calculated' => now(),
            ]
        );
    }
}
