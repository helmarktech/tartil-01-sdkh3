<?php

namespace App\Http\Controllers;

use App\Exports\SimpleTableExport;
use App\Models\Guru;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasLibur;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ProgressJurnalController extends Controller
{
    // ═══════════════════════════════════════════════════
    // PROGRESS JURNAL — 4 step: TA → Semester → Guru → Kelas
    // ═══════════════════════════════════════════════════
    public function progressJurnal(Request $request)
    {
        $step = $request->get('step', 'ta');
        $ta = $request->get('ta');
        $semesterId = $request->get('semester_id');
        $guruId = $request->get('guru_id');
        $kelasId = $request->get('kelas_id');

        // Safety: jika step 'guru'/'kelas' tapi semester_id tidak ada, redirect ke pilih semester
        if (($step === 'guru' || $step === 'kelas') && ! $semesterId && $ta) {
            return redirect()->route('admin.progress.jurnal', ['step' => 'semester', 'ta' => $ta]);
        }

        // Step 1: Pilih Tahun Ajaran
        if ($step === 'ta' || ! $ta) {
            $tahunAjarans = TahunAjaran::orderBy('nama', 'desc')->get();

            return view('admin.progress.jurnal', compact('step', 'tahunAjarans'));
        }

        // Step 2: Pilih Semester
        if ($step === 'semester' || ($ta && ! $semesterId)) {
            $semesters = Semester::where('tahun_ajaran', $ta)
                ->orderBy('tanggal_mulai')
                ->get();

            return view('admin.progress.jurnal', compact('step', 'ta', 'semesters'));
        }

        // Step 3: Pilih Guru
        if ($step === 'guru' || ($semesterId && ! $guruId && $step !== 'kelas')) {
            // Tampilkan semua kelas aktif beserta guru pengampunya untuk semester ini,
            // bukan hanya kelas yang sudah punya jurnal/siswa. Ini memastikan kelas baru
            // atau kelas yang belum mengisi jurnal tetap muncul di monitoring.
            $gurus = Guru::whereHas('kelas', fn ($q) => $q->where('status', 'aktif'))
                ->with(['kelas' => fn ($q) => $q->where('status', 'aktif')->orderBy('nama')])
                ->get();

            // Hitung progress jurnal: distinct tanggal / target hari efektif
            foreach ($gurus as $guru) {
                foreach ($guru->kelas as $kelas) {
                    $kelas->progressJurnal = $this->hitungProgressJurnal($kelas->id, [$semesterId]);
                }
            }

            $semester = Semester::find($semesterId);

            return view('admin.progress.jurnal', compact('step', 'ta', 'semesterId', 'semester', 'gurus'));
        }

        // Step 4: Detail per Kelas
        if ($step === 'kelas' && $kelasId) {
            $data = $this->buildDetailKelasJurnal((int) $semesterId, (int) $kelasId);

            return view('admin.progress.jurnal', [
                'step' => $step, 'ta' => $ta, 'semesterId' => $semesterId, 'guruId' => $guruId,
                'semester' => $data['semester'], 'kelas' => $data['kelas'],
                'detailSiswa' => $data['detailSiswa'], 'progressKelas' => $data['progressKelas'],
            ]);
        }

        return redirect()->route('admin.progress.jurnal');
    }

    /**
     * Bangun detail progress jurnal per siswa untuk satu kelas+semester.
     * Dipakai oleh progressJurnal (tampilan) dan progressJurnalExport (Excel).
     */
    private function buildDetailKelasJurnal(int $semesterId, int $kelasId): array
    {
        $semester = Semester::find($semesterId);
        $kelas = Kelas::with('guru')->findOrFail($kelasId);

        // Roster: anggota aktif kelas saat ini + siswa yang punya jurnal di kelas+semester ini.
        // Snapshot semester_siswa TIDAK dipakai: snapshot tidak ikut ter-update saat
        // perpindahan/penempatan sehingga menampilkan siswa "hantu" yang sudah pindah
        // (0 entry, menurunkan persentase kelas). Siswa yang sudah pindah keluar tetap
        // muncul lewat riwayat jurnal mereka.
        $siswaIdsAktif = Siswa::where('kelas_tartil_id', $kelasId)
            ->where('status', 'aktif')
            ->pluck('id')
            ->toArray();

        $siswaIdsJurnal = JurnalHarian::where('kelas_id', $kelasId)
            ->where('semester_id', $semesterId)
            ->distinct('siswa_id')
            ->pluck('siswa_id')
            ->toArray();

        $siswaIds = array_unique(array_merge($siswaIdsAktif, $siswaIdsJurnal));
        $siswas = Siswa::whereIn('id', $siswaIds)
            ->orderBy('nama')
            ->get();

        // Hitung progress kelas DULU (diperlukan untuk perhitungan persentase siswa reguler)
        $progressKelas = $this->hitungProgressJurnal($kelasId, [$semesterId]);

        // Detail jurnal per siswa (dengan penyesuaian siswa mutasi)
        $detailSiswa = [];

        $semesterMulai = $semester->tanggal_mulai ?? $semester->tahunAjaran?->tanggal_mulai ?? now()->startOfYear();
        $awalHitung = $kelas->getAwalHitungHari($semesterMulai);
        $endDate = min(Carbon::parse($semester->tanggal_selesai ?? now()), now());
        $hariLiburList = $kelas->liburs()
            ->whereBetween('tanggal', [$awalHitung, $endDate])
            ->pluck('tanggal')
            ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
            ->toArray();

        // Daftar tanggal pertemuan kelas = unik tanggal aktif/non-libur yang sudah ada jurnal.
        // Dipakai sebagai penyebut persentase (per siswa: hanya pertemuan sejak dia masuk).
        $tanggalKelas = JurnalHarian::where('kelas_id', $kelasId)
            ->where('semester_id', $semesterId)
            ->distinct('tanggal')
            ->pluck('tanggal')
            ->filter(function ($t) use ($awalHitung, $endDate, $hariLiburList) {
                $tgl = Carbon::parse($t);

                return $tgl->between($awalHitung, $endDate)
                    && $this->isHariAktif($tgl)
                    && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
            })
            ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
            ->values();
        $totalHariKelas = $tanggalKelas->count();

        foreach ($siswas as $siswa) {
            $jurnalRows = JurnalHarian::where('siswa_id', $siswa->id)
                ->where('semester_id', $semesterId)
                ->where('kelas_id', $kelasId)
                ->get()
                ->filter(function ($j) use ($awalHitung, $endDate, $hariLiburList) {
                    $tgl = Carbon::parse($j->tanggal);

                    return $tgl->between($awalHitung, $endDate)
                        && $this->isHariAktif($tgl)
                        && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
                });

            $countB = $jurnalRows->where('penilaian', 'B')->count();
            $countC = $jurnalRows->where('penilaian', 'C')->count();
            $countK = $jurnalRows->where('penilaian', 'K')->count();
            $hadirDinilai = $countB + $countC + $countK;

            // Total pertemuan yang ditampilkan sama untuk semua siswa (total pertemuan kelas)
            $totalHari = $totalHariKelas;

            // Penyesuaian penyebut untuk siswa mutasi: hanya pertemuan yang digelar
            // kelas SEJAK tanggal masuknya — bukan hari kerja sejak tanggal masuk
            // (rumus lama bisa melebihi total pertemuan kelas bila siswa "masuk"
            // sebelum kelas dibuat, sehingga persentase terkunci rendah).
            $targetDinamis = null;
            if ($siswa->isMutasi && $siswa->tanggal_masuk_kelas_tartil) {
                $masukStr = Carbon::parse($siswa->tanggal_masuk_kelas_tartil)->format('Y-m-d');
                $targetDinamis = $tanggalKelas->filter(fn ($t) => $t >= $masukStr)->count();
            }

            $penyebut = $targetDinamis !== null ? max(1, $targetDinamis) : $totalHariKelas;
            $persenSiswa = $penyebut > 0
                ? min(100, round(($hadirDinilai / $penyebut) * 100))
                : 0;

            $detailSiswa[] = [
                'siswa' => $siswa,
                'total' => $totalHari,
                'B' => $countB,
                'C' => $countC,
                'K' => $countK,
                'is_mutasi' => $siswa->isMutasi,
                'tanggal_masuk' => $siswa->tanggal_masuk_kelas_tartil,
                'target_dinamis' => $targetDinamis,
                'persen_siswa' => $persenSiswa,
            ];
        }

        return [
            'semester' => $semester,
            'kelas' => $kelas,
            'detailSiswa' => $detailSiswa,
            'progressKelas' => $progressKelas,
        ];
    }

    // ═══════════════════════════════════════════════════
    // PROGRESS ABSENSI — 4 step: TA → Semester → Guru → Kelas
    // ═══════════════════════════════════════════════════
    public function progressAbsensi(Request $request)
    {
        $step = $request->get('step', 'ta');
        $ta = $request->get('ta');
        $semesterId = $request->get('semester_id');
        $guruId = $request->get('guru_id');
        $kelasId = $request->get('kelas_id');

        // Safety: jika step 'guru'/'kelas' tapi semester_id tidak ada, redirect ke pilih semester
        if (($step === 'guru' || $step === 'kelas') && ! $semesterId && $ta) {
            return redirect()->route('admin.progress.absensi', ['step' => 'semester', 'ta' => $ta]);
        }

        // Step 1: Pilih Tahun Ajaran
        if ($step === 'ta' || ! $ta) {
            $tahunAjarans = TahunAjaran::orderBy('nama', 'desc')->get();

            return view('admin.progress.absensi', compact('step', 'tahunAjarans'));
        }

        // Step 2: Pilih Semester
        if ($step === 'semester' || ($ta && ! $semesterId)) {
            $semesters = Semester::where('tahun_ajaran', $ta)
                ->orderBy('tanggal_mulai')
                ->get();

            return view('admin.progress.absensi', compact('step', 'ta', 'semesters'));
        }

        // Step 3: Pilih Guru
        if ($step === 'guru' || ($semesterId && ! $guruId && $step !== 'kelas')) {
            // Tampilkan semua kelas aktif beserta guru pengampunya untuk semester ini,
            // bukan hanya kelas yang sudah punya jurnal/siswa.
            $gurus = Guru::whereHas('kelas', fn ($q) => $q->where('status', 'aktif'))
                ->with(['kelas' => fn ($q) => $q->where('status', 'aktif')->orderBy('nama')])
                ->get();

            // Hitung progress absensi: entry dengan penilaian / total entry
            foreach ($gurus as $guru) {
                foreach ($guru->kelas as $kelas) {
                    $kelas->progressAbsensi = $this->hitungProgressAbsensi($kelas->id, [$semesterId]);
                }
            }

            $semester = Semester::find($semesterId);

            return view('admin.progress.absensi', compact('step', 'ta', 'semesterId', 'semester', 'gurus'));
        }

        // Step 4: Detail per Kelas
        if ($step === 'kelas' && $kelasId) {
            $data = $this->buildDetailKelasAbsensi((int) $semesterId, (int) $kelasId);

            return view('admin.progress.absensi', [
                'step' => $step, 'ta' => $ta, 'semesterId' => $semesterId, 'guruId' => $guruId,
                'semester' => $data['semester'], 'kelas' => $data['kelas'],
                'detailSiswa' => $data['detailSiswa'], 'progressKelas' => $data['progressKelas'],
            ]);
        }

        return redirect()->route('admin.progress.absensi');
    }

    /**
     * Bangun detail progress absensi per siswa untuk satu kelas+semester.
     * Dipakai oleh progressAbsensi (tampilan) dan progressAbsensiExport (Excel).
     */
    private function buildDetailKelasAbsensi(int $semesterId, int $kelasId): array
    {
        $semester = Semester::find($semesterId);
        $kelas = Kelas::with('guru')->findOrFail($kelasId);

        // Roster: anggota aktif kelas saat ini + siswa yang punya jurnal di kelas+semester ini.
        // Snapshot semester_siswa TIDAK dipakai (tidak ikut ter-update saat perpindahan —
        // menampilkan siswa "hantu" 0 entry dan menurunkan persentase kelas).
        $siswaIdsAktif = Siswa::where('kelas_tartil_id', $kelasId)
            ->where('status', 'aktif')
            ->pluck('id')
            ->toArray();

        $siswaIdsJurnal = JurnalHarian::where('kelas_id', $kelasId)
            ->where('semester_id', $semesterId)
            ->distinct('siswa_id')
            ->pluck('siswa_id')
            ->toArray();

        $siswaIds = array_unique(array_merge($siswaIdsAktif, $siswaIdsJurnal));
        $siswas = Siswa::whereIn('id', $siswaIds)
            ->orderBy('nama')
            ->get();

        $detailSiswa = [];

        $semesterMulai = $semester->tanggal_mulai ?? $semester->tahunAjaran?->tanggal_mulai ?? now()->startOfYear();
        $awalHitung = $kelas->getAwalHitungHari($semesterMulai);
        $endDate = min(Carbon::parse($semester->tanggal_selesai ?? now()), now());
        $hariLiburList = $kelas->liburs()
            ->whereBetween('tanggal', [$awalHitung, $endDate])
            ->pluck('tanggal')
            ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
            ->toArray();

        foreach ($siswas as $siswa) {
            $jurnalRows = JurnalHarian::where('siswa_id', $siswa->id)
                ->where('semester_id', $semesterId)
                ->where('kelas_id', $kelasId)
                ->get()
                ->filter(function ($j) use ($awalHitung, $endDate, $hariLiburList) {
                    $tgl = Carbon::parse($j->tanggal);

                    return $tgl->between($awalHitung, $endDate)
                        && $this->isHariAktif($tgl)
                        && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
                });

            $totalEntry = $jurnalRows->count();
            $dinilai = $jurnalRows->whereNotNull('penilaian')->count();

            $belum = $totalEntry - $dinilai;

            // Penyesuaian untuk siswa mutasi: totalEntry sudah otomatis
            // lebih kecil karena jurnal sebelum tanggal masuk tidak ada
            $detailSiswa[] = [
                'siswa' => $siswa,
                'total' => $totalEntry,
                'dinilai' => $dinilai,
                'belum' => $belum,
                'persen' => $totalEntry > 0 ? round(($dinilai / $totalEntry) * 100) : 0,
                'is_mutasi' => $siswa->isMutasi,
                'tanggal_masuk' => $siswa->tanggal_masuk_kelas_tartil,
            ];
        }

        $progressKelas = $this->hitungProgressAbsensi($kelasId, [$semesterId]);

        return [
            'semester' => $semester,
            'kelas' => $kelas,
            'detailSiswa' => $detailSiswa,
            'progressKelas' => $progressKelas,
        ];
    }

    // ═══════════════════════════════════════════════════
    // MANAJEMEN HARI LIBUR PER KELAS
    // ═══════════════════════════════════════════════════

    /**
     * Tampilkan daftar hari libur dan form tandai libur massal.
     */
    public function liburIndex(Request $request)
    {
        $semesterAktif = Semester::aktif()->first();

        $liburList = collect();
        $kelasAktif = collect();
        if ($semesterAktif) {
            $mulai = $semesterAktif->tanggal_mulai;
            $selesai = min($semesterAktif->tanggal_selesai, now());

            $liburList = KelasLibur::with('kelas')
                ->whereBetween('tanggal', [$mulai, $selesai])
                ->orderBy('tanggal', 'desc')
                ->get()
                ->groupBy(fn ($l) => $l->tanggal->format('Y-m-d'))
                ->map(function ($items, $tgl) {
                    return [
                        'tanggal' => Carbon::parse($tgl),
                        'keterangan' => $items->first()->keterangan,
                        'jumlah_kelas' => $items->count(),
                        'contoh_kelas' => $items->first()->kelas?->nama ?? '-',
                        'items' => $items,
                    ];
                })
                ->values();

            $kelasAktif = Kelas::where('status', 'aktif')
                ->with('guru')
                ->orderBy('nama')
                ->get()
                ->map(function ($k) use ($semesterAktif) {
                    $awalHitung = $k->getAwalHitungHari($semesterAktif->tanggal_mulai);

                    return [
                        'kelas' => $k,
                        'tanggal_mulai_efektif' => $awalHitung,
                    ];
                });
        }

        return view('admin.libur.index', compact('semesterAktif', 'liburList', 'kelasAktif'));
    }

    /**
     * Tandai hari libur untuk kelas tertentu atau semua kelas aktif.
     */
    public function liburStore(Request $request)
    {
        $isMassal = $request->boolean('semua_kelas');

        $validated = $request->validate([
            'kelas_id' => $isMassal ? 'nullable' : 'required|exists:kelas,id',
            'tanggal' => 'required|date',
            'keterangan' => 'required|max:255',
        ]);

        $createdBy = auth()->id();
        $tanggal = $validated['tanggal'];
        $keterangan = $validated['keterangan'];

        if ($isMassal) {
            $kelasList = Kelas::where('status', 'aktif')->get();

            if ($kelasList->isEmpty()) {
                return back()->with('error', 'Tidak ada kelas aktif untuk ditandai libur.');
            }

            $count = 0;
            foreach ($kelasList as $kelas) {
                KelasLibur::firstOrCreate(
                    ['kelas_id' => $kelas->id, 'tanggal' => $tanggal],
                    [
                        'kelas_id' => $kelas->id,
                        'tanggal' => $tanggal,
                        'keterangan' => $keterangan,
                        'created_by' => $createdBy,
                    ]
                );
                $count++;
            }

            return back()->with('success', "Hari libur {$tanggal} ditandai untuk {$count} kelas aktif.");
        }

        $validated['created_by'] = $createdBy;

        KelasLibur::firstOrCreate(
            ['kelas_id' => $validated['kelas_id'], 'tanggal' => $validated['tanggal']],
            $validated
        );

        return back()->with('success', 'Hari libur berhasil ditandai.');
    }

    /**
     * Hapus tanda hari libur.
     */
    public function liburDestroy(KelasLibur $libur)
    {
        $libur->delete();

        return back()->with('success', 'Tanda libur berhasil dihapus.');
    }

    /**
     * Hapus semua tanda hari libur untuk tanggal tertentu (massal).
     */
    public function liburDestroyByTanggal(Request $request, string $tanggal)
    {
        $semesterAktif = Semester::aktif()->first();
        if (! $semesterAktif) {
            return back()->with('error', 'Tidak ada semester aktif.');
        }

        $count = KelasLibur::whereDate('tanggal', $tanggal)->delete();

        return back()->with('success', "{$count} tanda libur pada tanggal ".Carbon::parse($tanggal)->format('d/m/Y').' berhasil dihapus.');
    }

    // ═══════════════════════════════════════════════════
    // MONITORING: Guru yang belum mengisi jurnal
    // ═══════════════════════════════════════════════════

    /**
     * Monitoring guru yang belum mengisi jurnal.
     *
     * Logika (dengan penyesuaian hari libur per kelas):
     * 1. Hitung hari kerja (Senin-Kamis) dari awal semester sampai hari ini
     * 2. Kurangi hari libur yang sudah ditandai per kelas
     * 3. Target per kelas = hari kerja − hari libur kelas tersebut
     * 4. Terisi = distinct tanggal jurnal yang sudah ada
     * 5. Kurang = target − terisi
     */
    public function monitoringGuru(Request $request)
    {
        $data = $this->buildMonitoringGuruData();

        return view('admin.monitoring.guru', [
            'semesterAktif' => $data['semesterAktif'],
            'dataGuru' => $data['dataGuru'],
            'ringkasan' => $data['ringkasan'],
        ]);
    }

    // ═══════════════════════════════════════════════════
    // EXPORT EXCEL — MONITORING & REKAP
    // ═══════════════════════════════════════════════════

    /**
     * Export Progress Jurnal: detail per siswa (jika kelas_id) atau ringkasan semua kelas.
     */
    public function progressJurnalExport(Request $request)
    {
        $semesterId = $request->get('semester_id');
        $kelasId = $request->get('kelas_id');

        $semester = $semesterId ? Semester::find($semesterId) : null;
        if (! $semester) {
            return back()->with('error', 'Pilih semester terlebih dahulu untuk export.');
        }

        if ($kelasId) {
            $data = $this->buildDetailKelasJurnal((int) $semesterId, (int) $kelasId);
            $kelas = $data['kelas'];

            $rows = [];
            foreach ($data['detailSiswa'] as $i => $d) {
                $rows[] = [
                    $i + 1,
                    $d['siswa']->nis ?? '-',
                    $d['siswa']->nama.($d['siswa']->status !== 'aktif' ? ' ('.$d['siswa']->status.')' : ''),
                    $d['is_mutasi'] ? 'Mutasi'.($d['target_dinamis'] ? ' (target '.$d['target_dinamis'].')' : '') : '-',
                    $d['total'],
                    $d['B'],
                    $d['C'],
                    $d['K'],
                    $d['persen_siswa'].'%',
                ];
            }

            $export = new SimpleTableExport(
                'PROGRESS JURNAL — '.strtoupper($kelas->nama),
                [
                    'Guru: '.($kelas->guru->nama ?? '-').' | Semester: '.$semester->nama,
                    'Progress kelas: '.$data['progressKelas']['tanggal_terisi'].'/'.$data['progressKelas']['target'].' pertemuan ('.$data['progressKelas']['persen'].'%)'.($data['progressKelas']['hari_libur'] > 0 ? ' | '.$data['progressKelas']['hari_libur'].' hari libur' : ''),
                ],
                ['No', 'NIS', 'Nama Siswa', 'Ket', 'Pertemuan', 'B', 'C', 'K', '%'],
                $rows,
                [5, 10, 28, 20, 12, 6, 6, 6, 8]
            );
            $filename = 'progress_jurnal_'.str_replace(' ', '_', strtolower($kelas->nama)).'.xlsx';
        } else {
            $kelasList = Kelas::where('status', 'aktif')->with('guru')->orderBy('nama')->get();

            $rows = [];
            $no = 1;
            foreach ($kelasList as $kelas) {
                $p = $this->hitungProgressJurnal($kelas->id, [(int) $semesterId]);
                $rows[] = [
                    $no++,
                    $kelas->nama,
                    $kelas->guru->nama ?? '-',
                    $p['tanggal_terisi'].'/'.$p['target'],
                    $p['hari_libur'],
                    $p['persen'].'%',
                ];
            }

            $export = new SimpleTableExport(
                'PROGRESS JURNAL — SEMUA KELAS',
                ['Semester: '.$semester->nama.' ('.$semester->tanggal_mulai->format('d/m/Y').' - '.$semester->tanggal_selesai->format('d/m/Y').')'],
                ['No', 'Kelas', 'Guru', 'Terisi/Target', 'Hari Libur', 'Progress'],
                $rows,
                [5, 16, 24, 14, 10, 10]
            );
            $filename = 'progress_jurnal_semua_kelas_'.str_replace(['/', ' '], ['_', '_'], strtolower($semester->nama)).'.xlsx';
        }

        return SimpleTableExport::downloadXlsx($export->export(), $filename);
    }

    /**
     * Export Progress Absensi: detail per siswa (jika kelas_id) atau ringkasan semua kelas.
     */
    public function progressAbsensiExport(Request $request)
    {
        $semesterId = $request->get('semester_id');
        $kelasId = $request->get('kelas_id');

        $semester = $semesterId ? Semester::find($semesterId) : null;
        if (! $semester) {
            return back()->with('error', 'Pilih semester terlebih dahulu untuk export.');
        }

        if ($kelasId) {
            $data = $this->buildDetailKelasAbsensi((int) $semesterId, (int) $kelasId);
            $kelas = $data['kelas'];

            $rows = [];
            foreach ($data['detailSiswa'] as $i => $d) {
                $rows[] = [
                    $i + 1,
                    $d['siswa']->nis ?? '-',
                    $d['siswa']->nama.($d['siswa']->status !== 'aktif' ? ' ('.$d['siswa']->status.')' : ''),
                    $d['is_mutasi'] ? 'Mutasi' : '-',
                    $d['total'],
                    $d['dinilai'],
                    $d['belum'],
                    $d['persen'].'%',
                ];
            }

            $export = new SimpleTableExport(
                'PROGRESS ABSENSI — '.strtoupper($kelas->nama),
                [
                    'Guru: '.($kelas->guru->nama ?? '-').' | Semester: '.$semester->nama,
                    'Terisi: '.$data['progressKelas']['terisi'].' dari '.$data['progressKelas']['total_slot'].' slot ('.$data['progressKelas']['persen'].'%)',
                ],
                ['No', 'NIS', 'Nama Siswa', 'Ket', 'Total Entry', 'Dinilai', 'Belum', '%'],
                $rows,
                [5, 10, 28, 12, 12, 10, 8, 8]
            );
            $filename = 'progress_absensi_'.str_replace(' ', '_', strtolower($kelas->nama)).'.xlsx';
        } else {
            $kelasList = Kelas::where('status', 'aktif')->with('guru')->orderBy('nama')->get();

            $rows = [];
            $no = 1;
            foreach ($kelasList as $kelas) {
                $p = $this->hitungProgressAbsensi($kelas->id, [(int) $semesterId]);
                $rows[] = [
                    $no++,
                    $kelas->nama,
                    $kelas->guru->nama ?? '-',
                    $p['jumlah_siswa'],
                    $p['jumlah_hari'],
                    $p['terisi'],
                    $p['total_slot'],
                    $p['persen'].'%',
                ];
            }

            $export = new SimpleTableExport(
                'PROGRESS ABSENSI — SEMUA KELAS',
                ['Semester: '.$semester->nama.' ('.$semester->tanggal_mulai->format('d/m/Y').' - '.$semester->tanggal_selesai->format('d/m/Y').')'],
                ['No', 'Kelas', 'Guru', 'Jml Siswa', 'Pertemuan', 'Terisi', 'Total Slot', 'Progress'],
                $rows,
                [5, 16, 24, 10, 12, 10, 11, 10]
            );
            $filename = 'progress_absensi_semua_kelas_'.str_replace(['/', ' '], ['_', '_'], strtolower($semester->nama)).'.xlsx';
        }

        return SimpleTableExport::downloadXlsx($export->export(), $filename);
    }

    /**
     * Export Monitoring Guru: rekapitulasi pengisian jurnal per guru per kelas.
     */
    public function monitoringGuruExport()
    {
        $data = $this->buildMonitoringGuruData();
        if (! $data['semesterAktif']) {
            return back()->with('error', 'Tidak ada semester aktif untuk export.');
        }

        $rows = [];
        $no = 1;
        foreach ($data['dataGuru'] as $guruData) {
            foreach ($guruData['kelas'] as $k) {
                $rows[] = [
                    $no++,
                    $guruData['nama'],
                    $k['kelas']->nama,
                    $k['jumlah_siswa'],
                    $k['target_hari'],
                    $k['terisi'],
                    $k['kurang'],
                    $k['persen'].'%',
                    $k['terakhir'] ? Carbon::parse($k['terakhir'])->format('d/m/Y') : '-',
                ];
            }
        }

        $export = new SimpleTableExport(
            'MONITORING GURU — PENGISIAN JURNAL',
            [
                'Semester: '.$data['semesterAktif']->nama,
                'Hari kerja: '.$data['ringkasan']['hari_kerja'].' | Hari libur: '.$data['ringkasan']['total_hari_libur'].' | Kelas tertinggal: '.$data['ringkasan']['total_kelas_kurang'].' ('.$data['ringkasan']['total_hari_kurang'].' hari belum terisi)',
            ],
            ['No', 'Guru', 'Kelas', 'Jml Siswa', 'Target Hari', 'Terisi', 'Kurang', 'Progress', 'Terakhir Input'],
            $rows,
            [5, 22, 14, 10, 11, 8, 8, 10, 14]
        );

        return SimpleTableExport::downloadXlsx(
            $export->export(),
            'monitoring_guru_'.now()->format('Ymd').'.xlsx'
        );
    }

    /**
     * Bangun data monitoring pengisian jurnal per guru untuk semester aktif.
     * Dipakai oleh monitoringGuru (tampilan) dan monitoringGuruExport (Excel).
     */
    private function buildMonitoringGuruData(): array
    {
        $semesterAktif = Semester::aktif()->first();
        if (! $semesterAktif) {
            return ['semesterAktif' => null, 'dataGuru' => collect(), 'ringkasan' => []];
        }

        $endDate = min($semesterAktif->tanggal_selesai, now());

        // Hitung hari kerja dasar (Senin-Kamis)
        $hariKerjaDasar = $this->hitungHariKerja($semesterAktif->tanggal_mulai, $endDate);

        // Ambil semua kelas aktif dengan guru
        $kelasList = Kelas::where('status', 'aktif')
            ->with(['guru', 'siswas' => fn ($q) => $q->where('status', 'aktif')])
            ->withCount(['siswas' => fn ($q) => $q->where('status', 'aktif')])
            ->get();

        $dataGuru = [];
        $totalKelasKurang = 0;
        $totalHariKurang = 0;
        $totalHariLibur = 0;

        foreach ($kelasList as $kelas) {
            $guru = $kelas->guru;
            if (! $guru) {
                continue;
            }

            // Hitung hari libur khusus kelas ini (dari tanggal_dibuat atau awal semester)
            // Referensi tanggal mulai dari semester yang terhubung ke tahun ajaran
            $semesterMulai = $semesterAktif->tanggal_mulai ?? $semesterAktif->tahunAjaran?->tanggal_mulai ?? now()->startOfYear();
            $awalHitung = $kelas->getAwalHitungHari($semesterMulai);
            $hariKerjaKelas = $this->hitungHariKerja($awalHitung, $endDate);
            $hariLibur = $kelas->jumlahHariLibur($awalHitung, $endDate);
            $targetHari = max(0, $hariKerjaKelas - $hariLibur);

            // Daftar tanggal libur untuk kelas ini dalam rentang perhitungan
            $hariLiburList = $kelas->liburs()
                ->whereBetween('tanggal', [$awalHitung, $endDate])
                ->pluck('tanggal')
                ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
                ->toArray();

            // Distinct tanggal jurnal yang sudah ada untuk kelas ini,
            // difilter hanya yang masuk dalam target (rentang awal kelas, hari kerja, bukan libur).
            $tanggalJurnal = JurnalHarian::where('kelas_id', $kelas->id)
                ->where('semester_id', $semesterAktif->id)
                ->distinct('tanggal')
                ->pluck('tanggal');

            $tanggalTerisi = $tanggalJurnal->map(function ($t) {
                return Carbon::parse($t)->format('Y-m-d');
            });

            $terisi = $tanggalJurnal->filter(function ($t) use ($awalHitung, $endDate, $hariLiburList) {
                $tgl = Carbon::parse($t);

                return $tgl->between($awalHitung, $endDate)
                    && $this->isHariAktif($tgl)
                    && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
            })->count();

            // Daftar tanggal yang seharusnya diisi tetapi belum ada jurnal
            $tanggalKurang = collect();
            $current = $awalHitung->copy();
            while ($current->lte($endDate)) {
                if ($this->isHariAktif($current)
                    && ! in_array($current->format('Y-m-d'), $hariLiburList)
                    && ! $tanggalTerisi->contains($current->format('Y-m-d'))
                ) {
                    $tanggalKurang->push($current->copy());
                }
                $current->addDay();
            }

            $kurang = $tanggalKurang->count();

            // Ambil tanggal terakhir mengisi jurnal
            $terakhir = JurnalHarian::where('kelas_id', $kelas->id)
                ->where('semester_id', $semesterAktif->id)
                ->max('tanggal');

            $dataGuru[$guru->id]['nama'] = $guru->nama;
            $dataGuru[$guru->id]['inisial'] = $guru->initials ?? substr($guru->nama, 0, 1);
            $dataGuru[$guru->id]['kelas'][] = [
                'kelas' => $kelas,
                'jumlah_siswa' => $kelas->siswas_count,
                'hari_kerja' => $hariKerjaDasar,
                'hari_libur' => $hariLibur,
                'target_hari' => $targetHari,
                'terisi' => $terisi,
                'kurang' => max(0, $kurang),
                'tanggal_kurang' => $tanggalKurang,
                'persen' => $targetHari > 0 ? min(100, round(($terisi / $targetHari) * 100)) : 0,
                'terakhir' => $terakhir,
            ];

            $totalHariLibur += $hariLibur;

            if ($kurang > 0) {
                $totalKelasKurang++;
                $totalHariKurang += $kurang;
            }
        }

        // Urutkan: guru dengan kelas paling tertinggal di atas
        uasort($dataGuru, function ($a, $b) {
            $minA = min(array_column($a['kelas'], 'persen'));
            $minB = min(array_column($b['kelas'], 'persen'));

            return $minA <=> $minB;
        });

        $ringkasan = [
            'hari_kerja' => $hariKerjaDasar,
            'total_hari_libur' => $totalHariLibur,
            'total_kelas' => $kelasList->count(),
            'total_kelas_kurang' => $totalKelasKurang,
            'total_hari_kurang' => $totalHariKurang,
        ];

        return ['semesterAktif' => $semesterAktif, 'dataGuru' => $dataGuru, 'ringkasan' => $ringkasan];
    }

    /**
     * Cek apakah tanggal merupakan hari aktif pembelajaran (Senin-Kamis).
     */
    private function isHariAktif($tanggal): bool
    {
        // dayOfWeek: 0=Minggu, 1=Senin, 2=Selasa, 3=Rabu, 4=Kamis, 5=Jumat, 6=Sabtu
        return $tanggal->dayOfWeek >= 1 && $tanggal->dayOfWeek <= 4;
    }

    /**
     * Hitung hari kerja (Senin-Kamis) antara dua tanggal.
     */
    private function hitungHariKerja($mulai, $selesai): int
    {
        $count = 0;
        $current = $mulai->copy();
        $end = $selesai->copy();

        while ($current->lte($end)) {
            if ($this->isHariAktif($current)) {
                $count++;
            }
            $current->addDay();
        }

        return $count;
    }

    // ═══════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════

    /**
     * Progress Jurnal:
     * Persentase = distinct tanggal kelas ini / target hari di semester
     * Target = hari kerja (Senin-Kamis) − hari libur yang ditandai untuk kelas ini
     * Terisi hanya dihitung pada hari aktif (Senin-Kamis) dan bukan hari libur.
     */
    private function hitungProgressJurnal($kelasId, $semesterIds): array
    {
        $semester = Semester::find($semesterIds[0] ?? null);
        $kelas = Kelas::find($kelasId);

        // Target: hari kerja dari tanggal_dibuat (atau awal semester) − hari libur
        // Referensi tanggal mulai dari semester yang terhubung ke tahun ajaran
        if ($semester && $kelas) {
            $endDate = min($semester->tanggal_selesai, now());
            // Fallback: kalau semester tidak punya tanggal_mulai, gunakan tahun ajaran
            $semesterMulai = $semester->tanggal_mulai ?? $semester->tahunAjaran?->tanggal_mulai ?? now()->startOfYear();
            $awalHitung = $kelas->getAwalHitungHari($semesterMulai);
            $hariKerja = $this->hitungHariKerja($awalHitung, $endDate);
            $hariLibur = $kelas->jumlahHariLibur($awalHitung, $endDate);
            $targetPertemuan = max(1, $hariKerja - $hariLibur);

            $hariLiburList = $kelas->liburs()
                ->whereBetween('tanggal', [$awalHitung, $endDate])
                ->pluck('tanggal')
                ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
                ->toArray();

            // Distinct tanggal jurnal yang hanya jatuh pada hari aktif dan bukan libur
            $tanggalTerisi = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->distinct('tanggal')
                ->pluck('tanggal')
                ->filter(function ($t) use ($awalHitung, $endDate, $hariLiburList) {
                    $tgl = Carbon::parse($t);

                    return $tgl->between($awalHitung, $endDate)
                        && $this->isHariAktif($tgl)
                        && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
                })
                ->count();
        } else {
            $targetPertemuan = 1;
            $hariLibur = 0;
            $tanggalTerisi = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->distinct('tanggal')
                ->count('tanggal');
        }

        return [
            'tanggal_terisi' => $tanggalTerisi,
            'target' => $targetPertemuan,
            'hari_libur' => $hariLibur,
            'is_kelas_baru' => $kelas?->is_kelas_baru ?? false,
            'tanggal_dibuat' => $kelas?->tanggal_dibuat,
            'persen' => $targetPertemuan > 0 ? min(100, round(($tanggalTerisi / $targetPertemuan) * 100)) : 0,
        ];
    }

    /**
     * Progress Absensi:
     * Persentase = baris jurnal terisi (B/C/K) / total baris jurnal (entry) × 100.
     *
     * Basis perhitungan = ENTRY NYATA yang sudah digelar (bukan hari efektif
     * teoritis), sehingga konsisten dengan tabel detail per siswa: kelas yang
     * seluruh pertemuannya sudah dinilai tampil 100% walaupun masih ada hari
     * efektif yang belum digelar. Kedisiplinan menggelar pertemuan diukur
     * terpisah oleh Progress Jurnal.
     */
    private function hitungProgressAbsensi($kelasId, $semesterIds): array
    {
        $semester = Semester::find($semesterIds[0] ?? null);
        $kelas = Kelas::find($kelasId);

        // Roster: anggota aktif kelas saat ini + siswa yang punya jurnal di kelas+semester ini.
        // Snapshot semester_siswa TIDAK dipakai (tidak ikut ter-update saat perpindahan —
        // membuat total slot membengkak oleh siswa "hantu" 0 entry).
        $siswaIds = Siswa::where('kelas_tartil_id', $kelasId)
            ->where('status', 'aktif')
            ->pluck('id')
            ->toArray();

        // Siswa yang sudah pindah keluar tetap dihitung lewat riwayat jurnal mereka
        $siswaIdsJurnal = JurnalHarian::where('kelas_id', $kelasId)
            ->whereIn('semester_id', $semesterIds)
            ->distinct('siswa_id')
            ->pluck('siswa_id')
            ->toArray();

        $siswaIds = array_unique(array_merge($siswaIds, $siswaIdsJurnal));
        $jumlahSiswa = count($siswaIds);

        if ($semester && $kelas) {
            $endDate = min($semester->tanggal_selesai, now());
            $semesterMulai = $semester->tanggal_mulai ?? $semester->tahunAjaran?->tanggal_mulai ?? now()->startOfYear();
            $awalHitung = $kelas->getAwalHitungHari($semesterMulai);

            $hariLiburList = $kelas->liburs()
                ->whereBetween('tanggal', [$awalHitung, $endDate])
                ->pluck('tanggal')
                ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
                ->toArray();
            $hariLibur = count($hariLiburList);

            // Baris jurnal pada hari aktif dan bukan libur (basis konsisten dengan tabel detail)
            $rows = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->get()
                ->filter(function ($j) use ($awalHitung, $endDate, $hariLiburList) {
                    $tgl = Carbon::parse($j->tanggal);

                    return $tgl->between($awalHitung, $endDate)
                        && $this->isHariAktif($tgl)
                        && ! in_array($tgl->format('Y-m-d'), $hariLiburList);
                });

            $terisi = $rows->whereNotNull('penilaian')->count();
            $totalSlot = $rows->count();
            // Pertemuan = jumlah tanggal unik yang sudah digelar (bukan hari efektif teoritis)
            $jumlahHari = $rows->pluck('tanggal')
                ->map(fn ($t) => Carbon::parse($t)->format('Y-m-d'))
                ->unique()
                ->count();
        } else {
            $hariLibur = 0;
            $terisi = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->whereNotNull('penilaian')
                ->count();
            $totalSlot = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->count();
            $jumlahHari = JurnalHarian::where('kelas_id', $kelasId)
                ->whereIn('semester_id', $semesterIds)
                ->distinct('tanggal')
                ->count('tanggal');
        }

        return [
            'jumlah_siswa' => $jumlahSiswa,
            'jumlah_hari' => $jumlahHari,
            'total_slot' => $totalSlot,
            'terisi' => $terisi,
            'hari_libur' => $hariLibur,
            'persen' => $totalSlot > 0 ? min(100, round(($terisi / $totalSlot) * 100)) : 0,
        ];
    }
}
