<?php

namespace Tests\Feature;

use App\Models\GuruTartil;
use App\Models\Kelas;
use App\Models\KelasReguler;
use App\Models\KopSuratRapor;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KopSuratRaporTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nama' => 'Admin',
            'email' => 'admin@tartil.id',
            'password' => bcrypt('admin123'),
            'role' => 'admin',
        ]);
    }

    public function test_admin_dapat_upload_logo_kiri_dan_kanan(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'LAPORAN HASIL BELAJAR',
            'sub_judul' => 'Program Tartil',
            'nama_sekolah' => 'SD Khadijah 3',
            'logo' => UploadedFile::fake()->image('logo-kiri.png', 100, 100),
            'logo_kanan' => UploadedFile::fake()->image('logo-kanan.png', 100, 100),
        ])->assertRedirect(route('admin.kop-surat-rapor.index'));

        $kop = KopSuratRapor::getOrCreate();
        $this->assertNotNull($kop->logo_path);
        $this->assertNotNull($kop->logo_kanan_path);
        Storage::disk('public')->assertExists($kop->logo_path);
        Storage::disk('public')->assertExists($kop->logo_kanan_path);
    }

    public function test_koreksi_snapshot_semester_bisa_hapus_ttd_tanpa_mengubah_default(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        // Kop default memakai TTD
        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'A', 'sub_judul' => 'B', 'nama_sekolah' => 'C',
            'ttd' => UploadedFile::fake()->image('ttd.png'),
        ]);
        $default = KopSuratRapor::getOrCreate();
        $this->assertNotNull($default->ttd_path);

        // Snapshot semester terlanjur ikut menyalin TTD (mis. via re-lock),
        // padahal semester itu ditutup tanpa TTD
        $semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => false, 'status' => 'ditutup', 'kkm' => 80,
        ]);
        $snapshot = KopSuratRapor::snapshotSemester($semester->id);
        $this->assertNotNull($snapshot->ttd_path);

        // Koreksi: hapus TTD hanya pada snapshot semester ini
        $this->post(route('admin.kop-surat-rapor.update'), [
            'semester_id' => $semester->id,
            'judul' => 'A', 'sub_judul' => 'B', 'nama_sekolah' => 'C',
            'hapus_ttd' => '1',
        ])->assertRedirect(route('admin.kop-surat-rapor.index', ['semester_id' => $semester->id]));

        $snapshot->refresh();
        $this->assertNull($snapshot->ttd_path);
        $this->assertNull($snapshot->ttd_blob);

        // Kop default TIDAK ikut berubah
        $this->assertNotNull(KopSuratRapor::getOrCreate()->ttd_path);
    }

    public function test_halaman_kop_menampilkan_pemilih_snapshot_semester(): void
    {
        $semester = Semester::create([
            'tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil',
            'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2026-12-31',
            'is_aktif' => false, 'status' => 'ditutup', 'kkm' => 80,
        ]);
        KopSuratRapor::snapshotSemester($semester->id);

        $this->actingAs($this->admin)
            ->get(route('admin.kop-surat-rapor.index'))
            ->assertOk()
            ->assertSee('Kop Default')
            ->assertSee('Snapshot: TA 2026/2027 - Ganjil');

        $this->actingAs($this->admin)
            ->get(route('admin.kop-surat-rapor.index', ['semester_id' => $semester->id]))
            ->assertOk()
            ->assertSee('Mode koreksi snapshot semester');
    }

    public function test_upload_logo_kanan_baru_menghapus_file_lama(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'A', 'sub_judul' => 'B', 'nama_sekolah' => 'C',
            'logo_kanan' => UploadedFile::fake()->image('lama.png'),
        ]);
        $pathLama = KopSuratRapor::getOrCreate()->logo_kanan_path;
        Storage::disk('public')->assertExists($pathLama);

        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'A', 'sub_judul' => 'B', 'nama_sekolah' => 'C',
            'logo_kanan' => UploadedFile::fake()->image('baru.png'),
        ]);
        $kop = KopSuratRapor::getOrCreate();
        $this->assertNotEquals($pathLama, $kop->logo_kanan_path);
        Storage::disk('public')->assertMissing($pathLama);
        Storage::disk('public')->assertExists($kop->logo_kanan_path);
    }

    public function test_snapshot_semester_menduplikat_logo_kanan(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('kop-surat/logo.png', 'isi-logo-kiri');
        Storage::disk('public')->put('kop-surat/logo-kanan.png', 'isi-logo-kanan');

        $kop = KopSuratRapor::getOrCreate();
        $kop->update([
            'logo_path' => 'kop-surat/logo.png',
            'logo_kanan_path' => 'kop-surat/logo-kanan.png',
        ]);

        $semester = Semester::create([
            'tahun_ajaran' => now()->year.'/'.(now()->year + 1),
            'jenis' => 'ganjil',
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->endOfMonth()->toDateString(),
            'is_aktif' => true,
            'status' => 'aktif',
        ]);

        $snapshot = KopSuratRapor::snapshotSemester($semester->id);

        $this->assertNotNull($snapshot->logo_kanan_path);
        $this->assertNotEquals('kop-surat/logo-kanan.png', $snapshot->logo_kanan_path);
        Storage::disk('public')->assertExists($snapshot->logo_kanan_path);
        // File asli tetap utuh
        Storage::disk('public')->assertExists('kop-surat/logo-kanan.png');
    }

    public function test_rapor_pdf_tanpa_r2_harian_dan_kesimpulan_jenjang_tartil(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();
        $kop = KopSuratRapor::nullSafe();
        $penilaian = (object) ['semester' => $semester];

        $rekap = [
            'is_mutasi' => false,
            'tanggal_masuk_kelas_tartil' => null,
            'nilai_per_indikator' => [1 => ['nama' => 'Indikator 1', 'nilai' => 80]],
            'r2_harian' => 50,
            'r2_penilaian' => 80,
            'r2_akhir' => 75,
        ];

        // Tidak lulus: tetap di jenjang yang sama; R2 harian tidak ditampilkan
        $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();
        $this->assertStringNotContainsString('Rekap Mengaji Harian', $html);
        $this->assertStringNotContainsString('jilid yang sama', $html);
        $this->assertStringContainsString('tetap melanjutkan pembelajaran pada jenjang pembelajaran tartil yang sama untuk pemantapan', $html);

        // Section B hanya menampilkan satu Nilai Rapor (bukan duplikat R2 Penilaian)
        $this->assertStringNotContainsString('R2 Penilaian', $html);
        $this->assertStringContainsString('Nilai Rapor', $html);

        // Nama Mu'alim hanya tampil sekali di blok TTD (underline, tanpa kurung)
        $this->assertEquals(1, substr_count($html, '<u>Ust. Test</u>'));
        $this->assertStringNotContainsString('(Ust. Test)', $html);

        // Nama sekolah tampil di bawah jabatan Kepala Sekolah pada TTD
        $this->assertStringContainsString('Kepala Sekolah<br>'.$kop->nama_sekolah, $html);

        // Spasi antara "dinyatakan" dan teks tebal kesimpulan terjaga
        $this->assertStringContainsString('dinyatakan <strong>tetap', $html);

        // Kalimat pembuka kesimpulan: penilaian harian & munaqosyah + label semester bahasa Indonesia
        $this->assertStringContainsString('Berdasarkan hasil penilaian harian dan munaqosyah pada semester '.$semester->label_kalimat, $html);
        $this->assertStringNotContainsString('Berdasarkan hasil evaluasi rapor', $html);

        // Lulus: lanjut ke jenjang berikutnya
        $rekap['r2_akhir'] = 85;
        $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();
        $this->assertStringContainsString('berhak melanjutkan pembelajaran pada jenjang pembelajaran tartil berikutnya untuk peningkatan pembelajaran siswa', $html);
    }

    public function test_rapor_pdf_menampilkan_logo_kiri_dan_kanan(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();

        // Tulis file logo 1x1 PNG asli ke storage agar accessor base64 bekerja
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $dir = storage_path('app/public/kop-surat');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/test-kiri.png', $png);
        file_put_contents($dir.'/test-kanan.png', $png);

        try {
            $kop = KopSuratRapor::nullSafe();
            $kop->logo_path = 'kop-surat/test-kiri.png';
            $kop->logo_kanan_path = 'kop-surat/test-kanan.png';
            $penilaian = (object) ['semester' => $semester];
            $rekap = [
                'is_mutasi' => false,
                'tanggal_masuk_kelas_tartil' => null,
                'nilai_per_indikator' => [],
                'r2_harian' => 0,
                'r2_penilaian' => 80,
                'r2_akhir' => 80,
            ];

            $this->assertNotEmpty($kop->logo_kanan_base64);

            $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();
            // Dua logo ter-render sebagai base64 (kiri & kanan)
            $this->assertEquals(2, substr_count($html, 'data:image/png;base64,'));
        } finally {
            @unlink($dir.'/test-kiri.png');
            @unlink($dir.'/test-kanan.png');
        }
    }

    public function test_rapor_siswa_memiliki_ttd_mualim_dan_kepala_sekolah(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();
        $kop = KopSuratRapor::nullSafe();
        // Rapor siswa memakai template yang sama dengan rapor admin
        $penilaian = (object) ['semester' => $semester];
        $rekap = [
            'is_mutasi' => false,
            'tanggal_masuk_kelas_tartil' => null,
            'nilai_per_indikator' => [],
            'r2_harian' => 0,
            'r2_penilaian' => 80,
            'jumlah_terisi' => 3,
            'jumlah_indikator' => 4,
            'r2_akhir' => 80,
        ];

        $html = view('pdf.rapor-tartil', compact('siswa', 'penilaian', 'kelas', 'kop', 'rekap'))->render();

        $this->assertStringContainsString("Mu'alim", $html);
        $this->assertStringContainsString('Kepala Sekolah', $html);
        // Nama guru tartil tampil pada blok TTD Mu'alim
        $this->assertStringContainsString('Ust. Test', $html);
    }

    public function test_script_preview_kop_tidak_menambahkan_query_pada_data_uri(): void
    {
        // Regresi: cache-buster ?v=... pada data URI base64 memicu ERR_INVALID_URL
        $this->actingAs($this->admin)
            ->withSession(['success' => 'Tersimpan'])
            ->get(route('admin.kop-surat-rapor.index'))
            ->assertOk()
            ->assertSee("indexOf('data:') !== 0", false);
    }

    public function test_rapor_kelas_pdf_embed_gambar_kop_sebagai_base64(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();

        // Tulis file gambar 1x1 PNG asli ke storage
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $dir = storage_path('app/public/kop-surat');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        foreach (['test-kiri.png', 'test-kanan.png', 'test-stempel.png', 'test-ttd.png'] as $f) {
            file_put_contents($dir.'/'.$f, $png);
        }

        try {
            $kop = KopSuratRapor::nullSafe();
            $kop->logo_path = 'kop-surat/test-kiri.png';
            $kop->logo_kanan_path = 'kop-surat/test-kanan.png';
            $kop->stempel_path = 'kop-surat/test-stempel.png';
            $kop->ttd_path = 'kop-surat/test-ttd.png';

            $penilaian = (object) ['semester' => $semester];
            $rekap = [
                'is_mutasi' => false,
                'tanggal_masuk_kelas_tartil' => null,
                'nilai_per_indikator' => [],
                'r2_harian' => 0,
                'r2_penilaian' => 80,
                'r2_akhir' => 80,
                'capaian_hafalan' => null,
            ];
            $rekapSemuaSiswa = [$siswa->id => ['siswa' => $siswa, 'rekap' => $rekap, 'kelasTartil' => $kelas]];
            $kelasReguler = KelasReguler::first();

            foreach (['pdf.rapor-tartil-kelas', 'pdf.rapor-tartil-kelas-reguler'] as $viewName) {
                $html = view($viewName, compact('kelas', 'kelasReguler', 'penilaian', 'kop', 'rekapSemuaSiswa'))->render();

                // Regresi: gambar kop TIDAK boleh dirender sebagai path file absolut.
                // dompdf mengubah path absolut menjadi URI file:// yang ditolak Imagick
                // di production (error blob.c/OpenBlob). Wajib base64 data URI.
                $this->assertStringNotContainsString('app/public', $html, $viewName.' masih memakai path file');
                $this->assertSame(4, substr_count($html, 'data:image/png;base64,'), $viewName.' tidak meng-embed 4 gambar base64');
            }

            // Pastikan PDF benar-benar tergenerate tanpa error (render dompdf penuh)
            $pdf = Pdf::loadView('pdf.rapor-tartil-kelas', [
                'kelas' => $kelas, 'penilaian' => $penilaian, 'kop' => $kop, 'rekapSemuaSiswa' => $rekapSemuaSiswa,
            ]);
            $this->assertStringStartsWith('%PDF', $pdf->output());
        } finally {
            foreach (['test-kiri.png', 'test-kanan.png', 'test-stempel.png', 'test-ttd.png'] as $f) {
                @unlink($dir.'/'.$f);
            }
        }
    }

    public function test_label_kalimat_semester_memakai_bahasa_indonesia(): void
    {
        $ganjil = new Semester(['tahun_ajaran' => '2026/2027', 'jenis' => 'ganjil']);
        $genap = new Semester(['tahun_ajaran' => '2026/2027', 'jenis' => 'genap']);

        $this->assertSame('ganjil TA 2026/2027', $ganjil->label_kalimat);
        $this->assertSame('genap TA 2026/2027', $genap->label_kalimat);
    }

    public function test_upload_logo_juga_menyimpan_blob_ke_database(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'LAPORAN HASIL BELAJAR',
            'sub_judul' => 'Program Tartil',
            'nama_sekolah' => 'SD Khadijah 3',
            'logo' => UploadedFile::fake()->image('logo-kiri.png', 100, 100),
            'logo_kanan' => UploadedFile::fake()->image('logo-kanan.png', 100, 100),
            'stempel' => UploadedFile::fake()->image('stempel.png', 100, 100),
            'ttd' => UploadedFile::fake()->image('ttd.png', 100, 100),
        ])->assertRedirect(route('admin.kop-surat-rapor.index'));

        $kop = KopSuratRapor::getOrCreate();
        foreach (['logo_blob', 'logo_kanan_blob', 'stempel_blob', 'ttd_blob'] as $kolom) {
            $this->assertNotEmpty($kop->{$kolom}, "{$kolom} kosong");
            $this->assertStringStartsWith('data:image/', $kop->{$kolom});
        }
    }

    public function test_blob_tetap_tersedia_walaupun_file_disk_dihapus(): void
    {
        // Simulasi filesystem ephemeral (Laravel Cloud): file upload hilang
        // setelah deploy, tapi blob di database harus tetap dipakai.
        $kop = KopSuratRapor::getOrCreate();
        $kop->update([
            'logo_path' => 'kop-surat/file-sudah-hilang.png',
            'logo_blob' => 'data:image/png;base64,YmxvYnZhbA==',
        ]);

        $this->assertSame('data:image/png;base64,YmxvYnZhbA==', $kop->logo_base64);
        // Kolom lain tanpa blob & tanpa file → kosong (fallback aman)
        $this->assertSame('', $kop->stempel_base64);
    }

    public function test_upload_gambar_besar_dikompres_maks_800px(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        $this->post(route('admin.kop-surat-rapor.update'), [
            'judul' => 'A', 'sub_judul' => 'B', 'nama_sekolah' => 'C',
            'logo' => UploadedFile::fake()->image('logo-besar.png', 2000, 1200),
        ])->assertRedirect(route('admin.kop-surat-rapor.index'));

        $kop = KopSuratRapor::getOrCreate();
        $this->assertStringStartsWith('data:image/', $kop->logo_blob);

        // Blob harus berisi gambar hasil kompresi: lebar maks 800px, rasio terjaga
        $biner = base64_decode(explode(',', $kop->logo_blob, 2)[1]);
        [$lebar, $tinggi] = getimagesizefromstring($biner);
        $this->assertSame(800, $lebar);
        $this->assertEqualsWithDelta(480, $tinggi, 2);
        // Ukuran blob lebih kecil dari file aslinya
        $this->assertLessThan(
            strlen(file_get_contents(Storage::disk('public')->path($kop->logo_path))),
            strlen($biner)
        );
    }

    public function test_snapshot_semester_menyalin_blob(): void
    {
        $kop = KopSuratRapor::getOrCreate();
        $kop->update(['logo_blob' => 'data:image/png;base64,c25hcHNob3Q=']);

        $semester = Semester::create([
            'tahun_ajaran' => now()->year.'/'.(now()->year + 1),
            'jenis' => 'ganjil',
            'tanggal_mulai' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->endOfMonth()->toDateString(),
            'is_aktif' => true,
            'status' => 'aktif',
        ]);

        $snapshot = KopSuratRapor::snapshotSemester($semester->id);

        $this->assertSame('data:image/png;base64,c25hcHNob3Q=', $snapshot->logo_blob);
        $this->assertSame('data:image/png;base64,c25hcHNob3Q=', $snapshot->logo_base64);
    }

    public function test_rapor_kelas_render_hanya_dari_blob_tanpa_file_disk(): void
    {
        [$siswa, $kelas, $semester] = $this->buatSiswaKelasSemester();

        // Kop hanya punya blob (tanpa file di disk sama sekali)
        $png1x1 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        $kop = KopSuratRapor::nullSafe();
        $kop->logo_blob = $png1x1;
        $kop->logo_kanan_blob = $png1x1;
        $kop->stempel_blob = $png1x1;
        $kop->ttd_blob = $png1x1;

        $penilaian = (object) ['semester' => $semester];
        $rekap = [
            'is_mutasi' => false,
            'tanggal_masuk_kelas_tartil' => null,
            'nilai_per_indikator' => [],
            'r2_harian' => 0,
            'r2_penilaian' => 80,
            'r2_akhir' => 80,
            'capaian_hafalan' => null,
        ];
        $rekapSemuaSiswa = [$siswa->id => ['siswa' => $siswa, 'rekap' => $rekap, 'kelasTartil' => $kelas]];

        $html = view('pdf.rapor-tartil-kelas', compact('kelas', 'penilaian', 'kop', 'rekapSemuaSiswa'))->render();
        $this->assertSame(4, substr_count($html, 'data:image/png;base64,'));

        // PDF juga tergenerate penuh tanpa file disk
        $pdf = Pdf::loadView('pdf.rapor-tartil-kelas', [
            'kelas' => $kelas, 'penilaian' => $penilaian, 'kop' => $kop, 'rekapSemuaSiswa' => $rekapSemuaSiswa,
        ]);
        $this->assertStringStartsWith('%PDF', $pdf->output());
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
            'nama' => 'Ust. Test',
            'nip' => 'GT001',
            'email' => 'test@tartil.id',
            'no_hp' => '081000000001',
            'jenis_kelamin' => 'L',
            'is_aktif' => true,
        ]);

        $kelas = Kelas::create([
            'nama' => 'Tartil A',
            'jenis' => 'Tartil',
            'mata_pelajaran' => 'Tartil',
            'hari' => 'Senin',
            'jam_mulai' => '07:00:00',
            'jam_selesai' => '09:00:00',
            'guru_id' => $guru->id,
            'status' => 'aktif',
        ]);

        $siswa = Siswa::create([
            'nis' => '2526001',
            'nama' => 'Siswa A',
            'no_hp' => '081111111111',
            'password' => bcrypt('password'),
            'jenis_kelamin' => 'L',
            'kelas_reguler_id' => KelasReguler::first()->id,
            'kelas_tartil_id' => $kelas->id,
            'tanggal_masuk' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'status' => 'aktif',
        ]);

        return [$siswa, $kelas, $semester];
    }
}
