<?php

namespace App\Services;

use App\Http\Controllers\PenilaianRaporInternalController;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use Illuminate\Support\Collection;

/**
 * Satu sumber kebenaran rekap kelulusan per semester berdasarkan Penilaian
 * Internal (nilai rapor = rata-rata indikator; lulus bila >= KKM).
 *
 * Semester AKTIF  → dihitung live dari penilaian_rapor_nilais.
 * Semester DITUTUP → dibaca dari snapshot terkunci rekap_r2_akhirs.is_lulus
 * (dengan fallback hitung dari r2_akhir untuk data yang belum di-backfill).
 *
 * Dipakai oleh statistik (perbandingan per semester/TA) dan halaman
 * Pindah Tartil (hasil semester sebelumnya per siswa).
 */
class RekapKelulusanService
{
    /**
     * KKM efektif sebuah semester: nilai snapshot yang dikunci saat tutup
     * semester, atau KKM default yang berlaku bila belum dikunci.
     */
    public static function kkm(Semester $semester): int
    {
        return $semester->kkm ?? PenilaianRaporInternalController::KKM;
    }

    /**
     * Rekap kelulusan satu semester.
     *
     * @return array{adaData: bool, lulus: int, tidakLulus: int, belumDinilai: int, totalDinilai: int, totalSiswa: int}
     */
    public static function perSemester(Semester $semester): array
    {
        $kosong = [
            'adaData' => false, 'lulus' => 0, 'tidakLulus' => 0,
            'belumDinilai' => 0, 'totalDinilai' => 0, 'totalSiswa' => 0,
        ];

        $berjalan = $semester->status !== 'ditutup';
        $statusPerSiswa = static::statusKelulusanSemester($semester);
        $totalSiswa = $berjalan
            ? Siswa::where('status', 'aktif')->count()
            : SemesterSiswa::where('semester_id', $semester->id)->count();

        $adaSumber = $statusPerSiswa->isNotEmpty()
            || ($berjalan && static::penilaianSemester($semester) !== null)
            || (! $berjalan && $totalSiswa > 0);
        if (! $adaSumber) {
            return $kosong;
        }

        $dinilai = $statusPerSiswa->filter(fn ($v) => $v !== null);

        return [
            'adaData' => true,
            'lulus' => $dinilai->filter(fn ($v) => $v === true)->count(),
            'tidakLulus' => $dinilai->filter(fn ($v) => $v === false)->count(),
            'belumDinilai' => max(0, $totalSiswa - $dinilai->count()),
            'totalDinilai' => $dinilai->count(),
            'totalSiswa' => $totalSiswa,
        ];
    }

    /**
     * Peta kelulusan per siswa untuk satu semester: [siswa_id => bool|null lulus].
     *
     * @return array<int, bool|null>
     */
    public static function petaPerSiswa(Semester $semester): array
    {
        return static::statusKelulusanSemester($semester)->all();
    }

    /**
     * Semester DITUTUP terbaru yang memiliki penilaian rapor (untuk
     * informasi "hasil semester sebelumnya" di halaman Pindah Tartil).
     */
    public static function semesterKelulusanTerakhir(): ?Semester
    {
        $semIds = PenilaianRaporInternal::pluck('semester_id')->all();

        return Semester::where('status', 'ditutup')
            ->whereIn('id', $semIds ?: [0])
            ->orderBy('tanggal_selesai', 'desc')
            ->first();
    }

    /**
     * Status kelulusan per siswa: snapshot terkunci untuk semester ditutup
     * (bila tersedia), hitung live dari penilaian internal untuk semester
     * aktif maupun semester ditutup yang belum punya snapshot R2.
     *
     * @return Collection<int, bool|null>
     */
    private static function statusKelulusanSemester(Semester $semester): Collection
    {
        if ($semester->status === 'ditutup'
            && RekapR2Akhir::where('semester_id', $semester->id)->exists()) {
            return static::statusDariSnapshot($semester);
        }

        $penilaian = static::penilaianSemester($semester);
        if (! $penilaian) {
            return collect();
        }

        $kkm = static::kkm($semester);

        return static::rataPerSiswa($penilaian)
            ->map(fn ($v) => $v >= $kkm);
    }

    /**
     * Status kelulusan per siswa dari snapshot rekap_r2_akhirs (terkunci).
     * Baris terbaru per siswa yang dipakai (siswa bisa berpindah kelas).
     * Fallback: baris lama dengan is_lulus null tetapi sudah punya nilai
     * diturunkan dari r2_akhir terhadap KKM semester.
     *
     * @return Collection<int, bool|null>
     */
    private static function statusDariSnapshot(Semester $semester): Collection
    {
        $kkm = static::kkm($semester);

        return RekapR2Akhir::where('semester_id', $semester->id)
            ->orderBy('id')
            ->get(['siswa_id', 'is_lulus', 'r2_akhir', 'jumlah_terisi'])
            ->keyBy('siswa_id')
            ->map(function ($row) use ($kkm) {
                if ($row->is_lulus !== null) {
                    return (bool) $row->is_lulus;
                }
                // Baris lama (sebelum is_lulus ada) yang sudah punya nilai
                if ((int) $row->jumlah_terisi > 0) {
                    return $row->r2_akhir >= $kkm;
                }

                return null; // belum dinilai
            });
    }

    private static function penilaianSemester(Semester $semester): ?PenilaianRaporInternal
    {
        return PenilaianRaporInternal::where('semester_id', $semester->id)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Rata-rata nilai indikator per siswa untuk sebuah penilaian.
     *
     * @return Collection<int, float>
     */
    private static function rataPerSiswa(PenilaianRaporInternal $penilaian): Collection
    {
        return PenilaianRaporNilai::where('penilaian_id', $penilaian->id)
            ->whereNotNull('nilai')
            ->selectRaw('siswa_id, AVG(nilai) as rata')
            ->groupBy('siswa_id')
            ->pluck('rata', 'siswa_id');
    }
}
