<?php

namespace App\Http\Controllers;

use App\Models\HafalanTahfidz;
use App\Models\MunaqosyahPendaftaran;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\PerpindahanKelas;
use App\Models\RekapJurnalSemester;
use App\Models\RekapMunaqosyahSemester;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Services\JurnalSiswaService;
use App\Services\RekapKelulusanService;
use Illuminate\Http\Request;

class SiswaDashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        $siswa = auth('siswa')->user();

        $semesterList = Semester::orderBy('tanggal_mulai', 'desc')->get();

        $semesterId = $request->get('semester_id');
        if ($semesterId) {
            $semester = Semester::find($semesterId);
        } else {
            // Prioritas: semester aktif → semester terbaru (berapapun statusnya)
            $semester = Semester::aktif()->first()
                ?? Semester::orderBy('tanggal_mulai', 'desc')->first();
        }

        $semesterId = $semester?->id;

        // Jurnal data — via SSOT (JurnalSiswaService):
        // 1 tanggal = 1 hari mengaji, hanya hari efektif (Senin-Kamis) dan bukan hari libur kelas.
        $jurnals = collect();
        $totalJurnal = 0;
        $bCount = 0;
        $cCount = 0;
        $kCount = 0;
        $jurnalsFiltered = collect();

        if ($semesterId && $siswa->kelas_tartil_id) {
            $rekapJurnal = JurnalSiswaService::ringkasan($siswa->id, $semester);
            $jurnalsFiltered = $rekapJurnal['jurnal'];
            $jurnals = $jurnalsFiltered->sortByDesc('tanggal')->take(30)->values();
            $totalJurnal = $rekapJurnal['total'];
            $bCount = $rekapJurnal['b'];
            $cCount = $rekapJurnal['c'];
            $kCount = $rekapJurnal['k'];
        }

        // 1 jurnal = 1 hari mengaji (1 entri = 1 kali pertemuan/hari)
        $hariMengaji = $totalJurnal;

        // R2 data
        $r2Data = null;
        if ($semesterId && $siswa->kelas_tartil_id) {
            $r2Data = RekapR2Akhir::where('semester_id', $semesterId)
                ->where('siswa_id', $siswa->id)
                ->first();
        }

        // R2 Harian — sistem poin: B=2, C=1, K=0
        // Untuk semester ditutup: pakai snapshot. Untuk semester aktif: hitung real-time.
        $r2Harian = 0;
        $snapJurnal = null;
        if ($semester?->status === 'ditutup') {
            $snapJurnal = RekapJurnalSemester::where('semester_id', $semesterId)
                ->where('siswa_id', $siswa->id)
                ->first();
            $r2Harian = $snapJurnal?->r2_harian ?? $r2Data?->r2_harian ?? 0;
        } elseif ($totalJurnal > 0) {
            // Via SSOT: poin B=2, C=1, K=0 dengan pembagi hari yang dinilai
            $r2Harian = JurnalSiswaService::r2Harian($siswa->id, $semester);
        }
        $r2Penilaian = $r2Data?->r2_penilaian ?? 0;
        // Nilai rapor (r2_akhir) murni dari Penilaian Internal — R2 Harian tidak masuk hitungan
        $r2Akhir = $r2Data?->r2_akhir ?? $r2Penilaian;

        // Munaqosyah — semester ditutup: snapshot. aktif: real-time.
        $munaqosyah = collect();
        $snapMunaqosyah = null;
        if ($semesterId && $siswa->kelas_tartil_id) {
            if ($semester?->status === 'ditutup') {
                $snapMunaqosyah = RekapMunaqosyahSemester::where('semester_id', $semesterId)
                    ->where('siswa_id', $siswa->id)
                    ->first();
            }
            if (! $snapMunaqosyah) {
                $munaqosyah = MunaqosyahPendaftaran::where('siswa_id', $siswa->id)
                    ->whereHas('munaqosyah', fn ($q) => $q->where('semester_id', $semesterId))
                    ->with('munaqosyah')
                    ->get();
            }
        }

        // Tahfidz — progress hafalan juz 1-30
        $tahfidzProgress = [];
        $tahfidzTotalJuz = 0;
        $tahfidzJuzAktif = null; // juz yang sedang dipelajari (status != hafal, terbaru)
        if ($semesterId && $siswa->kelas_tartil_id) {
            $tahfidzProgress = HafalanTahfidz::progressJuz($siswa->id, $semesterId);
            $tahfidzTotalJuz = collect($tahfidzProgress)->where('status', 'hafal')->count();
            // Cari juz aktif: setoran terbaru dengan status != hafal.
            // Kumulatif sampai akhir semester terpilih (hafalan dilanjut
            // antar semester selama siswa aktif).
            $aktifEntry = HafalanTahfidz::where('siswa_id', $siswa->id)
                ->where('status', '!=', 'hafal')
                ->when($semester?->tanggal_selesai, fn ($q) => $q->where('tanggal_hafalan', '<=', $semester->tanggal_selesai))
                ->orderBy('tanggal_hafalan', 'desc')
                ->first();
            $tahfidzJuzAktif = $aktifEntry ? ['juz' => $aktifEntry->juz, 'status' => $aktifEntry->status, 'surat' => $aktifEntry->surat?->nama_latin ?? '-'] : null;
        }

        // Bulan data + perubahan persentase
        // Menggunakan data jurnal yang sudah difilter (hari efektif saja)
        $bulanData = [];
        $prevPct = null;
        if ($semesterId && $siswa->kelas_tartil_id) {
            $start = $semester->tanggal_mulai ?? now()->startOfYear();
            $end = min($semester->tanggal_selesai ?? now(), now());
            // Iterasi dari awal bulan: bila tanggal_mulai jatuh di tengah bulan
            // (misal 13 Jul), bulan berjalan tidak akan terlewat saat hari ini
            // lebih awal dari tanggal tersebut (Sep 13 > Sep 11 → Sep hilang).
            $current = $start->copy()->startOfMonth();
            while ($current <= $end) {
                $tahun = $current->year;
                $bln = $current->month;
                $jB = $jurnalsFiltered->filter(fn ($j) => $j->tanggal->year == $tahun && $j->tanggal->month == $bln && $j->penilaian == 'B')->count();
                $jC = $jurnalsFiltered->filter(fn ($j) => $j->tanggal->year == $tahun && $j->tanggal->month == $bln && $j->penilaian == 'C')->count();
                $jK = $jurnalsFiltered->filter(fn ($j) => $j->tanggal->year == $tahun && $j->tanggal->month == $bln && $j->penilaian == 'K')->count();
                $jTotal = $jurnalsFiltered->filter(fn ($j) => $j->tanggal->year == $tahun && $j->tanggal->month == $bln)->count();
                $jDinilai = $jB + $jC + $jK;
                // Persentase berbasis poin B/C/K (B=2, C=1, K=0), pembagi hari dinilai — selaras R2 Harian
                $pct = $jDinilai > 0 ? round((($jB * 2 + $jC) / ($jDinilai * 2)) * 100) : 0;

                // Hitung keterangan perubahan vs bulan sebelumnya
                $perubahan = null;
                if ($prevPct !== null) {
                    $selisih = $pct - $prevPct;
                    $abs = abs($selisih);
                    if ($abs <= 3) {
                        $perubahan = $selisih > 0 ? 'Stabil Meningkat' : ($selisih < 0 ? 'Stabil Menurun' : 'Stabil');
                    } elseif ($selisih > 3) {
                        $perubahan = 'Meningkat';
                    } elseif ($selisih < -3) {
                        $perubahan = 'Menurun';
                    }
                }

                $bulanData[] = [
                    'label' => $current->format('M Y'),
                    'pct' => $pct,
                    'b' => $jB,
                    'c' => $jC,
                    'total' => $jTotal,
                    'perubahan' => $perubahan,
                    'selisih' => $prevPct !== null ? $pct - $prevPct : null,
                ];
                $prevPct = $pct;
                $current->addMonth();
            }
        }

        // Hafalan yang menunggu konfirmasi orang tua (untuk popup saat login)
        $hafalanBelumDikonfirmasi = collect();
        if ($siswa->kelas_tartil_id) {
            $hafalanBelumDikonfirmasi = HafalanTahfidz::where('siswa_id', $siswa->id)
                ->whereNull('dikonfirmasi_orang_tua_at')
                ->with(['surat', 'guru'])
                ->orderBy('tanggal_hafalan', 'desc')
                ->get();
        }

        return view('siswa.dashboard', compact(
            'siswa', 'semester', 'semesterList',
            'jurnals', 'totalJurnal', 'hariMengaji', 'bCount', 'cCount', 'kCount',
            'r2Harian', 'r2Penilaian', 'r2Akhir',
            'munaqosyah', 'bulanData',
            'tahfidzProgress', 'tahfidzTotalJuz', 'tahfidzJuzAktif',
            'hafalanBelumDikonfirmasi'
        ));
    }

    public function nilai(Request $request)
    {
        $siswa = auth('siswa')->user();

        $semesters = Semester::orderBy('tanggal_mulai', 'desc')->get();

        $raporList = [];
        foreach ($semesters as $sem) {
            $berjalan = $sem->is_aktif && $sem->status !== 'ditutup';

            if ($berjalan) {
                // Semester berjalan: nilai live dari Penilaian Internal (belum
                // terkunci); rapor tetap murni rata-rata indikator.
                $penilaian = PenilaianRaporInternal::where('semester_id', $sem->id)
                    ->where('status', 'aktif')
                    ->first();
                if (! $penilaian) {
                    continue;
                }

                $rata = PenilaianRaporNilai::where('penilaian_id', $penilaian->id)
                    ->where('siswa_id', $siswa->id)
                    ->whereNotNull('nilai')
                    ->avg('nilai');
                $r2P = $rata !== null ? (int) round($rata) : null;
                $r2H = JurnalSiswaService::r2Harian($siswa->id, $sem);
                $r2A = $r2P;
                $lulus = $r2A !== null ? ($r2A >= RekapKelulusanService::kkm($sem)) : null;
            } else {
                // Semester ditutup: HANYA dari rekap_r2_akhirs (data terkunci
                // saat tutup semester) — tidak ada perhitungan ulang.
                $rekap = RekapR2Akhir::where('semester_id', $sem->id)
                    ->where('siswa_id', $siswa->id)
                    ->first();
                if (! $rekap) {
                    continue;
                }
                $r2H = $rekap->r2_harian;
                $r2P = $rekap->r2_penilaian;
                $r2A = $rekap->r2_akhir;
                // Kelulusan dari snapshot terkunci; fallback hitung dari r2_akhir
                // untuk baris lama yang belum di-backfill is_lulus.
                $lulus = $rekap->is_lulus ?? ($r2A !== null ? ($r2A >= RekapKelulusanService::kkm($sem)) : null);
            }

            // Predikat resmi (sama dengan rapor PDF) + kelulusan KKM semester
            $raporList[] = [
                'semester' => $sem,
                'r2_harian' => $r2H,
                'r2_penilaian' => $r2P,
                'r2_akhir' => $r2A,
                'predikat' => PenilaianRaporNilai::predikat($r2A),
                'lulus' => $lulus,
                'kkm' => RekapKelulusanService::kkm($sem),
                'berjalan' => $berjalan,
            ];
        }

        return view('siswa.nilai', compact('raporList'));
    }

    public function perpindahan()
    {
        $siswa = auth('siswa')->user();
        $perpindahans = PerpindahanKelas::where('siswa_id', $siswa->id)
            ->with(['kelasLama', 'kelasBaru', 'semester'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('siswa.perpindahan', compact('perpindahans'));
    }

    /**
     * Halaman detail hafalan untuk siswa.
     */
    public function hafalan()
    {
        $siswa = auth('siswa')->user();
        $semester = Semester::aktif()->first();

        $progressJuz = HafalanTahfidz::progressJuz($siswa->id, $semester?->id);
        $totalJuzHafal = collect($progressJuz)->where('status', 'hafal')->count();
        $juzDistinct = collect($progressJuz)->where('status', 'hafal')->pluck('juz');

        $hafalanList = HafalanTahfidz::where('siswa_id', $siswa->id)
            ->with(['surat', 'guru'])
            ->orderBy('tanggal_hafalan', 'desc')
            ->get();

        $hafalanBelumDikonfirmasi = $hafalanList->whereNull('dikonfirmasi_orang_tua_at')->values();

        $suratHafalList = $hafalanList
            ->where('status', 'hafal')
            ->whereNotNull('surat_id')
            ->groupBy('surat_id')
            ->map(fn ($items) => $items->first())
            ->filter(fn ($sh) => HafalanTahfidz::persentaseSurah($siswa->id, $sh->surat_id) >= 100)
            ->values();

        $juzAktif = HafalanTahfidz::where('siswa_id', $siswa->id)
            ->where('semester_id', $semester?->id)
            ->where('status', '!=', 'hafal')
            ->orderBy('tanggal_hafalan', 'desc')
            ->first();

        return view('siswa.hafalan', compact(
            'siswa', 'semester', 'progressJuz', 'totalJuzHafal',
            'juzDistinct', 'hafalanList', 'juzAktif', 'hafalanBelumDikonfirmasi', 'suratHafalList'
        ));
    }

    /**
     * Konfirmasi setoran hafalan oleh orang tua (bulk).
     */
    public function konfirmasiHafalan(Request $request)
    {
        $siswa = auth('siswa')->user();

        $validated = $request->validate([
            'hafalan_ids' => 'required|array|min:1',
            'hafalan_ids.*' => 'integer|exists:hafalan_tahfidzs,id',
            'redirect' => 'nullable|in:dashboard,hafalan',
        ]);

        $updated = HafalanTahfidz::where('siswa_id', $siswa->id)
            ->whereNull('dikonfirmasi_orang_tua_at')
            ->whereIn('id', $validated['hafalan_ids'])
            ->update(['dikonfirmasi_orang_tua_at' => now()]);

        $redirectRoute = $validated['redirect'] === 'hafalan'
            ? 'siswa.hafalan'
            : 'siswa.dashboard';

        return redirect()->route($redirectRoute)
            ->with('success', "{$updated} setoran hafalan berhasil dikonfirmasi.");
    }

    /**
     * Tampilkan form edit nomor HP untuk siswa.
     */
    public function editNoHp()
    {
        $siswa = auth('siswa')->user();

        return view('siswa.edit-no-hp', compact('siswa'));
    }

    /**
     * Simpan perubahan nomor HP siswa.
     */
    public function updateNoHp(Request $request)
    {
        $siswa = auth('siswa')->user();

        $validated = $request->validate([
            'no_hp' => 'required|string|max:15',
        ]);

        $siswa->update($validated);

        return redirect()->route('siswa.no-hp.edit')
            ->with('success', 'Nomor HP berhasil diperbarui.');
    }
}
