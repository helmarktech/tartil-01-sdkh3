<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KopSuratRapor;
use App\Models\PenilaianRaporNilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Skala predikat rapor (dari formula skala 0-10):
 * <=77 BELUM TERCAPAI, <=82 CUKUP BAIK, <=87 BAIK,
 * <=92 SANGAT BAIK, >92 ISTIMEWA. KKM kenaikan jenjang tetap 80.
 */
class PredikatRaporTest extends TestCase
{
    use RefreshDatabase;

    public function test_ambang_predikat_sesuai_formula(): void
    {
        $kasus = [
            0 => 'BELUM TERCAPAI',
            60 => 'BELUM TERCAPAI',
            77 => 'BELUM TERCAPAI',
            78 => 'CUKUP BAIK',
            82 => 'CUKUP BAIK',
            83 => 'BAIK',
            87 => 'BAIK',
            88 => 'SANGAT BAIK',
            92 => 'SANGAT BAIK',
            93 => 'ISTIMEWA',
            100 => 'ISTIMEWA',
        ];

        foreach ($kasus as $nilai => $predikat) {
            $this->assertSame($predikat, PenilaianRaporNilai::predikat($nilai), "Nilai {$nilai}");
        }
    }

    public function test_rapor_pdf_memakai_predikat_baru_dan_kkm_80(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();
        $kop = KopSuratRapor::nullSafe();
        $penilaian = (object) ['semester' => $semester];

        $rekap = [
            'is_mutasi' => false,
            'tanggal_masuk_kelas_tartil' => null,
            'nilai_per_indikator' => [1 => ['nama' => 'Tajwid', 'nilai' => 95]],
            'r2_harian' => 0,
            'r2_penilaian' => 85,
            'r2_akhir' => 85,
        ];

        $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();

        // Predikat baru: 85 → BAIK, indikator 95 → ISTIMEWA
        $this->assertStringContainsString('BAIK', $html);
        $this->assertStringContainsString('ISTIMEWA', $html);
        $this->assertStringNotContainsString('Amat Baik', $html);

        // KKM 80: nilai 85 → berhak lanjut jenjang
        $this->assertStringContainsString('berhak melanjutkan pembelajaran pada jenjang pembelajaran tartil berikutnya', $html);

        // Nilai 79 (< KKM 80) → tetap di jenjang sama, predikat CUKUP BAIK
        $rekap['r2_akhir'] = 79;
        $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();
        $this->assertStringContainsString('CUKUP BAIK', $html);
        $this->assertStringContainsString('tetap melanjutkan pembelajaran pada jenjang pembelajaran tartil yang sama untuk pemantapan', $html);
    }

    private function buatSiswaKelasSemester(): array
    {
        TahunAjaran::create([
            'nama' => now()->year.'/'.(now()->year + 1),
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(9)->endOfMonth()->toDateString(),
            'status' => 'aktif',
        ]);

        $semester = Semester::create([
            'tahun_ajaran' => now()->year.'/'.(now()->year + 1),
            'jenis' => 'ganjil',
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->endOfMonth()->toDateString(),
            'is_aktif' => true,
            'status' => 'aktif',
        ]);

        KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $kelas = Kelas::create([
            'nama' => 'Tartil A', 'jenis' => 'Tartil', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        $siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id,
            'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => now()->subMonths(3)->toDateString(), 'status' => 'aktif',
        ]);

        return [$siswa, $kelas, $semester];
    }
}
