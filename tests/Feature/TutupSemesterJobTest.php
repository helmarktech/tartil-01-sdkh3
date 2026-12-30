<?php

namespace Tests\Feature;

use App\Jobs\ProsesTutupSemesterJob;
use App\Models\GuruTartil;
use App\Models\JurnalHarian;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\PenilaianRaporInternal;
use App\Models\RekapJurnalSemester;
use App\Models\RekapR2Akhir;
use App\Models\Semester;
use App\Models\SemesterAuditLog;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\TutupSemesterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class TutupSemesterJobTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Semester $semester;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        TahunAjaran::create([
            'nama' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'status' => 'aktif',
        ]);
        $this->semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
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

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
        JurnalHarian::create([
            'semester_id' => $this->semester->id, 'kelas_id' => $kelas->id,
            'guru_id' => $guru->id, 'siswa_id' => $this->siswa->id,
            'tanggal' => '2026-12-21', 'penilaian' => 'B',
        ]);
    }

    public function test_tutup_semester_via_http_diproses_latar_belakang(): void
    {
        // QUEUE_CONNECTION=sync di test → job jalan inline dalam request
        $this->actingAs($this->admin)
            ->post(route('admin.semester.tutup', $this->semester))
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'latar belakang'));

        // Pipeline lengkap berjalan: semester ditutup + snapshot terkunci
        $this->assertSame('ditutup', $this->semester->fresh()->status);
        $this->assertSame(1, SemesterSiswa::where('semester_id', $this->semester->id)->count());
        $this->assertSame(1, RekapJurnalSemester::where('semester_id', $this->semester->id)->count());

        // Jejak audit diproses → selesai tercatat
        $this->assertDatabaseHas('semester_audit_logs', [
            'semester_id' => $this->semester->id, 'tipe' => 'tutup', 'aksi' => 'diproses',
        ]);
        $this->assertDatabaseHas('semester_audit_logs', [
            'semester_id' => $this->semester->id, 'tipe' => 'tutup', 'aksi' => 'selesai',
        ]);
    }

    public function test_dedup_menolak_tutup_saat_sedang_diproses(): void
    {
        // Tandai proses sedang berjalan (diproses tanpa selesai)
        SemesterAuditLog::log($this->semester, 'tutup', 'diproses');

        $this->actingAs($this->admin)
            ->post(route('admin.semester.tutup', $this->semester))
            ->assertSessionHas('error');

        $this->assertSame('aktif', $this->semester->fresh()->status);
        $this->assertDatabaseMissing('semester_audit_logs', [
            'semester_id' => $this->semester->id, 'tipe' => 'tutup', 'aksi' => 'selesai',
        ]);
    }

    public function test_tutup_semester_menyelesaikan_status_penilaian(): void
    {
        $penilaian = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Ganjil', 'semester_id' => $this->semester->id, 'status' => 'aktif',
        ]);

        (new ProsesTutupSemesterJob($this->semester->id, $this->admin->id))
            ->handle(app(TutupSemesterService::class));

        // Penilaian semester yang ditutup ikut diselesaikan
        $this->assertSame('selesai', $penilaian->fresh()->status);
        $this->assertDatabaseHas('semester_audit_logs', [
            'semester_id' => $this->semester->id, 'tipe' => 'penilaian', 'aksi' => 'selesai',
        ]);
    }

    public function test_command_sync_status_penilaian_semester_ditutup(): void
    {
        // Penilaian tidak konsisten (warisan): status aktif di semester ditutup
        $semesterDitutup = Semester::create([
            'tahun_ajaran' => '2025/2026', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2025-07-01', 'tanggal_selesai' => '2025-12-20',
            'is_aktif' => false, 'status' => 'ditutup',
        ]);
        $penilaianLama = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Lama', 'semester_id' => $semesterDitutup->id, 'status' => 'aktif',
        ]);
        $penilaianBerjalan = PenilaianRaporInternal::create([
            'nama' => 'Penilaian Berjalan', 'semester_id' => $this->semester->id, 'status' => 'aktif',
        ]);

        Artisan::call('penilaian:sync-status-semester');

        // Yang semester ditutup diperbaiki; yang berjalan tidak tersentuh
        $this->assertSame('selesai', $penilaianLama->fresh()->status);
        $this->assertSame('aktif', $penilaianBerjalan->fresh()->status);
    }

    public function test_job_idempoten_dan_mengunci_r2(): void
    {
        $job = new ProsesTutupSemesterJob($this->semester->id, $this->admin->id);
        $job->handle(app(TutupSemesterService::class));
        // Jalankan dua kali — aman (snapshot updateOrCreate + guard ditutup)
        $job->handle(app(TutupSemesterService::class));

        $this->assertSame('ditutup', $this->semester->fresh()->status);
        // R2 siswa terkunci
        $this->assertSame(1, RekapR2Akhir::where('semester_id', $this->semester->id)->count());
        $this->assertSame(1, SemesterSiswa::where('semester_id', $this->semester->id)->count());
        // TA ikut ditutup karena seluruh semesternya sudah ditutup
        $this->assertSame('ditutup', TahunAjaran::where('nama', '2026/2027')->first()->status);
    }
}
