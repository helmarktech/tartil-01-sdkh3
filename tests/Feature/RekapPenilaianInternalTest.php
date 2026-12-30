<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\IndikatorPenilaian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RekapPenilaianInternalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $userGuru;

    private Kelas $kelas;

    private PenilaianRaporInternal $penilaian;

    private IndikatorPenilaian $indikator1;

    private IndikatorPenilaian $indikator2;

    private Siswa $siswaA;

    private Siswa $siswaB;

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

        $semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);

        $this->penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil 2026/2027',
            'semester_id' => $semester->id,
            'status' => 'aktif',
        ]);

        $this->indikator1 = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);
        $this->indikator2 = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Kelancaran', 'urutan' => 2,
        ]);

        $this->siswaA = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        $this->siswaB = Siswa::create([
            'nis' => '2526002', 'nama' => 'Siswa B', 'no_hp' => '081111111112',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);

        // Siswa A: Tajwid 80, Kelancaran 90 → R2 = 85
        PenilaianRaporNilai::create([
            'penilaian_id' => $this->penilaian->id, 'siswa_id' => $this->siswaA->id,
            'indikator_penilaian_id' => $this->indikator1->id, 'nilai' => 80,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $this->penilaian->id, 'siswa_id' => $this->siswaA->id,
            'indikator_penilaian_id' => $this->indikator2->id, 'nilai' => 90,
        ]);
        // Siswa B: hanya Tajwid 60 → R2 = 60
        PenilaianRaporNilai::create([
            'penilaian_id' => $this->penilaian->id, 'siswa_id' => $this->siswaB->id,
            'indikator_penilaian_id' => $this->indikator1->id, 'nilai' => 60,
        ]);
    }

    public function test_admin_rekap_nilai_menampilkan_grid_dan_rata_rata(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.penilaian-rapor-internal.rekap-nilai', [
                'penilaian_id' => $this->penilaian->id,
                'kelas_id' => $this->kelas->id,
            ]))
            ->assertOk()
            ->assertSee('Rekap Nilai Penilaian Internal')
            ->assertSee('Tajwid')
            ->assertSee('Kelancaran')
            ->assertSee('RATA-RATA')
            ->assertSee('LULUS')
            ->assertSee('TIDAK LULUS')
            ->assertViewHas('rekapData', function ($rekapData) {
                return $rekapData[$this->siswaA->id]['r2_penilaian'] == 85
                    && $rekapData[$this->siswaA->id]['r2_akhir'] == 85
                    && $rekapData[$this->siswaA->id]['lulus'] === true
                    && $rekapData[$this->siswaB->id]['r2_penilaian'] == 60
                    && $rekapData[$this->siswaB->id]['lulus'] === false;
            });
    }

    public function test_admin_rekap_nilai_export_excel(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.penilaian-rapor-internal.rekap-nilai.export', [
                'penilaian_id' => $this->penilaian->id,
                'kelas_id' => $this->kelas->id,
            ]));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $spreadsheet->getSheet(0);

        $this->assertSame('REKAP NILAI PENILAIAN INTERNAL', $sheet->getCell('A1')->getValue());

        // Header memuat nama indikator + kolom ringkasan
        $nilaiCells = [];
        foreach ($sheet->toArray() as $row) {
            foreach ($row as $cell) {
                if ($cell !== null && $cell !== '') {
                    $nilaiCells[] = (string) $cell;
                }
            }
        }
        $this->assertContains('Tajwid', $nilaiCells);
        $this->assertContains('Kelancaran', $nilaiCells);
        $this->assertContains('Siswa A', $nilaiCells);
        // Guru pengampu kelas ikut tercantum di sub-judul & kolom Guru
        $this->assertStringContainsString('Ust. Test', implode(' | ', $nilaiCells));
        $this->assertContains('RATA-RATA', $nilaiCells);
        // R2 Siswa A = 85 tampil di sheet
        $this->assertContains('85', array_map('strval', $nilaiCells));
        // Keterangan LULUS/TIDAK LULUS + header KKM tercantum
        $this->assertContains('LULUS', $nilaiCells);
        $this->assertContains('TIDAK LULUS', $nilaiCells);
        $this->assertContains('Keterangan (KKM 80)', $nilaiCells);
    }

    public function test_guru_rekap_nilai_tetap_berfungsi_setelah_refactor(): void
    {
        $this->actingAs($this->userGuru)
            ->get(route('guru.penilaian-rapor.rekap', ['kelas_id' => $this->kelas->id]))
            ->assertOk()
            ->assertSee('Rekap Nilai Rapor')
            ->assertSee('Tajwid')
            ->assertViewHas('rekapData', fn ($rekapData) => $rekapData[$this->siswaA->id]['r2_akhir'] == 85);
    }
}
