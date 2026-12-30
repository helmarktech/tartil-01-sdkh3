<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RekapRiwayatSemester extends Model
{
    protected $table = 'rekap_riwayat_semesters';

    protected $fillable = [
        'semester_id', 'siswa_id',
        'kelas_tartil_id', 'kelas_reguler_id',
        'jumlah_pindah_tartil', 'jumlah_pindah_reguler', 'kenaikan_reguler',
        'detail_perpindahan', 'detail_kenaikan',
        'locked_at',
    ];

    protected $casts = [
        'detail_perpindahan' => 'array',
        'detail_kenaikan' => 'array',
        'locked_at' => 'datetime',
    ];

    public function semester()
    {
        return $this->belongsTo(Semester::class);
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }

    public function kelasTartil()
    {
        return $this->belongsTo(Kelas::class, 'kelas_tartil_id');
    }

    public function kelasReguler()
    {
        return $this->belongsTo(KelasReguler::class, 'kelas_reguler_id');
    }

    /**
     * Snapshot riwayat perubahan kelas untuk 1 siswa di 1 semester.
     *
     * Sumber kebenaran per jenis perpindahan (mengikuti TANGGAL AKSI):
     * - Tartil  : perpindahan_kelas (jenis tartil, status disetujui)
     * - Reguler : riwayat_mutasis (jenis pindah_kelas_reguler, admin edit kelas)
     * - Kenaikan: kenaikan_kelas_regulers (otomatis saat pembuatan TA baru)
     */
    public static function snapshot(Siswa $siswa, Semester $semester): self
    {
        // Kelas akhir semester dari semester_siswa (historical)
        $semSiswa = SemesterSiswa::where('semester_id', $semester->id)
            ->where('siswa_id', $siswa->id)
            ->first();

        $kelasTartilId = $semSiswa?->kelas_id ?? $siswa->kelas_tartil_id;
        $kelasRegulerId = $semSiswa?->kelas_reguler_id ?? $siswa->kelas_reguler_id;

        $mulai = $semester->tanggal_mulai->copy()->startOfDay();
        $selesai = $semester->tanggal_selesai->copy()->endOfDay();

        // ── Perpindahan tartil yang disetujui pada semester ini ──
        // Atribusi mengikuti TANGGAL AKSI (approved_at); created_at hanya
        // fallback untuk data lama yang belum punya approved_at.
        $perpindahanList = PerpindahanKelas::where('siswa_id', $siswa->id)
            ->where('jenis', 'tartil')
            ->where('status', 'disetujui')
            ->where(function ($q) use ($mulai, $selesai) {
                $q->whereBetween('approved_at', [$mulai, $selesai])
                    ->orWhere(function ($q2) use ($mulai, $selesai) {
                        $q2->whereNull('approved_at')
                            ->whereBetween('created_at', [$mulai, $selesai]);
                    });
            })
            ->with(['kelasLama', 'kelasBaru'])
            ->get();

        // ── Perpindahan reguler di tengah semester (admin edit kelas) ──
        $mutasiReguler = RiwayatMutasi::where('mutasi_type', Siswa::class)
            ->where('mutasi_id', $siswa->id)
            ->where('jenis', 'pindah_kelas_reguler')
            ->whereBetween('tanggal_mutasi', [$mulai, $selesai])
            ->get();

        $detailPindah = collect();
        foreach ($perpindahanList as $p) {
            $detailPindah->push([
                'jenis' => 'tartil',
                'dari_kelas' => $p->kelasLama?->nama ?? '-',
                'ke_kelas' => $p->kelasBaru?->nama ?? '-',
                'tanggal' => ($p->approved_at ?? $p->created_at)->format('Y-m-d'),
                'status' => $p->status,
                'keterangan' => $p->alasan,
            ]);
        }
        foreach ($mutasiReguler as $m) {
            $detailPindah->push([
                'jenis' => 'reguler',
                'dari_kelas' => '-',
                'ke_kelas' => '-',
                'tanggal' => ($m->tanggal_mutasi ?? $m->created_at)->format('Y-m-d'),
                'status' => 'disetujui',
                'keterangan' => $m->keterangan,
            ]);
        }
        $detailPindah = $detailPindah->sortBy('tanggal')->values()->toArray();

        // ── Kenaikan kelas reguler (otomatis saat pembuatan TA baru) ──
        // semester_id pada record kenaikan adalah atribusi otoritatif
        // (menunjuk semester tujuan roster), jadi tidak perlu tebakan tanggal.
        $kenaikan = KenaikanKelasReguler::where('siswa_id', $siswa->id)
            ->where('semester_id', $semester->id)
            ->with(['kelasLama', 'kelasBaru'])
            ->orderByDesc('id')
            ->first();

        $detailKenaikan = null;
        if ($kenaikan) {
            $detailKenaikan = [
                'dari_reguler' => $kenaikan->kelasLama?->nama ?? '-',
                'ke_reguler' => $kenaikan->kelasBaru?->nama ?? '-',
                'tanggal' => ($kenaikan->approved_at ?? $kenaikan->created_at)->format('Y-m-d'),
                'status' => $kenaikan->kategori,
            ];
        }

        return static::updateOrCreate(
            ['semester_id' => $semester->id, 'siswa_id' => $siswa->id],
            [
                'kelas_tartil_id' => $kelasTartilId,
                'kelas_reguler_id' => $kelasRegulerId,
                'jumlah_pindah_tartil' => $perpindahanList->count(),
                'jumlah_pindah_reguler' => $mutasiReguler->count(),
                'kenaikan_reguler' => $kenaikan ? 1 : 0,
                'detail_perpindahan' => $detailPindah,
                'detail_kenaikan' => $detailKenaikan,
                'locked_at' => now(),
            ]
        );
    }
}
