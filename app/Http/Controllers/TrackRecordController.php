<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\KenaikanKelasReguler;
use App\Models\PerpindahanKelas;
use App\Models\RiwayatMutasi;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Services\JurnalSiswaService;
use Illuminate\Http\Request;

class TrackRecordController extends Controller
{
    // ==================== ADMIN ====================
    public function adminIndex(Request $request)
    {
        $kelasList = Kelas::where('status', 'aktif')->orderBy('nama')->get();
        $kelasId = $request->get('kelas_id');
        $kelasAktif = $kelasId ? Kelas::find($kelasId) : null;

        $siswaList = collect();
        if ($kelasAktif) {
            $siswaList = Siswa::where('kelas_tartil_id', $kelasId)
                ->where('status', 'aktif')
                ->with('kelasReguler')
                ->orderBy('nama')
                ->get();
        }

        return view('track-record.index', [
            'kelasList' => $kelasList,
            'kelasId' => $kelasId,
            'kelasAktif' => $kelasAktif,
            'siswaList' => $siswaList,
            'role' => 'admin',
        ]);
    }

    // ==================== GURU ====================
    public function guruIndex(Request $request)
    {
        $guru = auth()->user()?->guru;
        if (! $guru) {
            return back()->with('error', 'Data guru tidak ditemukan.');
        }

        // Hanya kelas yang diajar guru ini
        $kelasList = Kelas::where('status', 'aktif')->where('guru_id', $guru->id)->orderBy('nama')->get();
        $kelasId = $request->get('kelas_id');
        $kelasAktif = $kelasId ? Kelas::where('id', $kelasId)->where('guru_id', $guru->id)->first() : null;

        $siswaList = collect();
        if ($kelasAktif) {
            $siswaList = Siswa::where('kelas_tartil_id', $kelasId)
                ->where('status', 'aktif')
                ->with('kelasReguler')
                ->orderBy('nama')
                ->get();
        }

        return view('track-record.index', [
            'kelasList' => $kelasList,
            'kelasId' => $kelasId,
            'kelasAktif' => $kelasAktif,
            'siswaList' => $siswaList,
            'role' => 'guru',
        ]);
    }

    // ==================== SISWA ====================
    public function siswaIndex()
    {
        $siswa = auth()->guard('siswa')->user();
        if (! $siswa) {
            return redirect()->route('siswa.login');
        }

        return redirect()->route('siswa.track-record.detail', ['siswa' => $siswa->id]);
    }

