<?php

namespace App\Console\Commands;

use App\Models\Semester;
use App\Models\User;
use App\Notifications\GuruNotifikasi;
use App\Services\RekapPengisianJurnal;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class JurnalPengingatAdmin extends Command
{
    protected $signature = 'jurnal:pengingat-admin {--tanggal= : Tanggal simulasi (Y-m-d), default hari ini}';

    protected $description = 'Kirim rekap pengisian jurnal harian ke admin (detail nama di dashboard)';

    public function handle(): int
    {
        $tanggal = $this->option('tanggal')
            ? Carbon::parse($this->option('tanggal'))
            : now();

        // Hanya hari aktif pembelajaran (Senin-Kamis) — hari lain tidak ada kewajiban jurnal
        if ($tanggal->dayOfWeek < 1 || $tanggal->dayOfWeek > 4) {
            $this->info($tanggal->format('Y-m-d').' bukan hari aktif (Jumat-Minggu) — notifikasi tidak dikirim.');

            return self::SUCCESS;
        }

        $semesterAktif = Semester::aktif()->where('status', '!=', 'ditutup')->first();
        if (! $semesterAktif) {
            $this->warn('Tidak ada semester berjalan — notifikasi tidak dikirim.');

            return self::SUCCESS;
        }

        $rekap = RekapPengisianJurnal::untukTanggal($tanggal);
        $totalGuru = $rekap['totalGuru'];
        $jumlahBelum = $rekap['jumlahBelum'];
        $tanggalStr = $rekap['tanggalStr'];

        $judul = 'Pengisian Jurnal Harian — '.$tanggal->format('d/m/Y');

        // Pesan sengaja ringkas — detail nama guru ditampilkan di dashboard admin
        if ($jumlahBelum > 0) {
            $pesan = "Dari {$totalGuru} guru tartil, {$jumlahBelum} guru belum mengisi jurnal hari ini. Lihat dashboard untuk detailnya.";
            $tipe = 'jurnal_belum';
        } else {
            $pesan = "Seluruh {$totalGuru} guru tartil sudah mengisi jurnal hari ini.";
            $tipe = 'jurnal_lengkap';
        }

        $terkirim = 0;
        $terlewati = 0;
        foreach (User::where('role', 'admin')->get() as $admin) {
            // Dedup: satu notifikasi per admin per tanggal
            $sudahAda = $admin->notifications()
                ->whereDate('created_at', $tanggalStr)
                ->where('data->tipe', 'jurnal_pengingat')
                ->exists();
            if ($sudahAda) {
                $terlewati++;

                continue;
            }

            Notification::send($admin, new GuruNotifikasi(
                'jurnal_pengingat',
                $judul,
                $pesan,
                '/admin/dashboard'
            ));
            $terkirim++;
        }

        $this->info("{$judul} — {$jumlahBelum}/{$totalGuru} guru belum mengisi. Notifikasi terkirim ke {$terkirim} admin.");
        if ($terkirim === 0 && $terlewati > 0) {
            $this->comment("{$terlewati} admin sudah menerima notifikasi untuk tanggal ini (anti-duplikat) — bukan error.");
        }

        return self::SUCCESS;
    }
}
