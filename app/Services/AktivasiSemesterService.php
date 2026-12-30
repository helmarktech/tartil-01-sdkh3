<?php

namespace App\Services;

use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\SemesterAuditLog;

/**
 * Pipeline aktivasi semester: nonaktifkan semester lain, tandai guru lama,
 * lalu bangun ulang snapshot roster (bulk). Dirancang dijalankan di
 * background job (ProsesAktivasiSemesterJob) agar konsisten dengan tutup
 * semester dan tidak membebani request HTTP.
 */
class AktivasiSemesterService
{
    public function __construct(private TutupSemesterService $tutup) {}

    /**
     * @return array{kelas: int, siswa: int}
     */
    public function proses(Semester $semester, ?int $userId = null): array
    {
        // Nonaktifkan semester lain yang sedang aktif
        Semester::where('is_aktif', true)->update(['is_aktif' => false, 'status' => 'nonaktif']);

        // Tandai guru lama: guru pengampu semester sebelumnya, disalin dari
        // guru saat ini SEBELUM ada perubahan penempatan untuk semester baru.
        Kelas::where('status', 'aktif')->get()->each(
            fn ($k) => $k->update(['guru_lama_id' => $k->guru_id])
        );
        KelasReguler::where('is_aktif', true)->get()->each(
            fn ($k) => $k->update(['guru_lama_id' => $k->guru_pengampu_id])
        );

        // Refresh instance setelah bulk update di atas agar perubahan is_aktif
        // benar-benar tertulis juga saat proses dijalankan ulang (idempoten).
        $semester->refresh()->update(['is_aktif' => true, 'status' => 'aktif']);

        // Bangun ulang snapshot roster (bulk insert)
        $count = $this->tutup->refreshSnapshot($semester, "Snapshot aktifkan {$semester->nama}");

        SemesterAuditLog::log($semester, 'aktivasi', 'selesai', 0, [
            'kelas' => $count['kelas'],
            'siswa' => $count['siswa'],
        ], $userId);

        return $count;
    }
}
