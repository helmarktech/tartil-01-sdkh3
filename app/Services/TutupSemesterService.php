<?php

namespace App\Services;

use App\Http\Controllers\PenilaianRaporInternalController;
use App\Models\Kelas;
use App\Models\KopSuratRapor;
use App\Models\PenilaianRaporInternal;
use App\Models\RekapJurnalSemester;
use App\Models\RekapMunaqosyahSemester;
use App\Models\RekapR2Akhir;
use App\Models\RekapRiwayatSemester;
use App\Models\RekapTahfidzSemester;
use App\Models\Semester;
use App\Models\SemesterAuditLog;
use App\Models\SemesterKelas;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;

/**
 * Pipeline lengkap tutup semester (refresh roster, arsip kop surat, lock
 * R2/jurnal/munaqosyah/riwayat/hafalan, tutup semester + TA).
 *
 * Dirancang dijalankan di background job (ProsesTutupSemesterJob) agar proses
 * yang berat untuk ratusan siswa tidak kena batas waktu HTTP (gateway timeout).
 *
 * Setiap kegagalan per siswa DICATAT (jumlah + pesan error pertama) ke
 * SemesterAuditLog — tidak boleh ada kegagalan yang hilang diam-diam.
 */
class TutupSemesterService
{
    /**
     * @return array<int, string> ringkasan langkah untuk log/pesan
     */
    public function proses(Semester $semester, ?int $userId = null): array
    {
        $logDetails = [];

        // Refresh snapshot roster agar data tutup semester akurat
        if ($semester->status !== 'ditutup') {
            $this->refreshSnapshot($semester);
        }

        // ═══ STEP 1: SNAPSHOT KOP SURAT ═══
        try {
            KopSuratRapor::snapshotSemester($semester->id);
            SemesterAuditLog::log($semester, 'kop_surat', 'snapshot', 1, [], $userId);
            $logDetails[] = 'Kop surat di-arsip';
        } catch (\Throwable $e) {
            SemesterAuditLog::log($semester, 'kop_surat', 'snapshot', 0, ['error' => $e->getMessage()], $userId);
            $logDetails[] = 'Kop surat gagal di-arsip';
        }

        // ═══ STEP 1b: KUNCI KKM SEMESTER ═══
        // Agar perubahan KKM di masa depan tidak mengubah kelulusan historis.
        if ($semester->kkm === null) {
            $semester->kkm = PenilaianRaporInternalController::KKM;
            $semester->save();
        }
        SemesterAuditLog::log($semester, 'kkm', 'snapshot', 1, ['kkm' => $semester->kkm], $userId);
        $logDetails[] = "KKM dikunci ({$semester->kkm})";

        // ═══ STEP 2: AMBIL SEMUA SISWA YANG PERNAH ADA DI SEMESTER INI ═══
        // Menggunakan semester_siswa (historical), BUKAN siswas (current state),
        // agar siswa yang pindah/mutasi/lulus di tengah semester tetap ter-lock.
        $semesterSiswaRecords = SemesterSiswa::where('semester_id', $semester->id)
            ->with('siswa')
            ->get();

        // Jika semester_siswa kosong, fallback ke siswa aktif (backward compat)
        if ($semesterSiswaRecords->isEmpty()) {
            $aktifSiswas = Siswa::where('status', 'aktif')->get();
            foreach ($aktifSiswas as $siswa) {
                SemesterSiswa::firstOrCreate(
                    ['semester_id' => $semester->id, 'siswa_id' => $siswa->id],
                    ['kelas_id' => $siswa->kelas_tartil_id, 'kelas_reguler_id' => $siswa->kelas_reguler_id]
                );
            }
            $semesterSiswaRecords = SemesterSiswa::where('semester_id', $semester->id)
                ->with('siswa')
                ->get();
        }

        // ═══ STEP 3: SNAPSHOT REKAP R2 AKHIR — lock nilai rapor + kelulusan ═══
        [$rekapCount, $r2Gagal, $r2Error] = $this->snapshotPerSiswa(
            $semesterSiswaRecords,
            function ($siswa, $ss) use ($semester) {
                $kelas = $this->kelasSiswa($ss, $siswa);
                if (! $kelas) {
                    return false;
                }
                RekapR2Akhir::calculateAndSave($siswa, $semester, $kelas);

                return true;
            }
        );
        SemesterAuditLog::log($semester, 'r2', 'snapshot', $rekapCount, $this->detailGagal($r2Gagal, $r2Error), $userId);
        $logDetails[] = "R2 {$rekapCount} siswa di-lock".$this->teksGagal($r2Gagal, $r2Error);

        // ═══ STEP 4: SNAPSHOT JURNAL HARIAN — lock track record mengaji ═══
        [$jurnalCount, $jurnalGagal, $jurnalError] = $this->snapshotPerSiswa(
            $semesterSiswaRecords,
            function ($siswa, $ss) use ($semester) {
                $kelas = $this->kelasSiswa($ss, $siswa);
                if (! $kelas) {
                    return false;
                }
                RekapJurnalSemester::snapshot($siswa, $semester, $kelas);

                return true;
            }
        );
        SemesterAuditLog::log($semester, 'jurnal', 'snapshot', $jurnalCount, $this->detailGagal($jurnalGagal, $jurnalError), $userId);
        $logDetails[] = "Jurnal {$jurnalCount} siswa di-lock".$this->teksGagal($jurnalGagal, $jurnalError);

        // ═══ STEP 5: SNAPSHOT MUNAQOSYAH — lock ujian & nilai ═══
        [$munaqosyahCount, $mqGagal, $mqError] = $this->snapshotPerSiswa(
            $semesterSiswaRecords,
            function ($siswa) use ($semester) {
                RekapMunaqosyahSemester::snapshot($siswa, $semester);

                return true;
            }
        );
        SemesterAuditLog::log($semester, 'munaqosyah', 'snapshot', $munaqosyahCount, $this->detailGagal($mqGagal, $mqError), $userId);
        $logDetails[] = "Munaqosyah {$munaqosyahCount} siswa di-lock".$this->teksGagal($mqGagal, $mqError);

        // ═══ STEP 6: SNAPSHOT RIWAYAT KELAS — lock perpindahan & kenaikan ═══
        [$riwayatCount, $rwGagal, $rwError] = $this->snapshotPerSiswa(
            $semesterSiswaRecords,
            function ($siswa) use ($semester) {
                RekapRiwayatSemester::snapshot($siswa, $semester);

                return true;
            }
        );
        SemesterAuditLog::log($semester, 'riwayat', 'snapshot', $riwayatCount, $this->detailGagal($rwGagal, $rwError), $userId);
        $logDetails[] = "Riwayat {$riwayatCount} siswa di-lock".$this->teksGagal($rwGagal, $rwError);

        // ═══ STEP 7: SNAPSHOT HAFALAN — lock hafalan siswa kelas tartil ═══
        [$tahfidzCount, $thGagal, $thError] = $this->snapshotPerSiswa(
            $semesterSiswaRecords,
            function ($siswa, $ss) use ($semester) {
                $kelas = $this->kelasSiswa($ss, $siswa);
                if (! $kelas) {
                    return false;
                }
                RekapTahfidzSemester::snapshot($siswa, $semester);

                return true;
            }
        );
        SemesterAuditLog::log($semester, 'tahfidz', 'snapshot', $tahfidzCount, $this->detailGagal($thGagal, $thError), $userId);
        $logDetails[] = "Hafalan {$tahfidzCount} siswa di-lock".$this->teksGagal($thGagal, $thError);

        // ═══ STEP 8: TUTUP SEMESTER ═══
        $semester->update(['status' => 'ditutup', 'is_aktif' => false]);

        // Penilaian rapor semester ini juga ikut diselesaikan agar tidak ada
        // dua penilaian 'aktif' sekaligus saat semester baru dibuat nanti.
        $penilaianSelesai = PenilaianRaporInternal::where('semester_id', $semester->id)
            ->where('status', 'aktif')
            ->update(['status' => 'selesai']);
        if ($penilaianSelesai > 0) {
            SemesterAuditLog::log($semester, 'penilaian', 'selesai', $penilaianSelesai, [], $userId);
            $logDetails[] = "Penilaian rapor diselesaikan ({$penilaianSelesai})";
        }

        // Jika semua semester di TA sudah ditutup, tutup TA juga
        if ($semester->tahun_ajaran) {
            $allClosed = Semester::where('tahun_ajaran', $semester->tahun_ajaran)
                ->where('status', '!=', 'ditutup')
                ->doesntExist();
            if ($allClosed) {
                TahunAjaran::where('nama', $semester->tahun_ajaran)->update(['status' => 'ditutup']);
            }
        }

        SemesterAuditLog::log($semester, 'tutup', 'selesai', 0, ['ringkasan' => $logDetails], $userId);

        return $logDetails;
    }

