<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasLibur;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JurnalPengingatTest extends TestCase
{
    use RefreshDatabase;

    private User $userGuru;

    private GuruTartil $guru;

    private Kelas $kelas;

    private Semester $semester;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $this->userGuru = User::create([
            'nama' => 'Ust. Test', 'email' => 'guru@tartil.id',
            'password' => bcrypt('guru123'), 'role' => 'guru', 'guru_id' => $this->guru->id,
        ]);

        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $this->kelas = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);

        $this->semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
    }

    private function isiJurnal(string $tanggal): void
    {
        JurnalHarian::create([
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'guru_id' => $this->guru->id,
            'siswa_id' => $this->siswa->id,
            'tanggal' => $tanggal,
            'penilaian' => 'B',
        ]);
    }

    public function test_kartu_pengingat_muncul_dan_akurat(): void
    {
        // Isi jurnal hanya untuk Senin 21 Des 2026
        $this->isiJurnal('2026-12-21');

        // Libur kelas pada Selasa 15 Des — tidak boleh masuk daftar terlewat
        KelasLibur::create([
            'kelas_id' => $this->kelas->id,
            'tanggal' => '2026-12-15',
            'keterangan' => 'Uji coba libur',
            'created_by' => $this->userGuru->id,
        ]);

        $response = $this->actingAs($this->userGuru)->get(route('guru.jurnal.index'));

        $response->assertOk();
        // Kartu pengingat tampil
        $response->assertSee('tanggal jurnal belum diisi');
        // Kamis 17 Des (belum diisi) ada sebagai tautan isi cepat
        $response->assertSee('tanggal=2026-12-17', false);
        // Senin 21 Des (sudah diisi) TIDAK ada di daftar
        $response->assertDontSee('tanggal=2026-12-21', false);
        // Selasa 15 Des (hari libur kelas) TIDAK ada di daftar
        $response->assertDontSee('tanggal=2026-12-15', false);
        // Sabtu 19 Des (hari nonaktif) TIDAK ada di daftar
        $response->assertDontSee('tanggal=2026-12-19', false);
    }

    public function test_kartu_pengingat_hilang_jika_semua_terisi(): void
    {
        // Kelas baru mulai hari ini: satu-satunya hari dalam rentang adalah
        // hari ini — isi jurnalnya sehingga tidak ada tanggal terlewat.
        // (date-independent: aman dijalankan kapan pun)
        $this->kelas->update(['tanggal_dimulai' => now()->toDateString()]);
        $this->isiJurnal(now()->toDateString());

        $this->actingAs($this->userGuru)
            ->get(route('guru.jurnal.index'))
            ->assertOk()
            ->assertDontSee('tanggal jurnal belum diisi');
    }
}
