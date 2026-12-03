<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\HafalanTahfidz;
use App\Models\JuzSurat;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Surat;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Notifications\SiswaNotifikasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Mode cepat "hafal semua juz": satu checklist menandai seluruh surat
 * pada juz terpilih sebagai hafal (dari mapping juz_surats).
 */
class HafalSemuaJuzTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $userGuru;

    private GuruTartil $guru;

    private Kelas $kelas;

    private Siswa $siswa;

    private Semester $semester;

    private Surat $suratNaba;

    private Surat $suratNaziat;

    private Surat $suratFatihah;

    private Surat $suratBaqarah;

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
        $this->semester = $semester;

        KelasReguler::create(['nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A']);

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $this->guru = GuruTartil::create([
            'nama' => 'Ust. Test', 'nip' => 'GT001', 'email' => 'guru@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);

        $this->userGuru = User::create([
            'nama' => 'Ust. Test', 'email' => 'guru@tartil.id',
            'password' => bcrypt('guru123'), 'role' => 'guru', 'guru_id' => $this->guru->id,
        ]);

        $this->kelas = Kelas::create([
            'nama' => 'Tahfidz A', 'jenis' => 'Tahfidz', 'mata_pelajaran' => 'Tahfidz',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guru->id, 'status' => 'aktif',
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
        $this->suratBaqarah = Surat::create(['nama' => 'Al-Baqarah', 'nama_latin' => 'Al-Baqarah', 'jumlah_ayat' => 286, 'jenis' => 'madaniyah', 'urutan' => 2]);

        // Mapping juz 30 (2 surat) dan juz 1 (2 surat); juz lain sengaja kosong
        JuzSurat::create(['juz' => 30, 'surat_id' => $this->suratNaba->id, 'ayat_mulai' => 1, 'ayat_selesai' => 40, 'total_ayat' => 40]);
        JuzSurat::create(['juz' => 30, 'surat_id' => $this->suratNaziat->id, 'ayat_mulai' => 1, 'ayat_selesai' => 46, 'total_ayat' => 46]);
        JuzSurat::create(['juz' => 1, 'surat_id' => $this->suratFatihah->id, 'ayat_mulai' => 1, 'ayat_selesai' => 7, 'total_ayat' => 7]);
        JuzSurat::create(['juz' => 1, 'surat_id' => $this->suratBaqarah->id, 'ayat_mulai' => 1, 'ayat_selesai' => 141, 'total_ayat' => 141]);
    }

    private function payloadBatch(): array
    {
        return [
            'siswa_id' => $this->siswa->id,
            'semester_id' => $this->semester->id,
            'juz' => 30,
            'hafal_semua_juz' => '1',
            'status' => 'hafal',
            'kualitas' => 'mumtaz',
            'tanggal_hafalan' => now()->toDateString(),
        ];
    }

    public function test_admin_hafal_semua_juz_membuat_setoran_untuk_seluruh_surat(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.tahfidz.hafalan.store'), $this->payloadBatch())
            ->assertRedirect(route('admin.tahfidz.detail-siswa', $this->siswa->id))
            ->assertSessionHas('success');

        // Dua surat pada juz 30 tercatat hafal lengkap dengan ayat dari mapping
        $setoran = HafalanTahfidz::where('siswa_id', $this->siswa->id)->orderBy('id')->get();
        $this->assertCount(2, $setoran);
        $this->assertSame($this->suratNaba->id, $setoran[0]->surat_id);
        $this->assertSame(40, $setoran[0]->ayat_selesai);
        $this->assertSame($this->suratNaziat->id, $setoran[1]->surat_id);
        $this->assertSame(46, $setoran[1]->ayat_selesai);
        $this->assertTrue($setoran->every(fn ($h) => $h->status === 'hafal' && $h->juz === 30));

        // Notifikasi hanya satu ringkasan, bukan per surat
        Notification::assertSentTo($this->siswa, SiswaNotifikasi::class, 1);
    }

    public function test_guru_hafal_semua_juz_membuat_setoran_untuk_seluruh_surat(): void
    {
        Notification::fake();

        $this->actingAs($this->userGuru)
            ->post(route('guru.tahfidz.hafalan.store'), $this->payloadBatch())
            ->assertSessionHas('success');

        $setoran = HafalanTahfidz::where('siswa_id', $this->siswa->id)->get();
        $this->assertCount(2, $setoran);
        $this->assertTrue($setoran->every(fn ($h) => $h->status === 'hafal' && $h->created_by === $this->guru->id));

        Notification::assertSentTo($this->siswa, SiswaNotifikasi::class, 1);
    }

    public function test_juz_tanpa_mapping_ditolak(): void
    {
        $payload = array_merge($this->payloadBatch(), ['juz' => 5]); // juz 5 tidak punya mapping

        $this->actingAs($this->admin)
            ->post(route('admin.tahfidz.hafalan.store'), $payload)
            ->assertSessionHas('error');

        $this->assertDatabaseCount('hafalan_tahfidzs', 0);
    }

    public function test_input_manual_tanpa_checkbox_tetap_mewajibkan_ayat_mulai(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tahfidz.hafalan.store'), [
                'siswa_id' => $this->siswa->id,
                'juz' => 30,
                'status' => 'hafal',
                'kualitas' => 'mumtaz',
                'tanggal_hafalan' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('ayat_mulai');

        $this->assertDatabaseCount('hafalan_tahfidzs', 0);
    }
}
