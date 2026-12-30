<?php

namespace App\Console\Commands;

use App\Models\PenilaianRaporInternal;
use App\Models\Semester;
use Illuminate\Console\Command;

/**
 * Perbaikan data: selesaikan penilaian rapor milik semester yang sudah
 * ditutup (dulu tutup semester tidak mengubah status penilaian, sehingga
 * bisa ada dua penilaian 'aktif' dan lookup mengambil yang salah).
 * Idempoten — aman dijalankan berulang.
 */
class SyncStatusPenilaianSemester extends Command
{
    protected $signature = 'penilaian:sync-status-semester';

    protected $description = 'Set status penilaian rapor menjadi selesai untuk semester yang sudah ditutup';

    public function handle(): int
    {
        $penilaians = PenilaianRaporInternal::with('semester')
            ->where('status', 'aktif')
            ->get();

        $diubah = 0;
        foreach ($penilaians as $p) {
            if ($p->semester && $p->semester->status === 'ditutup') {
                $p->update(['status' => 'selesai']);
                $this->info("✔ {$p->nama} ({$p->semester->nama}) → selesai");
                $diubah++;
            }
        }

        if ($diubah === 0) {
            $this->info('Tidak ada penilaian tidak konsisten — semua sudah benar.');
        } else {
            $this->info("Selesai: {$diubah} penilaian diperbaiki.");
        }

        // Laporan status akhir
        foreach (PenilaianRaporInternal::with('semester')->get() as $p) {
            $this->line("- {$p->nama} | semester: {$p->semester->nama} | status: {$p->status}");
        }

        return self::SUCCESS;
    }
}
