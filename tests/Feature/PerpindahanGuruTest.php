<?php

namespace Tests\Feature;

use App\Models\GuruReguler;
use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerpindahanGuruTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GuruTartil $guruTartil1;

    private GuruTartil $guruTartil2;

    private GuruReguler $guruReguler1;

    private GuruReguler $guruReguler2;

    private Kelas $kelasTartil;

    private KelasReguler $kelasReguler;

    private Semester $semesterBaru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin', 'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'), 'role' => 'admin',
        ]);

        $this->guruTartil1 = GuruTartil::create([
            'nama' => 'Guru Satu', 'nip' => 'GT001', 'email' => 'g1@tartil.id',
            'no_hp' => '081000000001', 'jenis_kelamin' => 'L', 'is_aktif' => true,
        ]);
        $this->guruTartil2 = GuruTartil::create([
            'nama' => 'Guru Dua', 'nip' => 'GT002', 'email' => 'g2@tartil.id',
            'no_hp' => '081000000002', 'jenis_kelamin' => 'P', 'is_aktif' => true,
        ]);
        $this->guruReguler1 = GuruReguler::create([
            'nama' => 'Ustadzah Satu', 'nip' => 'GR001', 'email' => 'r1@tartil.id',
            'no_hp' => '081000000003', 'jenis_kelamin' => 'P', 'is_aktif' => true,
        ]);
        $this->guruReguler2 = GuruReguler::create([
            'nama' => 'Ustadzah Dua', 'nip' => 'GR002', 'email' => 'r2@tartil.id',
            'no_hp' => '081000000004', 'jenis_kelamin' => 'P', 'is_aktif' => true,
        ]);

        $this->kelasTartil = Kelas::create([
            'nama' => 'BQ 1', 'jenis' => 'BQ 1', 'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00',
            'guru_id' => $this->guruTartil1->id, 'status' => 'aktif',
        ]);
        $this->kelasReguler = KelasReguler::create([
            'nama' => '1A', 'jenjang' => 1, 'tingkat' => 'A',
            'guru_pengampu_id' => $this->guruReguler1->id, 'is_aktif' => true,
        ]);

        $this->semesterBaru = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'genap',
            'tanggal_mulai' => '2027-01-01', 'tanggal_selesai' => '2027-06-30',
            'is_aktif' => false, 'status' => 'nonaktif',
        ]);
    }

    public function test_aktivasi_semester_menandai_guru_lama_dari_guru_saat_ini(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.semester.aktifkan', $this->semesterBaru))
            ->assertSessionHas('success');

        $this->assertSame($this->guruTartil1->id, $this->kelasTartil->fresh()->guru_lama_id);
        $this->assertSame($this->guruReguler1->id, $this->kelasReguler->fresh()->guru_lama_id);
        // Guru saat ini tidak berubah oleh penandaan
        $this->assertSame($this->guruTartil1->id, $this->kelasTartil->fresh()->guru_id);
    }

    public function test_halaman_pindah_guru_tartil_dan_reguler_terpisah(): void
    {
        $this->kelasTartil->update(['guru_lama_id' => $this->guruTartil1->id]);
        $this->kelasReguler->update(['guru_lama_id' => $this->guruReguler1->id]);

        // Menu kelas tartil: hanya kelas tartil + label lamanya
        $this->actingAs($this->admin)
            ->get(route('admin.perpindahan-guru-tartil.index'))
            ->assertOk()
            ->assertSee('Pindah Guru Tartil')
            ->assertSee('Lama: Guru Satu')
            ->assertSee('guru_tartil['.$this->kelasTartil->id.']', false)
            ->assertDontSee('guru_reguler['.$this->kelasReguler->id.']', false);

        // Menu kelas reguler: hanya kelas reguler + label lamanya
        $this->actingAs($this->admin)
            ->get(route('admin.perpindahan-guru-reguler.index'))
            ->assertOk()
            ->assertSee('Pindah Guru Reguler')
            ->assertSee('Lama: Ustadzah Satu')
            ->assertSee('guru_reguler['.$this->kelasReguler->id.']', false)
            ->assertDontSee('guru_tartil['.$this->kelasTartil->id.']', false);

        // Rute lama dialihkan ke menu tartil
        $this->actingAs($this->admin)
            ->get(route('admin.perpindahan-guru.index'))
            ->assertRedirect(route('admin.perpindahan-guru-tartil.index'));
    }

    public function test_update_penempatan_guru_tartil_dan_reguler(): void
    {
        $this->kelasTartil->update(['guru_lama_id' => $this->guruTartil1->id]);
        $this->kelasReguler->update(['guru_lama_id' => $this->guruReguler1->id]);

        $this->actingAs($this->admin)
            ->post(route('admin.perpindahan-guru.update'), [
                'guru_tartil' => [$this->kelasTartil->id => $this->guruTartil2->id],
                'guru_reguler' => [$this->kelasReguler->id => $this->guruReguler2->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Guru baru berubah; guru lama tetap sebagai penanda
        $this->assertSame($this->guruTartil2->id, $this->kelasTartil->fresh()->guru_id);
        $this->assertSame($this->guruTartil1->id, $this->kelasTartil->fresh()->guru_lama_id);
        $this->assertSame($this->guruReguler2->id, $this->kelasReguler->fresh()->guru_pengampu_id);
        $this->assertSame($this->guruReguler1->id, $this->kelasReguler->fresh()->guru_lama_id);
    }

    public function test_kosongkan_guru_dan_validasi_id_tidak_valid(): void
    {
        // Kosongkan guru kelas
        $this->actingAs($this->admin)
            ->post(route('admin.perpindahan-guru.update'), [
                'guru_tartil' => [$this->kelasTartil->id => ''],
            ])
            ->assertSessionHas('success');
        $this->assertNull($this->kelasTartil->fresh()->guru_id);

        // ID guru tidak ada di tabel → validasi gagal
        $this->actingAs($this->admin)
            ->post(route('admin.perpindahan-guru.update'), [
                'guru_tartil' => [$this->kelasTartil->id => 99999],
            ])
            ->assertSessionHasErrors('guru_tartil.'.$this->kelasTartil->id);
    }
}
