<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\IndikatorPenilaian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\RekapKelulusanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RekapKelulusanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Semester $semesterBerjalan;

    private Kelas $kelas;

    private Siswa $siswaLulus;

    private Siswa $siswaTidakLulus;

    private Siswa $siswaBelumDinilai;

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
        $this->semesterBerjalan = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);
        $this->semesterGenap = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'nonaktif',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $this->kelas = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil 2026/2027',
            'semester_id' => $this->semesterBerjalan->id,
            'status' => 'aktif',
        ]);
        $indikator = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);

        foreach ([['2526001', 'Siswa Lulus'], ['2526002', 'Siswa Tidak Lulus'], ['2526003', 'Siswa Belum']] as [$nis, $nama]) {
            $siswa = Siswa::create([
                'nis' => $nis, 'nama' => $nama, 'no_hp' => '081111111111',
                'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
                'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
                'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
            ]);
            if ($nama === 'Siswa Lulus') {
                $this->siswaLulus = $siswa;
            } elseif ($nama === 'Siswa Tidak Lulus') {
                $this->siswaTidakLulus = $siswa;
            } else {
                $this->siswaBelumDinilai = $siswa;
            }
        }

        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $this->siswaLulus->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 85,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $this->siswaTidakLulus->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 60,
        ]);
        // siswaBelumDinilai: tanpa baris nilai
    }

    public function test_service_rekap_kelulusan_semester_berjalan(): void
    {
        $k = RekapKelulusanService::perSemester($this->semesterBerjalan);

        $this->assertTrue($k['adaData']);
        $this->assertSame(1, $k['lulus']);
        $this->assertSame(1, $k['tidakLulus']);
        $this->assertSame(1, $k['belumDinilai']);
        $this->assertSame(2, $k['totalDinilai']);
        $this->assertSame(3, $k['totalSiswa']);
    }

    public function test_semester_ditutup_memakai_snapshot_roster(): void
    {
        $semesterDitutup = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'ditutup',
        ]);
        // Hanya 2 siswa tercatat di snapshot semester ditutup
        SemesterSiswa::create(['semester_id' => $semesterDitutup->id, 'siswa_id' => $this->siswaLulus->id]);
        SemesterSiswa::create(['semester_id' => $semesterDitutup->id, 'siswa_id' => $this->siswaTidakLulus->id]);
        PenilaianRaporInternal::create([
            'nama' => 'Penilaian Genap', 'semester_id' => $semesterDitutup->id, 'status' => 'selesai',
        ]);

        $k = RekapKelulusanService::perSemester($semesterDitutup);

        // Penilaian ada tapi tidak ada nilai → semua siswa snapshot = belum dinilai
        $this->assertTrue($k['adaData']);
        $this->assertSame(0, $k['lulus']);
        $this->assertSame(2, $k['belumDinilai']);
        $this->assertSame(2, $k['totalSiswa']);
    }

    public function test_statistik_memuat_kelulusan_per_semester_dan_ta(): void
    {
        $data = $this->actingAs($this->admin)
            ->getJson(route('admin.statistik.data'))
            ->json();

        // Indeks: 2024/2025 Ganjil(0), Genap(1), 2025/2026 Ganjil(2), Genap(3), 2026/2027 Ganjil(4), Genap(5)
        $this->assertSame(1, $data['lulusSemester'][4]);
        $this->assertSame(1, $data['tidakLulusSemester'][4]);
        $this->assertSame(1, $data['perTA']['2026/2027']['lulus']);
        $this->assertSame(1, $data['perTA']['2026/2027']['tidakLulus']);

        $this->actingAs($this->admin)
            ->get(route('admin.statistik.index'))
            ->assertOk()
            ->assertSee('Siswa Lulus (KKM 80)')
            ->assertSee('Kelulusan per Semester');
    }

    public function test_pindah_tartil_menampilkan_hasil_semester_sebelumnya(): void
    {
        $kelasTujuan = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'status' => 'aktif',
        ]);

        // Tutup semester berjalan agar jadi "semester sebelumnya yang ditutup"
        $this->semesterBerjalan->update(['status' => 'ditutup', 'is_aktif' => false]);

        $this->actingAs($this->admin)
            ->get(route('admin.perpindahan-tartil.admin', [
                'kelas_asal_id' => $this->kelas->id,
                'kelas_tujuan_id' => $kelasTujuan->id,
            ]))
            ->assertOk()
            ->assertSee('LULUS')
            ->assertSee('TIDAK LULUS')
            ->assertSee('Belum Dinilai')
            // Kartu ringkasan menampilkan nama guru kelas asal agar tidak ambigu
            ->assertSee('Guru: Ust. Test');
    }
}
