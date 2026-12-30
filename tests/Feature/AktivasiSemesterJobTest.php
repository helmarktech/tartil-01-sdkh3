<?php

namespace Tests\Feature;

use App\Jobs\ProsesAktivasiSemesterJob;
use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\SemesterAuditLog;
use App\Models\SemesterKelas;
use App\Models\SemesterSiswa;
use App\Models\Siswa;
use App\Models\User;
use App\Services\AktivasiSemesterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AktivasiSemesterJobTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GuruTartil $guru;

    private Kelas $kelas;

    private Semester $semesterLama;

    private Semester $semesterBaru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $this->guru = GuruTartil::create([
            'nama' => 'Guru Satu', 'nip' => 'GT001', 'email' => 'g1@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->kelas = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
        ]);

        Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_tartil_id' => $this->kelas->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);

        $this->semesterLama = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);
        $this->semesterBaru = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'nonaktif',
        ]);
    }

    public function test_aktivasi_via_http_latar_belakang_dan_notifikasi_admin(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.semester.aktifkan', $this->semesterBaru))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'latar belakang'));

        // QUEUE_CONNECTION=sync → job jalan inline: semester baru aktif, lama nonaktif
        $this->assertTrue((bool) $this->semesterBaru->fresh()->is_aktif);
        $this->assertFalse((bool) $this->semesterLama->fresh()->is_aktif);

        // Guru lama ditandai dari guru saat ini
        $this->assertSame($this->guru->id, $this->kelas->fresh()->guru_lama_id);

        // Snapshot roster terbangun (bulk)
        $this->assertSame(1, SemesterKelas::where('semester_id', $this->semesterBaru->id)->count());
        $this->assertSame(1, SemesterSiswa::where('semester_id', $this->semesterBaru->id)->count());

        // Audit diproses → selesai
        $this->assertDatabaseHas('semester_audit_logs', [
            'semester_id' => $this->semesterBaru->id, 'tipe' => 'aktivasi', 'aksi' => 'diproses',
        ]);
        $this->assertDatabaseHas('semester_audit_logs', [
            'semester_id' => $this->semesterBaru->id, 'tipe' => 'aktivasi', 'aksi' => 'selesai',
        ]);

        // Notifikasi sukses terkirim ke admin dengan info rekap
        $notif = $this->admin->notifications()->where('data->tipe', 'semester_aktif')->first();
        $this->assertNotNull($notif, 'Notifikasi aktivasi tidak terkirim');
        $this->assertSame('Semester Baru Diaktifkan', $notif->data['judul']);
        $this->assertStringContainsString('1 kelas tartil, 1 siswa', $notif->data['pesan']);
    }

    public function test_dedup_menolak_aktivasi_saat_sedang_diproses(): void
    {
        SemesterAuditLog::log($this->semesterBaru, 'aktivasi', 'diproses');

        $this->actingAs($this->admin)
            ->post(route('admin.semester.aktifkan', $this->semesterBaru))
            ->assertSessionHas('error');

        $this->assertFalse((bool) $this->semesterBaru->fresh()->is_aktif);
        $this->assertTrue((bool) $this->semesterLama->fresh()->is_aktif);
    }

    public function test_semester_ditutup_tidak_bisa_diaktifkan(): void
    {
        $this->semesterBaru->update(['status' => 'ditutup']);

        $this->actingAs($this->admin)
            ->post(route('admin.semester.aktifkan', $this->semesterBaru))
            ->assertSessionHas('error');

        $this->assertFalse((bool) $this->semesterBaru->fresh()->is_aktif);
    }

    public function test_job_idempoten_saat_dijalankan_ulang(): void
    {
        $job = new ProsesAktivasiSemesterJob($this->semesterBaru->id, $this->admin->id);
        $job->handle(app(AktivasiSemesterService::class));
        $job->handle(app(AktivasiSemesterService::class));

        $this->assertTrue((bool) $this->semesterBaru->fresh()->is_aktif);
        $this->assertSame(1, SemesterSiswa::where('semester_id', $this->semesterBaru->id)->count());
    }
}
