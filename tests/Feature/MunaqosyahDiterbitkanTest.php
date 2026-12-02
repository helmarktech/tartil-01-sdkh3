<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\MunaqosyahPendaftaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\UjianMunaqosyah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Status penerbitan munaqosyah: data hanya tampil di menu munaqosyah siswa
 * setelah admin menerbitkan ujian.
 */
class MunaqosyahDiterbitkanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Siswa $siswa;

    private UjianMunaqosyah $ujian;

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $kelas = Kelas::create([
            'nama' => 'Tartil A', 'jenis' => 'Tartil', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id,
            'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => now()->subMonths(3)->toDateString(), 'status' => 'aktif',
        ]);

        $this->ujian = UjianMunaqosyah::create([
            'nama' => 'Munaqosyah Akhir Semester',
            'tingkat' => 'pesantren',
            'tanggal_ujian' => now()->addWeek()->toDateString(),
            'semester_id' => $semester->id,
            'status' => 'disetujui',
        ]);

        MunaqosyahPendaftaran::create([
            'munaqosyah_id' => $this->ujian->id,
            'siswa_id' => $this->siswa->id,
            'pengaju_type' => 'admin',
            'status' => 'L',
            'nilai' => 90,
        ]);
    }

    public function test_ujian_baru_default_belum_diterbitkan_dan_tidak_tampil_di_siswa(): void
    {
        $this->assertFalse($this->ujian->fresh()->is_diterbitkan);

        $this->actingAs($this->siswa, 'siswa')
            ->get(route('siswa.munaqosyah'))
            ->assertOk()
            ->assertDontSee('Munaqosyah Akhir Semester');
    }

    public function test_admin_terbitkan_lalu_siswa_melihat_data_munaqosyah(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.munaqosyah.terbitkan', $this->ujian))
            ->assertSessionHas('success');

        $this->assertTrue($this->ujian->fresh()->is_diterbitkan);

        $this->actingAs($this->siswa, 'siswa')
            ->get(route('siswa.munaqosyah'))
            ->assertOk()
            ->assertSee('Munaqosyah Akhir Semester');
    }

    public function test_admin_tarik_penerbitan_lalu_siswa_tidak_melihat_lagi(): void
    {
        // Terbitkan dulu
        $this->actingAs($this->admin)->post(route('admin.munaqosyah.terbitkan', $this->ujian));
        $this->assertTrue($this->ujian->fresh()->is_diterbitkan);

        // Tarik penerbitan
        $this->actingAs($this->admin)->post(route('admin.munaqosyah.terbitkan', $this->ujian));
        $this->assertFalse($this->ujian->fresh()->is_diterbitkan);

        // Nama ujian tidak bisa di-assertDontSee di HTML karena muncul di
        // flash message hasil toggle — cek langsung data riwayat di view.
        $this->actingAs($this->siswa, 'siswa')
            ->get(route('siswa.munaqosyah'))
            ->assertOk()
            ->assertViewHas('riwayat', fn ($riwayat) => $riwayat->total() === 0);
    }
}
