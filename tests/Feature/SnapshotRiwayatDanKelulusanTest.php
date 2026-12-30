<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\IndikatorPenilaian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KenaikanKelasReguler;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\PerpindahanKelas;
use App\Models\RekapR2Akhir;
use App\Models\RekapRiwayatSemester;
use App\Models\RiwayatMutasi;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\RekapKelulusanService;
use App\Services\TutupSemesterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapshotRiwayatDanKelulusanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GuruTartil $guru;

    private Kelas $kelasA;

    private Kelas $kelasB;

    private KelasReguler $kelasReguler1;

    private KelasReguler $kelasReguler2;

    private Siswa $siswa;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        TahunAjaran::create([
            'nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30', 'status' => 'aktif',
        ]);
        $this->semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);

        $this->guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->kelasReguler1 = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $this->kelasReguler2 = KelasReguler::create(['nama' => '2A', 'jenjang' => 2, 'tingkat' => 'A']);
        $this->kelasA = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);
        $this->kelasB = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa Uji', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $this->kelasReguler1->id, 'kelas_tartil_id' => $this->kelasA->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
    }

    public function test_snapshot_riwayat_mencatat_perpindahan_tartil_reguler_dan_kenaikan(): void
    {
        // Perpindahan tartil disetujui (tanggal aksi di dalam semester)
        PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasA->id,
            'kelas_baru_id' => $this->kelasB->id,
            'semester_id' => $this->semester->id,
            'jenis' => 'tartil', 'status' => 'disetujui',
            'alasan' => 'Naik tingkat',
            'approved_by' => $this->admin->id,
            'approved_at' => '2026-10-05 10:00:00',
            'created_at' => '2026-10-05 10:00:00',
        ]);

        // Perpindahan reguler di tengah semester (admin edit kelas)
        RiwayatMutasi::create([
            'mutasi_type' => Siswa::class, 'mutasi_id' => $this->siswa->id,
            'jenis' => 'pindah_kelas_reguler',
            'keterangan' => 'Pindah dari 1A ke 2A (2A)',
            'dilakukan_oleh' => $this->admin->id,
            'tanggal_mutasi' => '2026-11-10 08:00:00',
        ]);

        // Kenaikan reguler tercatat pada semester ini
        KenaikanKelasReguler::create([
            'siswa_id' => $this->siswa->id,
            'kelas_reguler_lama_id' => $this->kelasReguler1->id,
            'kelas_reguler_baru_id' => $this->kelasReguler2->id,
            'semester_id' => $this->semester->id,
            'tahun_ajaran' => '2026/2027',
            'kategori' => 'naik',
            'approved_by' => $this->admin->id,
            'approved_at' => '2026-07-01 09:00:00',
            'created_at' => '2026-07-01 09:00:00',
        ]);

        $snap = RekapRiwayatSemester::snapshot($this->siswa, $this->semester);

        $this->assertSame(1, $snap->jumlah_pindah_tartil);
        $this->assertSame(1, $snap->jumlah_pindah_reguler);
        $this->assertSame(1, $snap->kenaikan_reguler);

        $jenisDetail = collect($snap->detail_perpindahan)->pluck('jenis')->all();
        $this->assertContains('tartil', $jenisDetail);
        $this->assertContains('reguler', $jenisDetail);
        // Detail kenaikan memakai kategori (bukan kolom status yang tidak ada)
        $this->assertSame('naik', $snap->detail_kenaikan['status']);
        $this->assertSame('1A', $snap->detail_kenaikan['dari_reguler']);
        $this->assertSame('2A', $snap->detail_kenaikan['ke_reguler']);
    }

    public function test_snapshot_riwayat_mengabaikan_perpindahan_ditolak_dan_semester_lain(): void
    {
        PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasA->id,
            'kelas_baru_id' => $this->kelasB->id,
            'semester_id' => $this->semester->id,
            'jenis' => 'tartil', 'status' => 'ditolak',
            'alasan' => 'Ditolak',
            'created_at' => '2026-10-05 10:00:00',
        ]);
        $semesterLain = Semester::create([
            'tahun_ajaran' => '2025/2026', 'jenis' => 'genap',
            'tanggal_mulai' => '2026-01-01', 'tanggal_selesai' => '2026-06-30',
            'is_aktif' => false, 'status' => 'ditutup',
        ]);
        PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasB->id,
            'kelas_baru_id' => $this->kelasA->id,
            'semester_id' => $semesterLain->id,
            'jenis' => 'tartil', 'status' => 'disetujui',
            'alasan' => 'Semester lalu',
            'approved_by' => $this->admin->id,
            'approved_at' => '2026-03-01 10:00:00',
            'created_at' => '2026-03-01 10:00:00',
        ]);

        $snap = RekapRiwayatSemester::snapshot($this->siswa, $this->semester);

        $this->assertSame(0, $snap->jumlah_pindah_tartil);
        $this->assertSame(0, $snap->jumlah_pindah_reguler);
    }

    public function test_snapshot_r2_mengisi_is_lulus_berdasarkan_kkm_semester(): void
    {
        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil', 'semester_id' => $this->semester->id, 'status' => 'aktif',
        ]);
        $indikator = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);

        $siswaLulus = $this->siswa;
        $siswaTidak = Siswa::create([
            'nis' => '2526002', 'nama' => 'Siswa B', 'no_hp' => '081111111112',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'P',
            'kelas_reguler_id' => $this->kelasReguler1->id, 'kelas_tartil_id' => $this->kelasA->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        $siswaKosong = Siswa::create([
            'nis' => '2526003', 'nama' => 'Siswa C', 'no_hp' => '081111111113',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $this->kelasReguler1->id, 'kelas_tartil_id' => $this->kelasA->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);

        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $siswaLulus->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 85,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $siswaTidak->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 60,
        ]);

        $rekapLulus = RekapR2Akhir::calculateAndSave($siswaLulus, $this->semester, $this->kelasA);
        $rekapTidak = RekapR2Akhir::calculateAndSave($siswaTidak, $this->semester, $this->kelasA);
        $rekapKosong = RekapR2Akhir::calculateAndSave($siswaKosong, $this->semester, $this->kelasA);

        $this->assertTrue($rekapLulus->is_lulus);
        $this->assertFalse($rekapTidak->is_lulus);
        // Belum ada nilai sama sekali ≠ tidak lulus
        $this->assertNull($rekapKosong->is_lulus);

        // KKM snapshot per semester dihormati (bukan konstanta global)
        $this->semester->update(['kkm' => 90]);
        $rekapLulusKkm90 = RekapR2Akhir::calculateAndSave($siswaLulus, $this->semester->fresh(), $this->kelasA);
        $this->assertFalse($rekapLulusKkm90->is_lulus);
    }

    public function test_rekap_kelulusan_semester_ditutup_membaca_snapshot_terkunci(): void
    {
        $this->semester->update(['status' => 'ditutup', 'is_aktif' => false]);

        $siswa2 = Siswa::create([
            'nis' => '2526002', 'nama' => 'Siswa B', 'no_hp' => '081111111112',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'P',
            'kelas_reguler_id' => $this->kelasReguler1->id, 'kelas_tartil_id' => $this->kelasA->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);

        foreach ([$this->siswa, $siswa2] as $s) {
            SemesterSiswa::create([
                'semester_id' => $this->semester->id, 'siswa_id' => $s->id,
                'kelas_id' => $this->kelasA->id, 'kelas_reguler_id' => $this->kelasReguler1->id,
            ]);
        }

        // Snapshot terkunci: siswa1 lulus, siswa2 tidak lulus
        RekapR2Akhir::create([
            'semester_id' => $this->semester->id, 'kelas_id' => $this->kelasA->id,
            'siswa_id' => $this->siswa->id, 'r2_harian' => 90, 'r2_penilaian' => 85,
            'r2_akhir' => 85, 'is_lulus' => true,
            'jumlah_indikator' => 1, 'jumlah_terisi' => 1, 'last_calculated' => now(),
        ]);
        RekapR2Akhir::create([
            'semester_id' => $this->semester->id, 'kelas_id' => $this->kelasA->id,
            'siswa_id' => $siswa2->id, 'r2_harian' => 70, 'r2_penilaian' => 60,
            'r2_akhir' => 60, 'is_lulus' => false,
            'jumlah_indikator' => 1, 'jumlah_terisi' => 1, 'last_calculated' => now(),
        ]);

        // Data live yang BERTENTANGAN dengan snapshot tidak boleh mengubah rekap
        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil', 'semester_id' => $this->semester->id, 'status' => 'selesai',
        ]);
        $indikator = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $siswa2->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 95,
        ]);

        $rekap = RekapKelulusanService::perSemester($this->semester);

        $this->assertTrue($rekap['adaData']);
        $this->assertSame(1, $rekap['lulus']);
        $this->assertSame(1, $rekap['tidakLulus']);
        $this->assertSame(2, $rekap['totalSiswa']);

        $peta = RekapKelulusanService::petaPerSiswa($this->semester);
        $this->assertTrue($peta[$this->siswa->id]);
        $this->assertFalse($peta[$siswa2->id]);
    }

    public function test_rekap_kelulusan_fallback_untuk_baris_lama_tanpa_is_lulus(): void
    {
        $this->semester->update(['status' => 'ditutup', 'is_aktif' => false]);
        SemesterSiswa::create([
            'semester_id' => $this->semester->id, 'siswa_id' => $this->siswa->id,
            'kelas_id' => $this->kelasA->id, 'kelas_reguler_id' => $this->kelasReguler1->id,
        ]);

        // Baris warisan: is_lulus null tapi sudah punya nilai
        RekapR2Akhir::create([
            'semester_id' => $this->semester->id, 'kelas_id' => $this->kelasA->id,
            'siswa_id' => $this->siswa->id, 'r2_harian' => 90, 'r2_penilaian' => 85,
            'r2_akhir' => 85, 'is_lulus' => null,
            'jumlah_indikator' => 3, 'jumlah_terisi' => 3, 'last_calculated' => now(),
        ]);

        $rekap = RekapKelulusanService::perSemester($this->semester);

        $this->assertSame(1, $rekap['lulus']);
        $this->assertSame(0, $rekap['tidakLulus']);
    }

    public function test_tutup_semester_mengunci_kkm_dan_riwayat_tanpa_silent_skip(): void
    {
        // Perpindahan tartil disetujui di semester berjalan
        PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasA->id,
            'kelas_baru_id' => $this->kelasB->id,
            'semester_id' => $this->semester->id,
            'jenis' => 'tartil', 'status' => 'disetujui',
            'alasan' => 'Naik tingkat',
            'approved_by' => $this->admin->id,
            'approved_at' => '2026-10-05 10:00:00',
            'created_at' => '2026-10-05 10:00:00',
        ]);

        $log = app(TutupSemesterService::class)->proses($this->semester, $this->admin->id);

        // KKM terkunci di baris semester
        $this->assertSame(80, $this->semester->fresh()->kkm);
        $this->assertContains('KKM dikunci (80)', $log);

        // Snapshot riwayat BENAR-BENAR tersimpan (regresi: dulu selalu diskip
        // diam-diam karena query kolom tanggal_pindah yang tidak ada)
        $snap = RekapRiwayatSemester::where('semester_id', $this->semester->id)
            ->where('siswa_id', $this->siswa->id)
            ->first();
        $this->assertNotNull($snap);
        $this->assertSame(1, $snap->jumlah_pindah_tartil);

        // Snapshot R2 ikut membawa is_lulus
        $this->assertDatabaseHas('rekap_r2_akhirs', [
            'semester_id' => $this->semester->id,
            'siswa_id' => $this->siswa->id,
        ]);
    }
}