    // ==================== DETAIL (Semua Role) ====================
    public function detail(Siswa $siswa)
    {
        // Cek akses
        $role = 'admin';
        if (auth()->guard('siswa')->check()) {
            $role = 'siswa';
            // Siswa hanya bisa lihat dirinya sendiri
            if (auth()->guard('siswa')->user()->id !== $siswa->id) {
                return redirect()->route('siswa.track-record')->with('error', 'Anda tidak dapat mengakses data siswa lain.');
            }
        } elseif (auth()->guard('web')->check() && auth()->user()->guru) {
            $role = 'guru';
            // Guru hanya bisa lihat siswa di kelasnya
            $guru = auth()->user()->guru;
            $kelasIds = Kelas::where('guru_id', $guru->id)->pluck('id')->toArray();
            if (! in_array($siswa->kelas_tartil_id, $kelasIds)) {
                return back()->with('error', 'Siswa ini tidak berada di kelas yang Anda ajar.');
            }
        }

        // Perpindahan kelas tartil yang sudah disetujui (urut tanggal naik untuk timeline)
        $perpindahans = PerpindahanKelas::where('siswa_id', $siswa->id)
            ->where('jenis', 'tartil')
            ->where('status', 'disetujui')
            ->with('semester', 'kelasLama', 'kelasBaru')
            ->orderBy('created_at', 'asc')
            ->get();

        // ── Timeline kelas tartil berdasarkan TANGGAL AKSI perpindahan ──
        // (bukan tanggal aktivasi semester/TA). Kelas awal = kelas_lama dari
        // perpindahan pertama, atau kelas saat ini bila belum ada perpindahan.
        $kelasAwal = $perpindahans->first()?->kelasLama?->nama ?? $siswa->kelasTartil?->nama;
        $kelasTartilPada = function ($tanggal) use ($perpindahans, $kelasAwal) {
            $kelas = $kelasAwal;
            foreach ($perpindahans as $p) {
                if ($p->created_at->gt($tanggal)) {
                    break;
                }
                $kelas = $p->kelasBaru?->nama ?? $kelas;
            }

            return $kelas;
        };

        // Rekap jurnal per semester — via SSOT (JurnalSiswaService):
        // 1 tanggal = 1 hari, hanya hari efektif & non-libur.
        // Konsisten untuk semester aktif maupun yang sudah ditutup
        // karena jurnal_harians tidak pernah dihapus saat tutup semester/TA.
        $rekapPerSemester = [];
        $semesters = Semester::orderBy('tanggal_mulai', 'desc')->get();
        foreach ($semesters as $semester) {
            $ringkasan = JurnalSiswaService::ringkasan($siswa->id, $semester);
            if ($ringkasan['total'] > 0) {
                $totalB = $ringkasan['b'];
                $totalC = $ringkasan['c'];
                $totalK = $ringkasan['k'];
                $totalNilai = $ringkasan['dinilai'];
                // Persentase via SSOT (poin B=2, C=1, K=0; pembagi hari dinilai)
                // agar konsisten dengan dashboard siswa dan R2 Harian
                $rataRata = JurnalSiswaService::r2Harian($siswa->id, $semester);

                // Atribusi kelas pada semester ini: tartil dari timeline aksi
                // perpindahan; reguler dari snapshot semester (rekaman per semester).
                $snap = SemesterSiswa::where('semester_id', $semester->id)
                    ->where('siswa_id', $siswa->id)
                    ->first();

                $rekapPerSemester[] = [
                    'semester' => $semester,
                    'bulan_count' => $ringkasan['jurnal']
                        ->map(fn ($j) => $j->tanggal->format('Ym'))
                        ->unique()
                        ->count(),
                    'total_hadir' => $totalNilai,
                    'count_b' => $totalB,
                    'count_c' => $totalC,
                    'count_k' => $totalK,
                    'rata_rata' => $rataRata,
                    'kelas_tartil' => $kelasTartilPada($semester->tanggal_mulai),
                    'kelas_reguler' => $snap?->kelasReguler?->nama ?? $siswa->kelasReguler?->nama ?? '-',
                ];
            }
        }

        // ── Riwayat kelas terpadu (tartil + reguler + kenaikan), tanggal AKSI ──
        $riwayatKelas = [];
        foreach ($perpindahans as $p) {
            $riwayatKelas[] = [
                'tanggal' => $p->approved_at ?? $p->created_at,
                'jenis' => 'Tartil',
                'kelas_lama' => $p->kelasLama?->nama ?? '-',
                'kelas_baru' => $p->kelasBaru?->nama ?? '-',
                'semester' => $p->semester?->nama ?? '-',
                'alasan' => $p->alasan ?? '-',
            ];
        }
        foreach (KenaikanKelasReguler::where('siswa_id', $siswa->id)
            ->with(['kelasLama', 'kelasBaru', 'semester'])->get() as $kn) {
            $riwayatKelas[] = [
                'tanggal' => $kn->approved_at ?? $kn->created_at,
                'jenis' => 'Kenaikan',
                'kelas_lama' => $kn->kelasLama?->nama ?? '-',
                'kelas_baru' => $kn->kelasBaru?->nama ?? '-',
                'semester' => $kn->semester?->nama ?? ($kn->tahun_ajaran ?? '-'),
                'alasan' => $kn->keterangan ?? ($kn->kategori ?? '-'),
            ];
        }
        foreach (RiwayatMutasi::where('mutasi_type', Siswa::class)
            ->where('mutasi_id', $siswa->id)
            ->where('jenis', 'pindah_kelas_reguler')
            ->get() as $m) {
            $riwayatKelas[] = [
                'tanggal' => $m->tanggal_mutasi ?? $m->created_at,
                'jenis' => 'Reguler',
                'kelas_lama' => null,
                'kelas_baru' => null,
                'semester' => '-',
                'alasan' => $m->keterangan ?? '-',
            ];
        }
        usort($riwayatKelas, fn ($a, $b) => $b['tanggal'] <=> $a['tanggal']);

        return view('track-record.detail', [
            'siswa' => $siswa,
            'riwayatKelas' => $riwayatKelas,
            'rekapPerSemester' => $rekapPerSemester,
            'role' => $role,
        ]);
    }
}
