<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\HafalanTahfidz;
use App\Models\JurnalHarian;
use App\Models\JuzSurat;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\Surat;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatistikDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Semester $semesterDitutup;

    private Semester $semesterBerjalan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        TahunAjaran::create([
            'nama' => '2025/2026',
            'tanggal_mulai' => '2025-07-01',
            'tanggal_selesai' => '2026-06-30',
            'status' => 'ditutup',
        ]);
        $this->semesterDitutup = Semester::create([
            'tahun_ajaran' => '2025/2026', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2025-07-01', 'tanggal_selesai' => '2025-12-20',
            'is_aktif' => false, 'status' => 'ditutup',
        ]);

        TahunAjaran::create([
            'nama' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'status' => 'aktif',
        ]);
        $this->semesterBerjalan = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);
        Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'nonaktif',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $kelas = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        // 3 siswa aktif di semester berjalan + jurnal 2 hari (Senin & Selasa)
        $siswaIds = [];
        foreach (['2526001', '2526002', '2526003'] as $i => $nis) {
            $siswa = Siswa::create([
                'nis' => $nis, 'nama' => 'Siswa '.$i, 'no_hp' => '081111111111',
                'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
                'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
                'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
            ]);
            $siswaIds[] = $siswa->id;
            foreach (['2026-12-21', '2026-12-22'] as $tanggal) {
                JurnalHarian::create([
                    'semester_id' => $this->semesterBerjalan->id,
                    'kelas_id' => $kelas->id,
                    'guru_id' => $guru->id,
                    'siswa_id' => $siswa->id,
                    'tanggal' => $tanggal,
                    'penilaian' => 'B',
                ]);
            }
        }

        // Snapshot semester ditutup: 2 siswa pertama (rekaman historis)
        foreach (array_slice($siswaIds, 0, 2) as $siswaId) {
            SemesterSiswa::create([
                'semester_id' => $this->semesterDitutup->id,
                'siswa_id' => $siswaId,
                'status_siswa' => 'aktif',
            ]);
        }

        // Mapping juz_surats minimal: Juz 30 = Surat X (2 ayat)
        $surat = Surat::create([
            'nama' => 'Al-Ikhlas', 'nama_latin' => 'Al-Ikhlas',
            'jumlah_ayat' => 2, 'jenis' => 'makkiyah', 'urutan' => 112,
        ]);
        JuzSurat::create([
            'juz' => 30, 'surat_id' => $surat->id,
            'ayat_mulai' => 1, 'ayat_selesai' => 2, 'total_ayat' => 2,
        ]);

        // Siswa pertama: tuntas Juz 30 (ayat 1 + ayat 2) di semester berjalan
        foreach ([1, 2] as $ayat) {
            HafalanTahfidz::create([
                'siswa_id' => $siswaIds[0],
                'semester_id' => $this->semesterBerjalan->id,
                'kelas_id' => $kelas->id,
                'surat_id' => $surat->id,
                'juz' => 30,
                'ayat_mulai' => $ayat,
                'ayat_selesai' => $ayat,
                'status' => 'hafal',
                'tanggal_hafalan' => '2026-12-21',
            ]);
        }
        // Siswa kedua: tuntas Juz 30 di semester ditutup (ikut kumulatif ke TA berjalan)
        HafalanTahfidz::create([
            'siswa_id' => $siswaIds[1],
            'semester_id' => $this->semesterDitutup->id,
            'kelas_id' => $kelas->id,
            'surat_id' => $surat->id,
            'juz' => 30,
            'ayat_mulai' => 1,
            'ayat_selesai' => 2,
            'status' => 'hafal',
            'tanggal_hafalan' => '2025-11-10',
        ]);
    }

    public function test_api_statistik_semester_berjalan_pakai_data_live(): void
    {
        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.statistik.data'))
            ->assertOk();

        $data = $response->json();

        $this->assertSame(['2024/2025', '2025/2026', '2026/2027'], $data['taLabels']);
        $this->assertSame('2026/2027 Ganjil', $data['semesterLabels'][4]);

        // Semester ditutup: pakai snapshot (2). Semester berjalan: live (3), BUKAN snapshot (0).
        $this->assertSame(2, $data['siswa'][2]);
        $this->assertSame(3, $data['siswa'][4]);

        // Rata mengaji semester berjalan dihitung live: 2 hari per siswa (bukan 0)
        $this->assertEquals(2.0, $data['jurnalHari'][4]);
        // Semester ditutup tanpa rekap snapshot tetap 0
        $this->assertEquals(0, $data['jurnalHari'][2]);

        // Ringkasan per TA
        $this->assertSame(3, $data['perTA']['2026/2027']['totalSiswa']);
        $this->assertEquals(2.0, $data['perTA']['2026/2027']['rataMengaji']);
        $this->assertSame(2, $data['perTA']['2025/2026']['totalSiswa']);

        // Hafalan per TA (perbandingan): tuntas = cakupan 100% ayat via juz_surats.
        // TA berjalan: 2 pasangan tuntas (2 siswa × Juz 30) — kumulatif memuat
        // tuntas dari TA ditutup. TA ditutup: 1 pasangan tuntas.
        $this->assertSame(2, $data['hafalanTA']['2026/2027']['setoran']);
        $this->assertSame(1, $data['hafalanTA']['2026/2027']['siswaPenyetor']);
        $this->assertSame(2, $data['hafalanTA']['2026/2027']['juzTuntas']);
        $this->assertSame(2, $data['hafalanTA']['2026/2027']['siswaTuntas']);
        $this->assertEquals(1.0, $data['hafalanTA']['2026/2027']['rataJuzTuntas']);
        $this->assertSame(1, $data['hafalanTA']['2025/2026']['juzTuntas']);
        $this->assertSame(1, $data['hafalanTA']['2025/2026']['siswaTuntas']);
    }

    public function test_halaman_statistik_menampilkan_perbandingan(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.statistik.index'))
            ->assertOk()
            ->assertSee('Perbandingan Ringkasan per Tahun Ajaran')
            ->assertSee('Juz Tuntas per Tahun Ajaran')
            ->assertSee('Perbandingan Munaqosyah per TA');
    }

    public function test_dashboard_admin_menampilkan_total_live(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['total_siswa'] === 3
                && $stats['total_guru'] === 1
                && $stats['total_kelas'] === 1);
    }
}
