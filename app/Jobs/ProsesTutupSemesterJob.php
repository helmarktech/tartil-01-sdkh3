<?php

namespace App\Jobs;

use App\Models\Semester;
use App\Services\TutupSemesterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Proses tutup semester di latar belakang (snapshot ratusan siswa) agar
 * request HTTP admin tidak kena batas waktu proxy (gateway timeout).
 */
class ProsesTutupSemesterJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $semesterId,
        public ?int $userId = null,
    ) {}

    public function handle(TutupSemesterService $service): void
    {
        $semester = Semester::find($this->semesterId);
        if (! $semester || $semester->status === 'ditutup') {
            return; // idempoten: sudah ditutup oleh proses lain
        }

        $service->proses($semester, $this->userId);
    }
}
