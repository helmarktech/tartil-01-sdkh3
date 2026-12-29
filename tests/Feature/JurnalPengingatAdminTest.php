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
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class JurnalPengingatAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GuruTartil $guruSudah;

    private GuruTartil $guruBelum;

    private Kelas $kelasSudah;

    private Kelas $kelasBelum;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $this->guruSudah = GuruTartil::create([
            'nama' => 'Guru Sudah', 'nip' => 'GT001', 'email' => 'sudah@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->guruBelum = GuruTartil::create([
            'nama' => 'Guru Belum', 'nip' => 'GT002', 'email' => 'belum@tartil.id',
            'no_hp' => '081000000002', 'jenis_kelamin' => 'P', 'is_aktif' => true,
        ]);

        $kelasReguler = KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $this->kelasSudah = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guruSudah->id, 'status' => 'aktif',
        ]);
        $this->kelasBelum = Kelas::create([
            'nama' => 'BQ 2', 'jenis' => 'BQ 2', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Selasa', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guruBelum->id, 'status' => 'aktif',
        ]);

        Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => true, 'status' => 'aktif',
        ]);

        $this->siswa = Siswa::create([
            'nis' => '2526001', 'nama' => 'Siswa A', 'no_hp' => '081111111111',
            'password' => bcrypt('password'), 'jenis_kelamin' => 'L',
            'kelas_reguler_id' => $kelasReguler->id, 'kelas_tartil_id' => $this->kelasSudah->id,
            'tanggal_masuk' => '2026-07-14', 'status' => 'aktif',
        ]);
    }

    private function notifikasiAdmin()
    {
        return $this->admin->notifications()->where('data->tipe', 'jurnal_pengingat');
    }

    public function test_kirim_rekap_guru_belum_mengisi_ke_admin(): void
    {
        // Guru Sudah mengisi hari ini (tanggal run test = hari aktif),
        // Guru Belum tidak mengisi.
        JurnalHarian::create([
            'semester_id' => Semester::aktif()->first()->id,
            'kelas_id' => $this->kelasSudah->id,
            'guru_id' => $this->guruSudah->id,
            'siswa_id' => $this->siswa->id,
            'tanggal' => now()->toDateString(),
            'penilaian' => 'B',
        ]);

        Artisan::call('jurnal:pengingat-admin');

        $notif = $this->notifikasiAdmin()->first();
        $this->assertNotNull($notif, 'Notifikasi pengingat tidak terkirim ke admin');
        // Pesan ringkas: hanya jumlah, tanpa daftar nama (detail pindah ke dashboard)
        $this->assertStringContainsString('1 guru belum mengisi jurnal hari ini', $notif->data['pesan']);
        $this->assertStringNotContainsString('Guru Belum', $notif->data['pesan']);
        $this->assertSame('/admin/dashboard', $notif->data['url']);
    }

    public function test_dedup_tidak_kirim_dua_kali_untuk_tanggal_sama(): void
    {
        Artisan::call('jurnal:pengingat-admin');
        Artisan::call('jurnal:pengingat-admin');

        $this->assertSame(1, $this->notifikasiAdmin()->count());
        // Output menjelaskan skip anti-duplikat (bukan error)
        $this->assertStringContainsString('anti-duplikat', Artisan::output());
    }

    public function test_akhir_pekan_tidak_dikirim(): void
    {
        // Sabtu 26 Des 2026 = hari nonaktif
        Artisan::call('jurnal:pengingat-admin', ['--tanggal' => '2026-12-26']);

        $this->assertSame(0, $this->notifikasiAdmin()->count());
    }

    public function test_kelas_libur_dibebaskan_dari_belum_mengisi(): void
    {
        KelasLibur::create([
            'kelas_id' => $this->kelasBelum->id,
            'tanggal' => now()->toDateString(),
            'keterangan' => 'Libur kelas',
            'created_by' => $this->admin->id,
        ]);
        JurnalHarian::create([
            'semester_id' => Semester::aktif()->first()->id,
            'kelas_id' => $this->kelasSudah->id,
            'guru_id' => $this->guruSudah->id,
            'siswa_id' => $this->siswa->id,
            'tanggal' => now()->toDateString(),
            'penilaian' => 'B',
        ]);

        Artisan::call('jurnal:pengingat-admin');

        $notif = $this->notifikasiAdmin()->first();
        $this->assertNotNull($notif);
        // Kelas libur dibebaskan → semua guru dianggap sudah mengisi
        $this->assertStringContainsString('Seluruh 2 guru tartil sudah mengisi', $notif->data['pesan']);
    }

    public function test_halaman_dan_badge_notifikasi_admin(): void
    {
        Artisan::call('jurnal:pengingat-admin');

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.unread'))
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.index'))
            ->assertOk()
            ->assertSee('Pengisian Jurnal Harian');
    }

    public function test_dashboard_menampilkan_detail_guru_belum_mengisi(): void
    {
        // Guru Sudah mengisi hari ini; Guru Belum tidak.
        JurnalHarian::create([
            'semester_id' => Semester::aktif()->first()->id,
            'kelas_id' => $this->kelasSudah->id,
            'guru_id' => $this->guruSudah->id,
            'siswa_id' => $this->siswa->id,
            'tanggal' => now()->toDateString(),
            'penilaian' => 'B',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pengisian Jurnal Hari Ini')
            ->assertViewHas('jurnalHariIni', function ($data) {
                if ($data['jumlahBelum'] !== 1 || $data['totalGuru'] !== 2) {
                    return false;
                }
                $guru = collect($data['belumPerGuru'])->first();

                return $guru['nama'] === 'Guru Belum' && $guru['kelas'] === ['BQ 2'];
            });
    }

    public function test_dashboard_menampilkan_info_kelas_libur(): void
    {
        KelasLibur::create([
            'kelas_id' => $this->kelasBelum->id,
            'tanggal' => now()->toDateString(),
            'keterangan' => 'Ujian sekolah',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Libur hari ini')
            ->assertSee('BQ 2')
            ->assertSee('Ujian sekolah');
    }
}
