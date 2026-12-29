<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class MonitoringExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $userGuru;

    private Kelas $kelas;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $this->userGuru = User::create([
            'nama' => 'Ust. Test', 'email' => 'guru@tartil.id',
            'password' => bcrypt('guru123'), 'role' => 'guru', 'guru_id' => $guru->id,
        ]);

        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $this->kelas = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        $this->semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);

        $siswas = [];
        foreach ([['2526001', 'Siswa A'], ['2526002', 'Siswa B']] as [$nis, $nama]) {
            $siswas[] = Siswa::create([
                'nis' => $nis, 'nama' => $nama, 'no_hp' => '081111111111',
                'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
                'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
                'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
            ]);
        }

        // Jurnal di hari aktif (Senin-Kamis): Okt (2 tgl) & Nov (3 tgl), nilai variatif
        $jurnalData = [
            '2026-10-06' => ['B', 'C'],
            '2026-10-08' => ['C', 'K'],
            '2026-11-03' => ['B', 'B'],
            '2026-11-05' => ['K', 'C'],
            '2026-11-10' => ['B', 'K'],
        ];
        foreach ($jurnalData as $tanggal => $nilaiList) {
            foreach ($siswas as $i => $siswa) {
                JurnalHarian::create([
                    'semester_id' => $this->semester->id,
                    'kelas_id' => $this->kelas->id,
                    'guru_id' => $guru->id,
                    'siswa_id' => $siswa->id,
                    'tanggal' => $tanggal,
                    'penilaian' => $nilaiList[$i],
                ]);
            }
        }
    }

    private function loadSpreadsheet(string $routeName, array $params = []): Spreadsheet
    {
        $response = $this->actingAs($this->admin)->get(route($routeName, $params));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        return IOFactory::load($response->baseResponse->getFile()->getPathname());
    }

    private function sheetValues(Spreadsheet $spreadsheet): array
    {
        $values = [];
        foreach ($spreadsheet->getSheet(0)->toArray() as $row) {
            foreach ($row as $cell) {
                if ($cell !== null && $cell !== '') {
                    $values[] = (string) $cell;
                }
            }
        }

        return $values;
    }

    public function test_export_progress_jurnal_summary_semua_kelas(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.progress.jurnal.export', [
            'semester_id' => $this->semester->id,
        ]);

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('PROGRESS JURNAL — SEMUA KELAS', $values);
        $this->assertContains('BQ 1', $values);
        $this->assertContains('Ust. Test', $values);
    }

    public function test_export_progress_jurnal_detail_kelas(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.progress.jurnal.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('PROGRESS JURNAL — BQ 1', $values);
        $this->assertContains('2526001', $values);
        $this->assertContains('Siswa A', $values);
        $this->assertContains('2526002', $values);
        $this->assertContains('Siswa B', $values);
    }

    public function test_export_progress_absensi_summary_semua_kelas(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
        ]);

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('PROGRESS ABSENSI — SEMUA KELAS', $values);
        $this->assertContains('BQ 1', $values);
    }

    public function test_export_progress_absensi_detail_kelas(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('PROGRESS ABSENSI — BQ 1', $values);
        $this->assertContains('2526001', $values);
        $this->assertContains('Dinilai', $values);
    }

    public function test_export_monitoring_guru(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.monitoring.guru.export');

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('MONITORING GURU — PENGISIAN JURNAL', $values);
        $this->assertContains('Ust. Test', $values);
        $this->assertContains('BQ 1', $values);
    }

    public function test_export_jurnal_bulanan_semua_bulan(): void
    {
        $spreadsheet = $this->loadSpreadsheet('admin.jurnal-bulanan.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        $values = $this->sheetValues($spreadsheet);
        $this->assertContains('REKAP JURNAL — BQ 1', $values);
        $this->assertContains('Rencana', $values);
        // 5 pertemuan jurnal (2 Okt + 3 Nov) → 5 baris data dengan tanggal
        $sheet = $spreadsheet->getSheet(0);
        $tanggalCount = 0;
        foreach ($sheet->toArray() as $row) {
            if (isset($row[1]) && preg_match('#^\d{2}/\d{2}/\d{4}$#', (string) $row[1])) {
                $tanggalCount++;
            }
        }
        $this->assertSame(5, $tanggalCount);
    }

    public function test_export_jurnal_bulanan_per_bulan(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.jurnal-bulanan.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'bulan' => '11',
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'rekap_jurnal_bq_1_2026-11.xlsx',
            $response->headers->get('content-disposition')
        );
    }

    public function test_export_tanpa_semester_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.progress.jurnal.export'))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->get(route('admin.jurnal-bulanan.export'))
            ->assertSessionHas('error');
    }

    public function test_guru_tidak_bisa_akses_export(): void
    {
        foreach (['admin.progress.jurnal.export', 'admin.progress.absensi.export', 'admin.monitoring.guru.export'] as $routeName) {
            $this->actingAs($this->userGuru)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_progress_absensi_kelas_konsisten_dengan_tabel_per_siswa(): void
    {
        // Fixture: 2 siswa × 5 pertemuan, semua terisi B/C/K → 10 dari 10 entry.
        // Rumus lama (siswa × hari efektif teoritis ~130 hari) menampilkan ~4%
        // padahal tabel per siswa 100%. Basis baru = entry nyata → 100%.
        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        $this->assertContains('Terisi: 10 dari 10 slot (100%)', $this->sheetValues($spreadsheet));
    }

    public function test_persen_mutasi_dihitung_dari_pertemuan_sejak_masuk_bukan_hari_kerja(): void
    {
        // Regresi kasus "Abimana": siswa mutasi yang tanggal masuknya lebih awal
        // dari total pertemuan kelas. Rumus lama (hari kerja sejak tanggal masuk)
        // membuat penyebut melebihi pertemuan yang mungkin → persen terkunci rendah.
        $kelasReguler = KelasReguler::first();
        $guruId = $this->kelas->guru_id;

        $mutasi = Siswa::create([
            'nis' => '2526010', 'nama' => 'Siswa Mutasi', 'no_hp' => '081111111120',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => '2026-07-14',
            'tanggal_masuk_kelas_tartil' => '2026-12-20', 'status' => 'aktif',
        ]);

        // 2 pertemuan SETELAH tanggal masuk (Senin & Selasa, hari aktif)
        foreach (['2026-12-21', '2026-12-22'] as $tanggal) {
            JurnalHarian::create([
                'semester_id' => $this->semester->id,
                'kelas_id' => $this->kelas->id,
                'guru_id' => $guruId,
                'siswa_id' => $mutasi->id,
                'tanggal' => $tanggal,
                'penilaian' => 'B',
            ]);
        }

        $spreadsheet = $this->loadSpreadsheet('admin.progress.jurnal.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        foreach ($spreadsheet->getSheet(0)->toArray() as $row) {
            if (($row[1] ?? null) === '2526010') {
                // Penyebut = 2 pertemuan sejak masuk → 2/2 = 100% (bukan 2/4 hari kerja = 50%)
                $this->assertSame('Mutasi (target 2)', $row[3]);
                $this->assertSame('100%', $row[8]);

                return;
            }
        }

        $this->fail('Baris siswa mutasi tidak ditemukan di export progress jurnal.');
    }

    public function test_siswa_hantu_di_snapshot_tidak_muncul_di_progress(): void
    {
        // Siswa "hantu": anggota aktif kelas LAIN, tapi ada baris snapshot ke kelas ini
        // (sisa perpindahan yang tidak meng-update semester_siswa) + tidak punya jurnal.
        $kelasLain = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'status' => 'aktif',
        ]);
        $hantu = Siswa::create([
            'nis' => '2526003', 'nama' => 'Siswa Hantu', 'no_hp' => '081111111113',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id, 'kelas_tartil_id' => $kelasLain->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        SemesterSiswa::create([
            'semester_id' => $this->semester->id,
            'siswa_id' => $hantu->id,
            'kelas_id' => $this->kelas->id,
            'status_siswa' => 'aktif',
        ]);

        // Detail absensi: siswa hantu tidak muncul
        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);
        $values = $this->sheetValues($spreadsheet);
        $this->assertNotContains('Siswa Hantu', $values);

        // Ringkasan: jumlah siswa slot tidak ikut membengkak (tetap 2)
        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
        ]);
        foreach ($spreadsheet->getSheet(0)->toArray() as $row) {
            if (($row[1] ?? null) === 'BQ 1') {
                $this->assertEquals(2, $row[3]); // kolom Jml Siswa
                break;
            }
        }

        // Detail jurnal: siswa hantu juga tidak muncul
        $spreadsheet = $this->loadSpreadsheet('admin.progress.jurnal.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);
        $this->assertNotContains('Siswa Hantu', $this->sheetValues($spreadsheet));
    }

    public function test_siswa_pindah_keluar_dengan_jurnal_tetap_muncul(): void
    {
        // Siswa pindah keluar: kelas_tartil_id sudah di kelas lain, tapi punya
        // riwayat jurnal di kelas ini — historinya tidak boleh hilang.
        $kelasLain = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'status' => 'aktif',
        ]);
        $pindah = Siswa::create([
            'nis' => '2526004', 'nama' => 'Siswa Pindah', 'no_hp' => '081111111114',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id, 'kelas_tartil_id' => $kelasLain->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        JurnalHarian::create([
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'guru_id' => $this->kelas->guru_id,
            'siswa_id' => $pindah->id,
            'tanggal' => '2026-11-03',
            'penilaian' => 'B',
        ]);

        $spreadsheet = $this->loadSpreadsheet('admin.progress.absensi.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);
        $this->assertContains('Siswa Pindah', $this->sheetValues($spreadsheet));
    }
}
