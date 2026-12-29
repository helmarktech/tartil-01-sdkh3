<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\HafalanTahfidz;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahfidzGuruTest extends TestCase
{
    use RefreshDatabase;

    private User $userGuru1;

    private User $userGuru2;

    private GuruTartil $guru1;

    private GuruTartil $guru2;

    private Kelas $kelas1;

    private Kelas $kelas2;

    private KelasReguler $kelasReguler;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru1 = GuruTartil::create([
            'nama' => 'Guru Satu', 'nip' => 'GT001', 'email' => 'guru1@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->guru2 = GuruTartil::create([
            'nama' => 'Guru Dua', 'nip' => 'GT002', 'email' => 'guru2@tartil.id',
            'no_hp' => '081000000002', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->userGuru1 = User::create([
            'nama' => 'Guru Satu', 'email' => 'guru1@tartil.id',
            'password' => bcrypt('guru123'), 'role' => 'guru', 'guru_id' => $this->guru1->id,
        ]);
        $this->userGuru2 = User::create([
            'nama' => 'Guru Dua', 'email' => 'guru2@tartil.id',
            'password' => bcrypt('guru123'), 'role' => 'guru', 'guru_id' => $this->guru2->id,
        ]);

        $this->kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $this->kelas1 = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru1->id, 'status' => 'aktif',
        ]);
        $this->kelas2 = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru2->id, 'status' => 'aktif',
        ]);

        $this->semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);
    }

    private function buatSiswa(string $nis, string $nama, Kelas $kelas): Siswa
    {
        return Siswa::create([
            'nis' => $nis, 'nama' => $nama, 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $this->kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
    }

    public function test_rekap_per_kelas_urut_alfabet_konsisten_dengan_jurnal(): void
    {
        // Sengaja dibuat tidak berurutan — rekap harus tampil alfabet
        $this->buatSiswa('2526001', 'Zahra Amelia', $this->kelas1);
        $this->buatSiswa('2526002', 'Bima Sakti', $this->kelas1);
        $this->buatSiswa('2526003', 'Alya Rahma', $this->kelas1);

        $rekap = HafalanTahfidz::rekapPerKelas($this->kelas1->id, $this->semester->id);

        $this->assertSame(
            ['Alya Rahma', 'Bima Sakti', 'Zahra Amelia'],
            collect($rekap['perSiswa'])->pluck('siswa.nama')->values()->all()
        );
    }

    public function test_guru_dapat_menghapus_setoran_siswa_kelasnya(): void
    {
        $siswa = $this->buatSiswa('2526001', 'Alya Rahma', $this->kelas1);
        $hafalan = HafalanTahfidz::create([
            'siswa_id' => $siswa->id, 'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas1->id, 'juz' => 30,
            'ayat_mulai' => 1, 'status' => 'hafal', 'kualitas' => 'mumtaz',
            'tanggal_hafalan' => now()->toDateString(), 'created_by' => $this->guru1->id,
        ]);

        $this->actingAs($this->userGuru1)
            ->delete(route('guru.tahfidz.hafalan.destroy', $hafalan))
            ->assertRedirect(route('guru.tahfidz.detail-siswa', $siswa->id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('hafalan_tahfidzs', ['id' => $hafalan->id]);
    }

    public function test_guru_tidak_bisa_menghapus_setoran_kelas_lain(): void
    {
        $siswaLain = $this->buatSiswa('2526002', 'Bima Sakti', $this->kelas2);
        $hafalan = HafalanTahfidz::create([
            'siswa_id' => $siswaLain->id, 'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas2->id, 'juz' => 1,
            'ayat_mulai' => 1, 'status' => 'hafal', 'kualitas' => 'mumtaz',
            'tanggal_hafalan' => now()->toDateString(), 'created_by' => $this->guru2->id,
        ]);

        $this->actingAs($this->userGuru1)
            ->delete(route('guru.tahfidz.hafalan.destroy', $hafalan))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('hafalan_tahfidzs', ['id' => $hafalan->id]);
    }

    public function test_halaman_detail_siswa_menampilkan_tombol_hapus(): void
    {
        $siswa = $this->buatSiswa('2526001', 'Alya Rahma', $this->kelas1);
        HafalanTahfidz::create([
            'siswa_id' => $siswa->id, 'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas1->id, 'juz' => 30,
            'ayat_mulai' => 1, 'status' => 'hafal', 'kualitas' => 'mumtaz',
            'tanggal_hafalan' => now()->toDateString(), 'created_by' => $this->guru1->id,
        ]);

        $this->actingAs($this->userGuru1)
            ->get(route('guru.tahfidz.detail-siswa', $siswa))
            ->assertOk()
            ->assertSee('guru/tahfidz/hafalan', false)
            ->assertSee('Hapus setoran', false);
    }
}
