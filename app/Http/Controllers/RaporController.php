<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\KopSuratRapor;
use App\Models\PenilaianRaporNilai;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\Siswa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class RaporController extends Controller
{
    /**
     * Ambil data rapor siswa dari data yang DI-LOCK (rekap_r2_akhirs).
     * TIDAK ADA perhitungan ulang. TIDAK ADA fallback.
     * Jika guru tidak mengisi → nilai 0.
     */
    private function ambilDataRapor($siswa, $kelasId, $semesterId)
    {
        $rekap = RekapR2Akhir::where('siswa_id', $siswa->id)
            ->where('semester_id', $semesterId)
            ->where('kelas_id', $kelasId)
            ->first();

        if ($rekap) {
            return [
                'siswa' => $siswa,
                'r2_harian' => $rekap->r2_harian ?? 0,
                'r2_penilaian' => $rekap->r2_penilaian ?? 0,
                'r2_akhir' => $rekap->r2_akhir ?? 0,
                'jumlah_indikator' => $rekap->jumlah_indikator ?? 0,
                'jumlah_terisi' => $rekap->jumlah_terisi ?? 0,
                'predikat' => $this->predikatR2($rekap->r2_akhir ?? 0),
                'semester_id' => $semesterId,
            ];
        }

        // Jika tidak ada rekap → semua nilai 0 (guru tidak mengisi / tidak dihitung)
        return [
            'siswa' => $siswa,
            'r2_harian' => 0,
            'r2_penilaian' => 0,
            'r2_akhir' => 0,
            'jumlah_indikator' => 0,
            'jumlah_terisi' => 0,
            'predikat' => $this->predikatR2(0),
            'semester_id' => $semesterId,
        ];
    }

    private function predikatR2($nilai)
    {
        // Skala predikat seragam dengan rapor PDF internal
        return PenilaianRaporNilai::predikat($nilai);
    }

    /**
     * Cetak rapor untuk siswa yang sedang login (guard: siswa).
     * Hanya semester yang sudah DITUTUP.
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

        $kelas = Kelas::with('guru')->find($siswa->kelas_tartil_id);
        if (! $kelas) {
            return redirect()->route('siswa.nilai')->with('error', 'Data kelas tartil tidak ditemukan.');
        }

        $rapor = $this->ambilDataRapor($siswa, $siswa->kelas_tartil_id, $semester->id);
        $kop = KopSuratRapor::untukSemester($semester->id);

        $pdf = Pdf::loadView('pdf.rapor-siswa', compact('siswa', 'kelas', 'semester', 'rapor', 'kop'))
            ->setPaper('A4', 'portrait');
        // tahun_ajaran mengandung "/" (mis. 2026/2027) — dilarang dalam nama
        // file Content-Disposition; ganti agar tidak 500 saat stream.
        $taSafe = str_replace('/', '-', $semester->tahun_ajaran);
        $filename = "Rapor_{$siswa->nis}_{$taSafe}_{$semester->jenis}.pdf";

        return $pdf->stream($filename);
    }
}
