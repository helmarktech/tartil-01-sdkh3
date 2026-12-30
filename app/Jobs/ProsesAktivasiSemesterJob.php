<?php

namespace App\Jobs;

use App\Models\Semester;
use App\Models\User;
use App\Notifications\GuruNotifikasi;
use App\Services\AktivasiSemesterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;

/**
 * Proses aktivasi semester di latar belakang (snapshot roster + tanda guru
 * lama) dan kirim notifikasi ke admin saat berhasil.
 */
class ProsesAktivasiSemesterJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $semesterId,
        public ?int $userId = null,
    ) {}

    public function handle(AktivasiSemesterService $service): void
    {
        $semester = Semester::find($this->semesterId);
        if (! $semester || $semester->status === 'ditutup') {
            return;
        }

        $count = $service->proses($semester, $this->userId);

        // Notifikasi ke semua admin: aktivasi berhasil
        foreach (User::where('role', 'admin')->get() as $admin) {
            Notification::send($admin, new GuruNotifikasi(
                'semester_aktif',
                'Semester Baru Diaktifkan',
                "Semester {$semester->nama} berhasil diaktifkan. "
                ."Snapshot: {$count['kelas']} kelas tartil, {$count['siswa']} siswa. "
                .'Guru semester sebelumnya telah ditandai sebagai guru lama.',
                '/admin/semester'
            ));
        }
    }
}
