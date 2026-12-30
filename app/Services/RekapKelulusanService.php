<?php

namespace App\Services;

use App\Http\Controllers\PenilaianRaporInternalController;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use Illuminate\Support\Collection;

/**
 * Satu sumber kebenaran rekap kelulusan per semester berdasarkan Penilaian
 * Internal (nilai rapor = rata-rata indikator; lulus bila >= KKM).
 * Dipakai oleh statistik (perbandingan per semester/TA) dan halaman
 * Pindah Tartil (hasil semester sebelumnya per siswa).
 */
class RekapKelulusanService
{
    /**
     * Rekap kelulusan satu semester.
     *
     * @return array{adaData: bool, lulus: int, tidakLulus: int, belumDinilai: int, totalDinilai: int, totalSiswa: int}
     */
    public static function perSemester(Semester $semester): array
    {
        $penilaian = static::penilaianSemester($semester);
        if (! $penilaian) {
            return [
                'adaData' => false, 'lulus' => 0, 'tidakLulus' => 0,
                'belumDinilai' => 0, 'totalDinilai' => 0, 'totalSiswa' => 0,
            ];
        }

        $rata = static::rataPerSiswa($penilaian);

        $lulus = $rata->filter(fn ($v) => $v >= PenilaianRaporInternalController::KKM)->count();
        $tidakLulus = $rata->filter(fn ($v) => $v < PenilaianRaporInternalController::KKM)->count();
        $totalDinilai = $rata->count();

        $berjalan = $semester->is_aktif && $semester->status !== 'ditutup';
        $totalSiswa = $berjalan
            ? Siswa::where('status', 'aktif')->count()
            : SemesterSiswa::where('semester_id', $semester->id)->count();

        return [
            'adaData' => true,
            'lulus' => $lulus,
            'tidakLulus' => $tidakLulus,
            'belumDinilai' => max(0, $totalSiswa - $totalDinilai),
            'totalDinilai' => $totalDinilai,
            'totalSiswa' => $totalSiswa,
        ];
    }

    /**
     * Peta kelulusan per siswa untuk satu semester: [siswa_id => bool lulus].
     *
     * @return array<int, bool>
     */
    public static function petaPerSiswa(Semester $semester): array
    {
        $penilaian = static::penilaianSemester($semester);
        if (! $penilaian) {
            return [];
        }

        return static::rataPerSiswa($penilaian)
            ->map(fn ($v) => $v >= PenilaianRaporInternalController::KKM)
            ->all();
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
