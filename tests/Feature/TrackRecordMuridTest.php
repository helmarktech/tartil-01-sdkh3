<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\IndikatorPenilaian;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KenaikanKelasReguler;
use App\Models\PenilaianRaporInternal;
use App\Models\PenilaianRaporNilai;
use App\Models\PerpindahanKelas;
use App\Models\Semester;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackRecordMuridTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GuruTartil $guru;

    private Kelas $kelasA;

    private Kelas $kelasB;

    private KelasReguler $kelasReguler1;

    private KelasReguler $kelasReguler2;

    private Siswa $siswa;

    private Semester $semester1;

    private Semester $semester2;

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
        $this->semester1 = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);
        $this->semester2 = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'nonaktif',
        ]);

        $this->guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->kelasReguler1 = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);
        $this->kelasReguler2 = KelasReguler::create(['nama' => '2A', 'jenjang' => 2, 'tingkat' => 'A']);
        $this->kelasA = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);
        $this->kelasB = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa Uji', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $this->kelasReguler1->id, 'kelas_tartil_id' => $this->kelasA->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
    }

    public function test_approve_pindah_mengisi_tanggal_masuk_kelas_tartil(): void
    {
        $perpindahan = PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasA->id,
            'kelas_baru_id' => $this->kelasB->id,
            'semester_id' => $this->semester1->id,
            'jenis' => 'tartil',
            'status' => 'pending',
            'alasan' => 'Uji pindah',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.perpindahan-tartil.approve', $perpindahan))
            ->assertSessionHas('success');

        $siswa = $this->siswa->fresh();
        $this->assertSame($this->kelasB->id, $siswa->kelas_tartil_id);
        // Tanggal masuk kelas baru = tanggal aksi approve, bukan tanggal aktivasi
        $this->assertNotNull($siswa->tanggal_masuk_kelas_tartil);
        $this->assertSame(
            now()->toDateString(),
            $siswa->tanggal_masuk_kelas_tartil->toDateString()
        );
    }

    public function test_track_record_menampilkan_riwayat_terpadu_dan_atribusi_kelas(): void
    {
        // Jurnal di semester 1 (kelas A) dan semester 2 (kelas B setelah pindah)
        JurnalHarian::create([
            'semester_id' => $this->semester1->id, 'kelas_id' => $this->kelasA->id,
            'guru_id' => $this->guru->id, 'siswa_id' => $this->siswa->id,
            'tanggal' => '2026-12-21', 'penilaian' => 'B',
        ]);
        JurnalHarian::create([
            'semester_id' => $this->semester2->id, 'kelas_id' => $this->kelasB->id,
            'guru_id' => $this->guru->id, 'siswa_id' => $this->siswa->id,
            'tanggal' => '2027-01-05', 'penilaian' => 'C',
        ]);

        // Snapshot reguler per semester
        SemesterSiswa::create([
            'semester_id' => $this->semester1->id, 'siswa_id' => $this->siswa->id,
            'kelas_id' => $this->kelasA->id, 'kelas_reguler_id' => $this->kelasReguler1->id,
        ]);
        SemesterSiswa::create([
            'semester_id' => $this->semester2->id, 'siswa_id' => $this->siswa->id,
            'kelas_id' => $this->kelasB->id, 'kelas_reguler_id' => $this->kelasReguler2->id,
        ]);

        // Perpindahan tartil disetujui di akhir semester 1 (tanggal aksi)
        PerpindahanKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_lama_id' => $this->kelasA->id,
            'kelas_baru_id' => $this->kelasB->id,
            'semester_id' => $this->semester1->id,
            'jenis' => 'tartil',
            'status' => 'disetujui',
            'alasan' => 'Naik tingkat',
            'approved_by' => $this->admin->id,
            'approved_at' => '2026-12-28 10:00:00',
            'created_at' => '2026-12-28 10:00:00',
        ]);
        $this->siswa->update(['kelas_tartil_id' => $this->kelasB->id]);

        // Kenaikan kelas reguler
        KenaikanKelasReguler::create([
            'siswa_id' => $this->siswa->id,
            'kelas_reguler_lama_id' => $this->kelasReguler1->id,
            'kelas_reguler_baru_id' => $this->kelasReguler2->id,
            'semester_id' => $this->semester2->id,
            'tahun_ajaran' => '2026/2027',
            'kategori' => 'naik',
            'approved_by' => $this->admin->id,
            'approved_at' => '2027-01-02 09:00:00',
            'created_at' => '2027-01-02 09:00:00',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.track-record.detail', $this->siswa))
            ->assertOk();

        // Riwayat terpadu: tartil (tanggal aksi) + kenaikan tampil
        $response->assertSee('Naik tingkat')
            ->assertSee('Tartil')
            ->assertSee('Kenaikan')
            ->assertSee('28 Desember 2026')
            // Atribusi kelas per semester mengikuti timeline aksi
            ->assertSee('BQ 1')
            ->assertSee('BQ 2')
            ->assertSee('1A')
            ->assertSee('2A');
    }

    public function test_nilai_semester_berjalan_live_predikat_resmi_dan_kkm(): void
    {
        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil', 'semester_id' => $this->semester1->id, 'status' => 'aktif',
        ]);
        $indikator = IndikatorPenilaian::create([
            'jenis_kelas' => 'BQ 1', 'nama_indikator' => 'Tajwid', 'urutan' => 1,
        ]);
        PenilaianRaporNilai::create([
            'penilaian_id' => $penilaian->id, 'siswa_id' => $this->siswa->id,
            'indikator_penilaian_id' => $indikator->id, 'nilai' => 85,
        ]);

        $this->actingAs($this->siswa, 'siswa')
            ->get(route('siswa.nilai'))
            ->assertOk()
            // Semester berjalan kini tampil (sebelumnya hanya semester ditutup)
            ->assertSee('BERJALAN')
            ->assertSee('85')
            // Predikat resmi (83-87 = BAIK), bukan skala lama
            ->assertSee('BAIK')
            ->assertSee('LULUS (KKM 80)');
    }
}
