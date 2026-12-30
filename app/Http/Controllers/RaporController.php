<?php

namespace App\Http\Controllers;

use App\Models\HafalanTahfidz;
use App\Models\IndikatorPenilaian;
use App\Models\Kelas;
use App\Models\KopSuratRapor;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\Siswa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class RaporController extends Controller
{
    /**
     * Cetak rapor untuk siswa yang sedang login (guard: siswa).
     * Hanya semester yang sudah DITUTUP.
     *
     * Template SAMA dengan rapor admin (pdf.rapor-tartil); nilai total
     * diambil dari snapshot terkunci (rekap_r2_akhirs), rincian per
     * indikator dari penilaian internal semester tersebut.
     */
    public function pdfRaporSiswaSendiri(Request $request)
    {
        $siswa = auth('siswa')->user();

        if (! $siswa || ! $siswa->kelas_tartil_id) {
            return redirect()->route('siswa.dashboard')->with('error', 'Anda belum terdaftar di kelas tartil.');
        }

        $semesterId = $request->get('semester_id');
        if (! $semesterId) {
            return redirect()->route('siswa.nilai')->with('error', 'Pilih semester terlebih dahulu.');
        }

        $semester = Semester::find($semesterId);
        if (! $semester) {
            return redirect()->route('siswa.nilai')->with('error', 'Semester tidak ditemukan.');
        }

        // Rapor hanya untuk semester yang sudah DITUTUP admin
        if ($semester->status !== 'ditutup') {
            return redirect()->route('siswa.nilai')
                ->with('error', 'Rapor hanya tersedia setelah semester ditutup oleh admin.');
        }

        // Kelas siswa PADA SEMESTER TERSEBUT: dari snapshot R2 (kelas tempat
        // nilai di-lock), fallback ke kelas saat ini.
        $rekapR2 = RekapR2Akhir::where('siswa_id', $siswa->id)
            ->where('semester_id', $semester->id)
            ->orderByDesc('id')
            ->first();

        $kelas = Kelas::with('guru')->find($rekapR2?->kelas_id ?? $siswa->kelas_tartil_id);
        if (! $kelas) {
            return redirect()->route('siswa.nilai')->with('error', 'Data kelas tartil tidak ditemukan.');
        }

        // Penilaian semester ini (status apa pun — semester ditutup = 'selesai')
        $penilaian = PenilaianRaporInternal::where('semester_id', $semester->id)
            ->orderByDesc('id')
            ->first();
        if (! $penilaian) {
            return redirect()->route('siswa.nilai')->with('error', 'Data penilaian semester ini tidak ditemukan.');
        }

        $rekap = $this->bangunRekapSnapshot($siswa, $kelas, $semester, $penilaian, $rekapR2);
        $kop = KopSuratRapor::untukSemester($semester->id);

        $pdf = Pdf::loadView('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))
            ->setPaper('A4', 'portrait');
        // tahun_ajaran mengandung "/" (mis. 2026/2027) — dilarang dalam nama
        // file Content-Disposition; ganti agar tidak 500 saat stream.
        $taSafe = str_replace('/', '-', $semester->tahun_ajaran);
        $filename = "Rapor_{$siswa->nis}_{$taSafe}_{$semester->jenis}.pdf";

        return $pdf->stream($filename);
    }

    /**
     * Bangun struktur rekap yang sama dengan rapor admin (template
     * pdf.rapor-tartil): nilai total dari SNAPSHOT TERKUNCI
     * (rekap_r2_akhirs), rincian per indikator dari penilaian internal.
     */
    private function bangunRekapSnapshot(
        Siswa $siswa,
        Kelas $kelas,
        Semester $semester,
        PenilaianRaporInternal $penilaian,
        ?RekapR2Akhir $rekapR2,
    ): array {
        $indikators = IndikatorPenilaian::byJenis($kelas->jenis);
        $nilaiRows = PenilaianRaporNilai::where('penilaian_id', $penilaian->id)
            ->where('siswa_id', $siswa->id)
            ->whereIn('indikator_penilaian_id', $indikators->pluck('id'))
            ->whereNotNull('nilai')
            ->pluck('nilai', 'indikator_penilaian_id');

        $nilaiPerIndikator = [];
        foreach ($indikators as $ind) {
            $nilaiPerIndikator[$ind->id] = [
                'nama' => $ind->nama_indikator,
                'nilai' => $nilaiRows[$ind->id] ?? null,
            ];
        }

        $rekap = [
            'nilai_per_indikator' => $nilaiPerIndikator,
            'r2_penilaian' => $rekapR2?->r2_penilaian ?? 0,
            'r2_harian' => $rekapR2?->r2_harian ?? 0,
            'r2_akhir' => $rekapR2?->r2_akhir ?? 0,
            'jumlah_indikator' => $rekapR2?->jumlah_indikator ?? $indikators->count(),
            'jumlah_terisi' => $rekapR2?->jumlah_terisi ?? 0,
            'is_mutasi' => $rekapR2?->is_mutasi ?? $siswa->isMutasi,
            'tanggal_masuk_kelas_tartil' => $siswa->tanggal_masuk_kelas_tartil,
        ];

        // Sama seperti lampirkanCapaianHafalan pada rapor admin
        $rekap['capaian_hafalan'] = $kelas->tampil_capaian_hafalan
            ? HafalanTahfidz::capaianHafalPerJuzSemester($siswa->id, $semester)
            : null;

        return $rekap;
    }
}
