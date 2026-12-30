<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\IndikatorPenilaian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KopSuratRapor;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaporSiswaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rapor_pdf_siswa_semester_ditutup(): void
    {
        TahunAjaran::create([
            'nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30', 'status' => 'aktif',
        ]);
        $semesterDitutup = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => false, 'status' => 'ditutup', 'kkm' => 80,
        ]);
        Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => true, 'status' => 'aktif',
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
        $siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa Uji', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        RekapR2Akhir::create([
            'semester_id' => $semesterDitutup->id, 'kelas_id' => $kelas->id,
            'siswa_id' => $siswa->id, 'r2_harian' => 90, 'r2_penilaian' => 85,
            'r2_akhir' => 85, 'is_lulus' => true,
            'jumlah_indikator' => 3, 'jumlah_terisi' => 3, 'last_calculated' => now(),
        ]);
        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil', 'semester_id' => $semesterDitutup->id, 'status' => 'selesai',
        ]);
        $indikator = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $siswa->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 85,
        ]);
        KopSuratRapor::create([
            'judul' => 'LAPORAN HASIL BELAJAR', 'sub_judul' => 'Program Tartil',
            'nama_sekolah' => 'SD Khadijah 3', 'is_default' => true,
            'kepala_sekolah' => 'Kepsek Test',
        ]);

        $response = $this->actingAs($siswa, 'siswa')
            ->get(route('siswa.rapor', ['semester_id' => $semesterDitutup->id]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_halaman_nilai_siswa_dengan_semester_ditutup(): void
    {
        TahunAjaran::create([
            'nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30', 'status' => 'aktif',
        ]);
        $semesterDitutup = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => false, 'status' => 'ditutup', 'kkm' => 80,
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
        $siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa Uji', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        RekapR2Akhir::create([
            'semester_id' => $semesterDitutup->id, 'kelas_id' => $kelas->id,
            'siswa_id' => $siswa->id, 'r2_harian' => 90, 'r2_penilaian' => 85,
            'r2_akhir' => 85, 'is_lulus' => true,
            'jumlah_indikator' => 3, 'jumlah_terisi' => 3, 'last_calculated' => now(),
        ]);

        $this->actingAs($siswa, 'siswa')
            ->get(route('siswa.nilai'))
            ->assertOk()
            ->assertSee('LULUS')
            ->assertSee('85');
    }
}
