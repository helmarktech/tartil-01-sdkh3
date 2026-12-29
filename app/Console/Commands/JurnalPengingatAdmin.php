<?php

namespace App\Console\Commands;

use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasLibur;
use App\Models\Semester;
use App\Models\User;
use App\Notifications\GuruNotifikasi;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class JurnalPengingatAdmin extends Command
{
    protected $signature = 'jurnal:pengingat-admin {--tanggal= : Tanggal simulasi (Y-m-d), default hari ini}';

    protected $description = 'Kirim rekap pengisian jurnal harian ke admin (total guru, guru belum mengisi beserta nama)';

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

        $tanggalStr = $tanggal->format('Y-m-d');

        // Kelas yang libur pada tanggal ini (dibebaskan dari kewajiban mengisi)
        $kelasLiburIds = KelasLibur::whereDate('tanggal', $tanggalStr)->pluck('kelas_id')->all();

        // Kelas yang sudah terisi jurnalnya pada tanggal ini
        $kelasTerisiIds = JurnalHarian::whereDate('tanggal', $tanggalStr)
            ->distinct()
            ->pluck('kelas_id')
            ->all();

        $kelasAktif = Kelas::where('status', 'aktif')->with('guru')->get();

        $belumPerGuru = []; // guru_id => ['nama' => ..., 'kelas' => [...]]
        $jumlahKelasLibur = 0;
        foreach ($kelasAktif as $kelas) {
            if (in_array($kelas->id, $kelasLiburIds)) {
                $jumlahKelasLibur++;

                continue;
            }
            if (in_array($kelas->id, $kelasTerisiIds)) {
                continue; // sudah mengisi
            }
            if (! $kelas->guru) {
                continue; // kelas tanpa guru tidak dihitung
            }
            $belumPerGuru[$kelas->guru->id]['nama'] = $kelas->guru->nama;
            $belumPerGuru[$kelas->guru->id]['kelas'][] = $kelas->nama;
        }

        $totalGuru = $kelasAktif->pluck('guru_id')->filter()->unique()->count();
        $jumlahBelum = count($belumPerGuru);
        $tanggalIndo = $tanggal->copy()->locale('id')->isoFormat('dddd, D MMMM YYYY');

        $judul = 'Pengisian Jurnal Harian — '.$tanggal->format('d/m/Y');

        if ($jumlahBelum > 0) {
            $daftar = collect($belumPerGuru)
                ->map(fn ($g) => $g['nama'].' ('.implode(', ', $g['kelas']).')')
                ->implode('; ');
            $pesan = "Dari {$totalGuru} guru tartil, {$jumlahBelum} guru BELUM mengisi jurnal hari ini ({$tanggalIndo}): {$daftar}.";
            $tipe = 'jurnal_belum';
        } else {
            $pesan = "Seluruh {$totalGuru} guru tartil sudah mengisi jurnal hari ini ({$tanggalIndo})."
                .($jumlahKelasLibur > 0 ? " {$jumlahKelasLibur} kelas libur." : '');
            $tipe = 'jurnal_lengkap';
        }

        $terkirim = 0;
        foreach (User::where('role', 'admin')->get() as $admin) {
            // Dedup: satu notifikasi per admin per tanggal
            $sudahAda = $admin->notifications()
                ->whereDate('created_at', $tanggalStr)
                ->where('data->tipe', 'jurnal_pengingat')
                ->exists();
            if ($sudahAda) {
                continue;
            }

            Notification::send($admin, new GuruNotifikasi(
                'jurnal_pengingat',
                $judul,
                $pesan,
                '/admin/monitoring-guru'
            ));
            $terkirim++;
        }

        $this->info("{$judul} — {$jumlahBelum}/{$totalGuru} guru belum mengisi. Notifikasi terkirim ke {$terkirim} admin.");

        return self::SUCCESS;
    }
}
