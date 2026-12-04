<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\HafalanTahfidz;
use App\Models\JuzSurat;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KopSuratRapor;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Surat;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Poin C Capaian Hafalan Siswa pada rapor PDF:
 * - Setoran berstatus 'hafal' pada semester rapor, dipisah per juz.
 * - Hanya kelas yang dipilih admin lewat Setting Capaian Kelas.
 */
class CapaianHafalanRaporTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Semester $semester;

    private Kelas $kelas;

    private Kelas $kelasLain;

    private Siswa $siswa;

    private Surat $suratNaba;

    private Surat $suratNaziat;

    private Surat $suratFatihah;

    protected function setUp(): void
    {
        parent::setUp();

        TahunAjaran::create([
            'nama' => now()->year.'/'.(now()->year + 1),
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(9)->endOfMonth()->toDateString(),
            'status' => 'aktif',
        ]);

        $this->semester = Semester::create([
            'tahun_ajaran' => now()->year.'/'.(now()->year + 1),
            'jenis' => 'ganjil',
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->endOfMonth()->toDateString(),
            'is_aktif' => true,
            'status' => 'aktif',
        ]);

        KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $this->kelas = Kelas::create([
            'nama' => 'Tahfidz A', 'jenis' => 'Tahfidz', 'mata_pelajaran' => 'Tahfidz',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);
        $this->kelasLain = Kelas::create([
            'nama' => 'Tartil B', 'jenis' => 'Tartil', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id,
            'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => now()->subMonths(3)->toDateString(), 'status' => 'aktif',
        ]);

        $this->suratNaba = Surat::create(['nama' => 'An-Naba', 'nama_latin' => "An-Naba'", 'jumlah_ayat' => 40, 'jenis' => 'makkiyah', 'urutan' => 78]);
        $this->suratNaziat = Surat::create(['nama' => 'An-Naziat', 'nama_latin' => "An-Nazi'at", 'jumlah_ayat' => 46, 'jenis' => 'makkiyah', 'urutan' => 79]);
        $this->suratFatihah = Surat::create(['nama' => 'Al-Fatihah', 'nama_latin' => 'Al-Fatihah', 'jumlah_ayat' => 7, 'jenis' => 'makkiyah', 'urutan' => 1]);
    }

    private function setoran(array $attr): HafalanTahfidz
    {
        return HafalanTahfidz::create(array_merge([
            'siswa_id' => $this->siswa->id,
            'semester_id' => $this->semester->id,
            'kelas_id' => $this->kelas->id,
            'juz' => 30,
            'ayat_mulai' => 1,
            'ayat_selesai' => 20,
            'status' => 'hafal',
            'kualitas' => 'mumtaz',
            'tanggal_hafalan' => now()->subDays(5)->toDateString(),
        ], $attr));
    }

    private function renderRapor($capaian): string
    {
        $kop = KopSuratRapor::nullSafe();
        $penilaian = (object) ['semester' => $this->semester];
        $siswa = $this->siswa;
        $kelas = $this->kelas;
        $rekap = [
            'is_mutasi' => false,
            'tanggal_masuk_kelas_tartil' => null,
            'nilai_per_indikator' => [],
            'r2_harian' => 0,
            'r2_penilaian' => 85,
            'r2_akhir' => 85,
            'capaian_hafalan' => $capaian,
        ];

        return view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();
    }

    // ==================== SETTING CAPAIAN KELAS ====================

    public function test_admin_setting_capaian_kelas_hanya_mengaktifkan_kelas_terpilih(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.penilaian-rapor-internal.capaian-kelas'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->post(route('admin.penilaian-rapor-internal.capaian-kelas.simpan'), [
                'kelas_ids' => [$this->kelas->id],
            ])
            ->assertSessionHas('success');

        $this->assertTrue($this->kelas->fresh()->tampil_capaian_hafalan);
        $this->assertFalse($this->kelasLain->fresh()->tampil_capaian_hafalan);

        // Kosongkan pilihan → semua kelas nonaktif
        $this->actingAs($this->admin)
            ->post(route('admin.penilaian-rapor-internal.capaian-kelas.simpan'), []);
        $this->assertFalse($this->kelas->fresh()->tampil_capaian_hafalan);
    }

    // ==================== HELPER CAPAIAN ====================

    public function test_capaian_hanya_status_hafal_semester_ini_dan_per_juz(): void
    {
        $this->setoran(['surat_id' => $this->suratNaba->id, 'juz' => 30]);
        $this->setoran(['surat_id' => $this->suratNaziat->id, 'juz' => 30]);
        $this->setoran(['surat_id' => $this->suratFatihah->id, 'juz' => 1, 'ayat_selesai' => 7]);
        $this->setoran(['surat_id' => $this->suratNaba->id, 'juz' => 29, 'status' => 'setengah_hafal']); // bukan hafal → tidak masuk
        $this->setoran(['surat_id' => $this->suratNaba->id, 'juz' => 28, 'semester_id' => null, 'tanggal_hafalan' => now()->subYears(2)->toDateString()]); // semester lain → tidak masuk
        // Data lama tanpa semester_id tapi tanggal dalam semester → tetap masuk
        $this->setoran(['surat_id' => $this->suratNaba->id, 'juz' => 2, 'semester_id' => null, 'tanggal_hafalan' => now()->subDays(10)->toDateString()]);

        $capaian = HafalanTahfidz::capaianHafalPerJuzSemester($this->siswa->id, $this->semester);

        $this->assertSame([1, 2, 30], array_keys($capaian));
        $this->assertCount(2, $capaian[30]['surats']);
        $this->assertFalse($capaian[30]['tuntas']); // baru sebagian ayat
        $this->assertSame("An-Naba'", $capaian[30]['surats'][0]['nama']);
        $this->assertFalse($capaian[30]['surats'][0]['tuntas']);
        $this->assertSame('1-20', $capaian[30]['surats'][0]['ayat']);
        // Al-Fatihah 1-7 = seluruh ayat → surat tuntas
        $this->assertTrue($capaian[1]['surats'][0]['tuntas']);
        $this->assertSame('Tuntas', $capaian[1]['surats'][0]['ayat']);
        $this->assertArrayNotHasKey(29, $capaian);
        $this->assertArrayNotHasKey(28, $capaian);
    }

    public function test_setoran_berulang_surat_sama_digabung_dan_juz_tuntas(): void
    {
        // Mapping juz 30: 2 surat lengkap
        JuzSurat::create(['juz' => 30, 'surat_id' => $this->suratNaba->id, 'ayat_mulai' => 1, 'ayat_selesai' => 40, 'total_ayat' => 40]);
        JuzSurat::create(['juz' => 30, 'surat_id' => $this->suratNaziat->id, 'ayat_mulai' => 1, 'ayat_selesai' => 46, 'total_ayat' => 46]);

        // An-Naba' disetor dua kali (1-20 dan 21-40) → digabung jadi satu surat tuntas
        $this->setoran(['surat_id' => $this->suratNaba->id, 'ayat_mulai' => 1, 'ayat_selesai' => 20]);
        $this->setoran(['surat_id' => $this->suratNaba->id, 'ayat_mulai' => 21, 'ayat_selesai' => 40]);
        // An-Nazi'at lengkap sekali setor
        $this->setoran(['surat_id' => $this->suratNaziat->id, 'ayat_mulai' => 1, 'ayat_selesai' => 46]);

        $capaian = HafalanTahfidz::capaianHafalPerJuzSemester($this->siswa->id, $this->semester);

        // Hanya satu entri per surat (bukan per setoran)
        $this->assertCount(2, $capaian[30]['surats']);
        $this->assertTrue($capaian[30]['surats'][0]['tuntas']);
        $this->assertTrue($capaian[30]['surats'][1]['tuntas']);

        // Seluruh surat & ayat juz 30 hafal → juz tuntas
        $this->assertTrue($capaian[30]['tuntas']);

        // Rapor menampilkan "Tuntas menghafal" untuk juz tersebut
        $html = $this->renderRapor($capaian);
        $this->assertStringContainsString('Tuntas menghafal', $html);
        $this->assertStringContainsString('Juz 30', $html);
    }

    public function test_juz_belum_tuntas_bila_masih_ada_ayat_tersisa(): void
    {
        JuzSurat::create(['juz' => 30, 'surat_id' => $this->suratNaba->id, 'ayat_mulai' => 1, 'ayat_selesai' => 40, 'total_ayat' => 40]);

        // Hanya 20 dari 40 ayat → belum tuntas
        $this->setoran(['surat_id' => $this->suratNaba->id, 'ayat_mulai' => 1, 'ayat_selesai' => 20]);

        $capaian = HafalanTahfidz::capaianHafalPerJuzSemester($this->siswa->id, $this->semester);

        $this->assertFalse($capaian[30]['tuntas']);
        $this->assertFalse($capaian[30]['surats'][0]['tuntas']);
    }

    // ==================== TAMPILAN RAPOR ====================

    public function test_rapor_menampilkan_poin_c_per_juz_untuk_kelas_terpilih(): void
    {
        $html = $this->renderRapor([
            30 => [
                'tuntas' => false,
                'surats' => [
                    ['nama' => "An-Naba'", 'tuntas' => false, 'ayat' => '1-20'],
                    ['nama' => "An-Nazi'at", 'tuntas' => true, 'ayat' => 'Tuntas'],
                ],
            ],
            1 => [
                'tuntas' => true,
                'surats' => [],
            ],
        ]);

        $this->assertStringContainsString('C. Capaian Hafalan Siswa', $html);
        $this->assertStringContainsString('Juz 30', $html);
        $this->assertStringContainsString('Juz 1', $html);
        $this->assertStringContainsString('ayat 1-20', $html);
        $this->assertStringContainsString('Tuntas menghafal', $html);
        $this->assertStringContainsString('2 surat', $html); // keterangan juz 30
    }

    public function test_rapor_tanpa_poin_c_jika_kelas_tidak_dipilih(): void
    {
        $html = $this->renderRapor(null);

        $this->assertStringNotContainsString('Capaian Hafalan Siswa', $html);
    }

    public function test_rapor_poin_c_kosong_menampilkan_pesan_belum_ada_setoran(): void
    {
        $html = $this->renderRapor([]);

        $this->assertStringContainsString('C. Capaian Hafalan Siswa', $html);
        $this->assertStringContainsString('Belum ada setoran hafal pada semester ini', $html);
    }
}
