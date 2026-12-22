<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class RekapNilaiExportAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $userGuru;

    private Kelas $kelas;

    private Semester $semester;

    private array $siswas;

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

        $this->siswas = [];
        foreach ([['2526001', 'Siswa A'], ['2526002', 'Siswa B']] as [$nis, $nama]) {
            $this->siswas[] = Siswa::create([
                'nis' => $nis, 'nama' => $nama, 'no_hp' => '081111111111',
                'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
                'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
                'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
            ]);
        }

        // Jurnal 2 bulan: Okt 2026 (2 tanggal) & Nov 2026 (3 tanggal), nilai variatif
        $jurnalData = [
            '2026-10-06' => ['B', 'C'],
            '2026-10-08' => ['C', 'K'],
            '2026-11-03' => ['B', 'B'],
            '2026-11-05' => ['K', 'C'],
            '2026-11-10' => ['B', 'K'],
        ];
        foreach ($jurnalData as $tanggal => $nilaiList) {
            foreach ($this->siswas as $i => $siswa) {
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

    private function exportDanBacaSpreadsheet(array $params): Spreadsheet
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.rekap-jurnal.export', $params));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $path = $response->baseResponse->getFile()->getPathname();

        return IOFactory::load($path);
    }

    public function test_halaman_rekap_guru_berjudul_rekap_nilai(): void
    {
        $this->actingAs($this->userGuru)
            ->get(route('guru.jurnal.rekap'))
            ->assertOk()
            ->assertSee('REKAP NILAI');
    }

    public function test_halaman_rekap_admin_berjudul_rekap_nilai(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.rekap-jurnal'))
            ->assertOk()
            ->assertSee('Rekap Nilai');
    }

    public function test_admin_export_per_bulan_satu_sheet(): void
    {
        $spreadsheet = $this->exportDanBacaSpreadsheet([
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'bulan' => '11',
        ]);

        $this->assertSame(['Nov 2026'], $spreadsheet->getSheetNames());

        // Sheet berisi 2 siswa + baris judul/summary
        $sheet = $spreadsheet->getSheet(0);
        $this->assertSame('REKAP NILAI', $sheet->getCell('A1')->getValue());
        // Kolom tanggal: Nov punya 3 tanggal jurnal (03, 05, 10)
        $this->assertEquals(3, $sheet->getCell('E7')->getValue());
        $this->assertEquals(5, $sheet->getCell('F7')->getValue());
        $this->assertEquals(10, $sheet->getCell('G7')->getValue());
    }

    public function test_admin_export_semua_bulan_multi_sheet(): void
    {
        $spreadsheet = $this->exportDanBacaSpreadsheet([
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
        ]);

        // 1 sheet per bulan yang punya jurnal, urut kronologis
        $this->assertSame(['Okt 2026', 'Nov 2026'], $spreadsheet->getSheetNames());
    }

    public function test_admin_export_per_bulan_nama_file_sesuai(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.rekap-jurnal.export', [
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'bulan' => '11',
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'rekap_nilai_bq_1_2026-11.xlsx',
            $response->headers->get('content-disposition')
        );
    }

    public function test_export_menolak_tanpa_semester_atau_kelas(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.rekap-jurnal.export'))
            ->assertSessionHas('error');
    }

    public function test_bulan_di_luar_rentang_semester_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.rekap-jurnal.export', [
                'semester_id' => $this->semester->id,
                'kelas_id' => $this->kelas->id,
                'bulan' => '02',
            ]))
            ->assertSessionHas('error');
    }

    public function test_guru_tidak_bisa_akses_export_admin(): void
    {
        $this->actingAs($this->userGuru)
            ->get(route('admin.rekap-jurnal.export', [
                'semester_id' => $this->semester->id,
                'kelas_id' => $this->kelas->id,
            ]))
            ->assertForbidden();
    }
}