    /**
     * Jalankan satu langkah snapshot untuk seluruh siswa, sambil mencatat
     * jumlah kegagalan dan pesan error pertama (tidak ada silent skip).
     *
     * @param  callable(Siswa, SemesterSiswa): bool  $callback  return false = dilewati (bukan gagal)
     * @return array{0: int, 1: int, 2: ?string} [berhasil, gagal, error pertama]
     */
    private function snapshotPerSiswa($semesterSiswaRecords, callable $callback): array
    {
        $berhasil = 0;
        $gagal = 0;
        $errorPertama = null;

        foreach ($semesterSiswaRecords as $ss) {
            $siswa = $ss->siswa;
            if (! $siswa) {
                continue;
            }

            try {
                if ($callback($siswa, $ss)) {
                    $berhasil++;
                }
            } catch (\Throwable $e) {
                $gagal++;
                $errorPertama ??= $e->getMessage();
            }
        }

        return [$berhasil, $gagal, $errorPertama];
    }

    /**
     * Kelas tartil siswa pada semester ini (dari roster snapshot, fallback
     * ke kelas saat ini). null bila siswa memang tidak punya kelas.
     */
    private function kelasSiswa(SemesterSiswa $ss, Siswa $siswa): ?Kelas
    {
        $kelasId = $ss->kelas_id ?? $siswa->kelas_tartil_id;

        return $kelasId ? Kelas::find($kelasId) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function detailGagal(int $gagal, ?string $error): array
    {
        return $gagal ? ['gagal' => $gagal, 'error' => $error] : [];
    }

    private function teksGagal(int $gagal, ?string $error): string
    {
        return $gagal ? " ({$gagal} gagal: {$error})" : '';
    }

    /**
     * Bangun ulang snapshot semester_kelas & semester_siswa dari kondisi saat
     * ini. Insert bulk per chunk agar cepat untuk ratusan siswa.
     *
     * @return array{kelas: int, siswa: int}
     */
    public function refreshSnapshot(Semester $semester, ?string $keterangan = null): array
    {
        $keterangan ??= "Snapshot refresh {$semester->nama}";

        SemesterKelas::where('semester_id', $semester->id)->delete();
        SemesterSiswa::where('semester_id', $semester->id)->delete();

        $now = now();

        $kelasRows = Kelas::where('status', 'aktif')->get()
            ->map(fn ($k) => [
                'semester_id' => $semester->id,
                'kelas_id' => $k->id,
                'jumlah_siswa' => Siswa::where('kelas_tartil_id', $k->id)->where('status', 'aktif')->count(),
                'keterangan' => $keterangan,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
        if (! empty($kelasRows)) {
            SemesterKelas::insert($kelasRows);
        }

        $siswaRows = Siswa::where('status', 'aktif')
            ->get(['id', 'kelas_tartil_id', 'kelas_reguler_id'])
            ->map(fn ($s) => [
                'semester_id' => $semester->id,
                'siswa_id' => $s->id,
                'kelas_id' => $s->kelas_tartil_id,
                'kelas_reguler_id' => $s->kelas_reguler_id,
                'status_siswa' => 'aktif',
                'keterangan' => $keterangan,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
        foreach (array_chunk($siswaRows, 500) as $chunk) {
            SemesterSiswa::insert($chunk);
        }

        return ['kelas' => count($kelasRows), 'siswa' => count($siswaRows)];
    }
}
