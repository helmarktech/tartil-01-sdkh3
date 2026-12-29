<?php

namespace App\Services;

use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasLibur;
use Carbon\Carbon;

/**
 * Rekap pengisian jurnal untuk satu tanggal: guru (pemilik kelas aktif)
 * mana yang sudah dan belum mengisi jurnal. Dipakai oleh command
 * pengingat admin (notifikasi 10 pagi) dan dashboard admin.
 */
class RekapPengisianJurnal
{
    public static function untukTanggal(Carbon $tanggal): array
    {
        $tanggalStr = $tanggal->format('Y-m-d');

        // Kelas yang libur pada tanggal ini (dibebaskan dari kewajiban mengisi)
        $liburList = KelasLibur::whereDate('tanggal', $tanggalStr)
            ->with('kelas')
            ->get()
            ->unique('kelas_id')
            ->values();
        $kelasLiburIds = $liburList->pluck('kelas_id')->all();

        // Kelas yang sudah terisi jurnalnya pada tanggal ini
        $kelasTerisiIds = JurnalHarian::whereDate('tanggal', $tanggalStr)
            ->distinct()
            ->pluck('kelas_id')
            ->all();

        $kelasAktif = Kelas::where('status', 'aktif')->with('guru')->get();

        $belumPerGuru = []; // guru_id => ['nama' => ..., 'kelas' => [...]]
        foreach ($kelasAktif as $kelas) {
            if (in_array($kelas->id, $kelasLiburIds)) {
                continue; // dibebaskan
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

        return [
            'tanggal' => $tanggal,
            'tanggalStr' => $tanggalStr,
            'hariAktif' => $tanggal->dayOfWeek >= 1 && $tanggal->dayOfWeek <= 4,
            'totalGuru' => $kelasAktif->pluck('guru_id')->filter()->unique()->count(),
            'belumPerGuru' => $belumPerGuru,
            'jumlahBelum' => count($belumPerGuru),
            'jumlahKelasLibur' => count($kelasLiburIds),
            'kelasLibur' => $liburList->map(fn ($l) => [
                'nama' => $l->kelas?->nama ?? ('Kelas #'.$l->kelas_id),
                'keterangan' => $l->keterangan,
            ])->all(),
        ];
    }
}
