<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\RekapJurnalSemester;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditSemesterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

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
            'is_aktif' => false, 'status' => 'ditutup',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $guruKedua = GuruTartil::create([
            'nama' => 'Ust. Kedua', 'nip' => 'GT002', 'email' => 'guru2@tartil.id',
            'no_hp' => '081000000002', 'jenis_kelamin' => 'P', 'is_aktif' => true,
        ]);
        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $kelasA = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);
        $kelasB = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);
        // Kelas bernama DUPLIKAT dengan guru berbeda (kasus nyata di production)
        $kelasC = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Rabu', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guruKedua->id, 'status' => 'aktif',
        ]);

        foreach ([['2526001', 'Siswa Satu', $kelasA], ['2526002', 'Siswa Dua', $kelasB], ['2526003', 'Siswa Tiga', $kelasC]] as [$nis, $nama, $kelas]) {
            $siswa = Siswa::create([
                'nis' => $nis, 'nama' => $nama, 'no_hp' => '081111111111',
                'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
                'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
                'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
            ]);
            SemesterSiswa::create([
                'semester_id' => $this->semester->id, 'siswa_id' => $siswa->id,
                'kelas_id' => $kelas->id, 'kelas_reguler_id' => $kelasReguler->id,
            ]);
            RekapR2Akhir::create([
                'semester_id' => $this->semester->id, 'kelas_id' => $kelas->id,
                'siswa_id' => $siswa->id, 'r2_harian' => 90, 'r2_penilaian' => 85,
                'r2_akhir' => 85, 'is_lulus' => true,
                'jumlah_indikator' => 1, 'jumlah_terisi' => 1, 'last_calculated' => now(),
            ]);
            RekapJurnalSemester::create([
                'semester_id' => $this->semester->id, 'kelas_id' => $kelas->id,
                'siswa_id' => $siswa->id, 'guru_id' => $guru->id,
                'total_hari' => 60, 'count_b' => 50, 'count_c' => 8, 'count_k' => 2,
                'locked_at' => now(),
            ]);
        }
    }

    public function test_halaman_audit_menampilkan_pengelompokan_kelas_reguler_dan_tartil(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.audit-semester.index', [
                'ta' => '2026/2027',
                'semester_id' => $this->semester->id,
            ]))
            ->assertOk()
            ->assertSee('Siswa per Kelas Reguler')
            ->assertSee('Siswa per Kelas Tartil')
            // Dua kelas bernama sama ("BQ 1") tetap jadi grup TERPISAH,
            // dibedakan lewat nama guru pengampu pada labelnya
            ->assertSee('BQ 1 — Ust. Test')
            ->assertSee('BQ 1 — Ust. Kedua')
            ->assertSee('BQ 2')
            // Kelas reguler tetap tampil
            ->assertSee('1A')
            ->assertSee('Siswa Satu')
            ->assertSee('Siswa Dua')
            ->assertSee('Siswa Tiga');
    }
}
