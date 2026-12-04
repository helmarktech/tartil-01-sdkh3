<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<title>Rapor Kelas Reguler {{ $kelasReguler->nama }}</title>
<style>
@page { margin: 10mm 10mm 30mm 10mm; size: A4 portrait; }
body { font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #333; margin: 0; padding: 0; }

/* Kop */
.kop-table { width: 100%; border-bottom: 2px solid #2c3e50; margin-bottom: 8px; padding-bottom: 6px; }
.kop-table td { vertical-align: middle; padding: 0; }
.kop-logo { width: 60px; height: 60px; object-fit: contain; }
.kop-logo-box { width: 60px; height: 60px; border: 1px solid #ccc; text-align: center; line-height: 60px; font-size: 9px; color: #999; }
.kop-title { font-size: 13px; font-weight: 700; color: #2c3e50; text-transform: uppercase; text-align: center; }
.kop-subtitle { font-size: 10px; color: #555; text-align: center; }
.kop-school { font-size: 11px; font-weight: 700; color: #2c3e50; text-align: center; margin-top: 2px; }
.kop-meta { font-size: 8px; color: #777; text-align: center; margin-top: 1px; }

/* Info */
.info-box { width: 100%; border: 1px solid #ccc; border-radius: 3px; padding: 6px 8px; margin-bottom: 8px; background: #fafafa; }
.info-box td { font-size: 9px; padding: 1px 4px; vertical-align: top; }
.info-box .label { font-weight: 600; color: #444; width: 18%; }
.info-box .value { width: 32%; }

/* Section */
.section-title { font-size: 10px; font-weight: 700; color: #2c3e50; margin: 8px 0 4px; padding-bottom: 2px; border-bottom: 1px solid #2c3e50; }

/* Data Table */
.data-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
.data-table th { background: #2c3e50; color: #fff; font-size: 8px; font-weight: 600; padding: 3px 5px; border: 1px solid #2c3e50; text-align: left; }
.data-table td { padding: 3px 5px; font-size: 9px; border: 1px solid #ccc; vertical-align: middle; }
.data-table tr:nth-child(even) td { background: #f9f9f9; }
.tc { text-align: center; }

/* Badge */
.badge { display: inline-block; padding: 1px 4px; border-radius: 2px; font-size: 8px; font-weight: 600; }
.bb { background: #e8f5e9; color: #2e7d32; }
.bc { background: #fff8e1; color: #f57f17; }
.bk { background: #fbe9e7; color: #c62828; }

/* R2 */
.r2-table { width: 100%; border-collapse: collapse; margin: 4px 0 6px; }
.r2-table td { text-align: center; padding: 5px 3px; border: 1px solid #ddd; }
.r2-label { font-size: 7px; color: #666; text-transform: uppercase; letter-spacing: 0.5px; }
.r2-value { font-size: 16px; font-weight: 700; }
.r2-desc { font-size: 7px; color: #999; }

/* Predikat */
.predikat { text-align: center; padding: 5px; border: 1px solid #2c3e50; border-radius: 3px; margin: 4px 0 8px; }
.predikat .pl { font-size: 8px; color: #666; text-transform: uppercase; }
.predikat .pv { font-size: 12px; font-weight: 700; color: #2c3e50; margin-top: 1px; }
.keputusan { font-size: 10px; text-align: center; padding: 8px 12px; margin: 8px 0; border: 1.5px solid #44403c; border-radius: 4px; line-height: 1.6; color: #1c1917; background: #fafaf9; display: block; }
.keputusan strong { color: #000; font-weight: 700; }

/* TTD */
.ttd-spacer { height: 15px; }
.ttd-table { width: 100%; border-collapse: collapse; }
.ttd-table td { width: 50%; text-align: center; vertical-align: bottom; font-size: 9px; padding: 0 15px; border: none; }
.ttd-jabatan { margin-bottom: 30px; line-height: 1.6; }
.ttd-nama { font-weight: 700; }
.ttd-nip { font-size: 8px; color: #666; margin-top: 2px; }

.catatan { font-size: 8px; color: #888; font-style: italic; text-align: center; margin-top: 6px; padding: 4px; background: #f5f5f5; border-radius: 2px; }
.page-break { page-break-after: always; }
</style>
</head>
<body>

@foreach($rekapSemuaSiswa as $data)
@php
    $siswa = $data['siswa'];
    $rekap = $data['rekap'];
    $kelasTartil = $data['kelasTartil'];
@endphp

{{-- Kop Surat --}}
<table class="kop-table">
    <tr>
        <td style="width: 64px;">
            @if($kop->logo_dompdf)
            <img src="{{ $kop->logo_dompdf }}" class="kop-logo">
            @elseif($kop->logo_base64)
            <img src="{{ $kop->logo_base64 }}" class="kop-logo">
            @else
            <div class="kop-logo-box">No Logo</div>
            @endif
        </td>
        <td>
            <div class="kop-title">{{ $kop->judul }}</div>
            <div class="kop-subtitle">{{ $kop->sub_judul }}</div>
            <div class="kop-school">{{ $kop->nama_sekolah }}</div>
            @if($kop->alamat || $kop->telepon)
            <div class="kop-meta">{{ $kop->alamat }}{{ $kop->alamat && $kop->telepon ? ' | Telp: ' : '' }}{{ $kop->telepon }}</div>
            @endif
        </td>
        <td style="width: 64px; text-align: right;">
            @if($kop->logo_kanan_dompdf)
            <img src="{{ $kop->logo_kanan_dompdf }}" class="kop-logo">
            @elseif($kop->logo_kanan_base64)
            <img src="{{ $kop->logo_kanan_base64 }}" class="kop-logo">
            @endif
        </td>
    </tr>
</table>

{{-- Info Siswa --}}
<table class="info-box">
    <tr>
        <td class="label">Nama</td>
        <td class="value">: {{ $siswa->nama }}</td>
        <td class="label">NIS</td>
        <td class="value">: {{ $siswa->nis }}</td>
    </tr>
    <tr>
        <td class="label">Kelas Reguler</td>
        <td class="value">: {{ $kelasReguler->nama }} {{ $kelasReguler->jenjang ? '(' . $kelasReguler->jenjang . ')' : '' }}</td>
        <td class="label">Kelas Tartil</td>
        <td class="value">: {{ $kelasTartil->nama }} ({{ $kelasTartil->jenis }})</td>
    </tr>
    <tr>
        <td class="label">Guru Tartil</td>
        <td class="value">: {{ $kelasTartil->guru->nama ?? '-' }}</td>
        <td class="label">Semester</td>
        <td class="value">: {{ $penilaian->semester->nama ?? '-' }}</td>
    </tr>
    <tr>
        <td class="label">Tahun Ajaran</td>
        <td class="value">: {{ $kop->tahun_ajaran ?? '-' }}</td>
        <td class="label">Tanggal Cetak</td>
        <td class="value">: {{ $kop->tanggal_cetak?->format('d/m/Y') ?? date('d/m/Y') }}</td>
    </tr>
</table>

{{-- Section A --}}
<div class="section-title">A. Nilai Penilaian Per Indikator</div>
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 5%;" class="tc">No</th>
            <th style="width: 55%;">Indikator Penilaian</th>
            <th style="width: 20%;" class="tc">Nilai</th>
            <th style="width: 20%;" class="tc">Predikat</th>
        </tr>
    </thead>
    <tbody>
        @php $i = 1; @endphp
        @foreach($rekap['nilai_per_indikator'] as $indId => $nilaiData)
        <tr>
            <td class="tc">{{ $i++ }}</td>
            <td>{{ $nilaiData['nama'] }}</td>
            <td class="tc">
                @if($nilaiData['nilai'] !== null)<strong>{{ $nilaiData['nilai'] }}</strong>@else<span style="color:#aaa">-</span>@endif
            </td>
            <td class="tc">
                @if($nilaiData['nilai'] !== null)
                    @if($nilaiData['nilai'] >= 85)<span class="badge bb">Amat Baik</span>
                    @elseif($nilaiData['nilai'] >= 70)<span class="badge bb">Baik</span>
                    @elseif($nilaiData['nilai'] >= 60)<span class="badge bc">Cukup</span>
                    @else<span class="badge bk">Perlu Bimbingan</span>
                    @endif
                @else<span style="color:#aaa">-</span>@endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>

{{-- Section B --}}
<div class="section-title">B. Rekapitulasi Nilai (R2)</div>
<table class="r2-table">
    <tr>
        <td style="background:#fff3e0">
            <div class="r2-label">Nilai Rapor</div>
            <div class="r2-value" style="color:#ef6c00">{{ $rekap['r2_akhir'] }}</div>
            <div class="r2-desc">Rata-rata Penilaian Internal per indikator</div>
        </td>
    </tr>
</table>

{{-- Section C: Capaian Hafalan (hanya kelas yang dipilih admin) --}}
@if(isset($rekap['capaian_hafalan']) && $rekap['capaian_hafalan'] !== null)
<div class="section-title">C. Capaian Hafalan Siswa</div>
@if(count($rekap['capaian_hafalan']) > 0)
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 12%;" class="tc">Juz</th>
            <th>Capaian per Surat (Setoran Hafal Semester Ini)</th>
            <th style="width: 16%;" class="tc">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rekap['capaian_hafalan'] as $juz => $data)
        <tr>
            <td class="tc" style="font-weight: 700;">Juz {{ $juz }}</td>
            <td>
                @if($data['tuntas'])
                    <strong>Tuntas menghafal</strong> — seluruh surat & ayat pada juz ini telah hafal.
                @else
                    @foreach($data['surats'] as $s)
                        {{ $s['nama'] }} — {{ $s['tuntas'] ? 'Tuntas' : 'ayat '.$s['ayat'] }}@if(!$loop->last)<br>@endif
                    @endforeach
                @endif
            </td>
            <td class="tc">{{ $data['tuntas'] ? 'Tuntas' : count($data['surats']).' surat' }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@else
<div style="font-size: 9px; color: #777; font-style: italic; margin-bottom: 6px;">Belum ada setoran hafal pada semester ini.</div>
@endif
@endif

{{-- Predikat --}}
<div class="predikat">
    <div class="pl">Predikat Akhir</div>
    <div class="pv">
        @if($rekap['r2_akhir'] >= 85) Amat Baik
        @elseif($rekap['r2_akhir'] >= 70) Baik
        @elseif($rekap['r2_akhir'] >= 60) Cukup
        @else Perlu Bimbingan
        @endif
    </div>
</div>

{{-- Keputusan --}}
<div class="keputusan">
    @if($rekap['r2_akhir'] >= 80)
    Berdasarkan hasil penilaian harian dan munaqosyah pada semester {{ $penilaian->semester->nama ?? '-' }}, Ananda {{ $siswa->nama }} dinyatakan <strong>berhak melanjutkan pembelajaran pada jenjang pembelajaran tartil berikutnya untuk peningkatan pembelajaran siswa</strong>.
    @else
    Berdasarkan hasil penilaian harian dan munaqosyah pada semester {{ $penilaian->semester->nama ?? '-' }}, Ananda {{ $siswa->nama }} dinyatakan <strong>tetap melanjutkan pembelajaran pada jenjang pembelajaran tartil yang sama untuk pemantapan</strong>.
    @endif
</div>

{{-- TTD --}}
<div class="ttd-spacer"></div>
<table class="ttd-table">
    <tr>
        <td>
            <div class="ttd-jabatan"><br>Mu'alim</div>
            <div class="ttd-nama">({{ $kelasTartil->guru->nama ?? '........................' }})</div>
        </td>
        <td style="position: relative;">
            @if($kop->stempel_dompdf)
            <img src="{{ $kop->stempel_dompdf }}" style="position: absolute; top: -10px; right: 10px; height: 70px; width: auto; opacity: 0.7; z-index: 1;">
            @elseif($kop->stempel_base64)
            <img src="{{ $kop->stempel_base64 }}" style="position: absolute; top: -10px; right: 10px; height: 70px; width: auto; opacity: 0.7; z-index: 1;">
            @endif
            <div class="ttd-jabatan">Kepala Sekolah<br>{{ $kop->nama_sekolah ?? '' }}</div>
            @if($kop->ttd_dompdf)
            <img src="{{ $kop->ttd_dompdf }}" style="height: 35px; width: auto; margin: 2px 0;">
            @elseif($kop->ttd_base64)
            <img src="{{ $kop->ttd_base64 }}" style="height: 35px; width: auto; margin: 2px 0;">
            @else
            <div style="height: 20px;"></div>
            @endif
            <div class="ttd-nama"><u>{{ $kop->kepala_sekolah ?? '........................' }}</u></div>
            @if($kop->nip_kepala_sekolah && $kop->nip_kepala_sekolah !== '-')
            <div class="ttd-nip">NIP. {{ $kop->nip_kepala_sekolah }}</div>
            @endif
        </td>
    </tr>
</table>

@if($kop->catatan_kaki)
<div class="catatan">{{ $kop->catatan_kaki }}</div>
@endif

@if(!$loop->last)
<div class="page-break"></div>
@endif

@endforeach

</body>
</html>
