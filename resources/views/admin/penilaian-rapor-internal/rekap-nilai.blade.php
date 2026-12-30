@extends('layouts.admin')
@section('title', 'Rekap Nilai Penilaian Internal')

@section('content')
<div>
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title-display">Rekap Nilai Penilaian Internal</h1>
            <p class="page-subtitle">Nilai Rapor = rata-rata Penilaian Internal (R2 Harian hanya info mengaji)</p>
        </div>
    </div>

    {{-- Filter Penilaian + Kelas --}}
    <div class="card-tartil" style="margin-bottom: 20px; padding: 20px;">
        <form method="GET" action="{{ route('admin.penilaian-rapor-internal.rekap-nilai') }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;">
            <div style="flex: 1; min-width: 220px;">
                <label class="form-label" style="display: block; margin-bottom: 6px; font-size: 13px;">Penilaian</label>
                <select name="penilaian_id" class="form-input" onchange="this.form.submit()">
                    @foreach($penilaians as $p)
                    <option value="{{ $p->id }}" {{ ($penilaianId ?? '') == $p->id ? 'selected' : '' }}>
                        {{ $p->nama }} — {{ $p->semester->nama ?? '-' }} ({{ $p->status }})
                    </option>
                    @endforeach
                </select>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label class="form-label" style="display: block; margin-bottom: 6px; font-size: 13px;">Kelas</label>
                <select name="kelas_id" class="form-input" onchange="this.form.submit()">
                    <option value="">-- Pilih Kelas --</option>
                    @foreach($kelasList as $k)
                    <option value="{{ $k->id }}" {{ $kelasTerpilih && $kelasTerpilih->id == $k->id ? 'selected' : '' }}>
                        {{ $k->nama }} ({{ $k->jenis }})
                    </option>
                    @endforeach
                </select>
            </div>
            @if($penilaianTerpilih && $kelasTerpilih && $siswaList->isNotEmpty())
            <div>
                <label class="form-label" style="display: block; margin-bottom: 6px; font-size: 13px;">&nbsp;</label>
                <a href="{{ route('admin.penilaian-rapor-internal.rekap-nilai.export', ['penilaian_id' => $penilaianTerpilih->id, 'kelas_id' => $kelasTerpilih->id]) }}" class="btn-tartil-outline" style="font-size: 13px; text-decoration: none; white-space: nowrap;">Export Excel</a>
            </div>
            @endif
        </form>

        @if($penilaianTerpilih && $kelasTerpilih)
        @php
            $jumlahLulus = collect($rekapData)->where('lulus', true)->count();
            $jumlahTidakLulus = collect($rekapData)->where('lulus', false)->count();
        @endphp
        <div style="margin-top: 12px; padding: 10px 14px; background: #E9F0E9; border-radius: 8px; font-size: 13px; color: #5A7D5A;">
            <strong>{{ $penilaianTerpilih->nama }}</strong> — Semester {{ $penilaianTerpilih->semester->nama ?? '-' }}
            <span style="margin-left: 12px;">Kelas: <strong>{{ $kelasTerpilih->nama }} ({{ $kelasTerpilih->jenis }})</strong> · Guru: <strong>{{ $kelasTerpilih->guru->nama ?? '-' }}</strong> · {{ $siswaList->count() }} siswa</span>
            <span style="margin-left: 12px;">Rumus: <strong>Nilai Rapor = rata-rata Penilaian Internal</strong> · KKM {{ \App\Http\Controllers\PenilaianRaporInternalController::KKM }}</span>
        </div>
        <div style="margin-top: 8px; display: flex; gap: 12px; font-size: 12px;">
            <span style="font-weight: 700; color: #5A7D5A;">Lulus: {{ $jumlahLulus }} siswa</span>
            <span style="font-weight: 700; color: #A85A52;">Tidak Lulus: {{ $jumlahTidakLulus }} siswa</span>
        </div>
        @endif
    </div>

    @if($kelasTerpilih && !$penilaianTerpilih)
    <div class="card-tartil" style="text-align: center; padding: 40px;">
        <p style="color: var(--text-muted);">Belum ada penilaian rapor untuk filter ini.</p>
    </div>
    @elseif($kelasTerpilih && $siswaList->isEmpty())
    <div class="card-tartil" style="text-align: center; padding: 40px;">
        <p style="color: var(--text-muted);">Tidak ada siswa aktif di kelas ini.</p>
    </div>
    @elseif($penilaianTerpilih && $kelasTerpilih)
    <div class="card-tartil table-responsive" style="padding: 0;">
        <table class="table-tartil" style="font-size: 12px;">
            <thead>
                <tr style="background: var(--surface);">
                    <th style="width: 30px; text-align: center;">No</th>
                    <th style="min-width: 120px;">Nama</th>
                    @foreach($indikators as $ind)
                    <th style="text-align: center; min-width: 55px; font-size: 10px;">
                        <div style="max-width: 70px; word-wrap: break-word; line-height: 1.2;">{{ $ind->nama_indikator }}</div>
                    </th>
                    @endforeach
                    <th style="text-align: center; min-width: 55px;">R2<br>Penilaian</th>
                    <th style="text-align: center; min-width: 55px;">R2<br>Harian<br><span style="font-size: 9px; font-weight: 400;">(info)</span></th>
                    <th style="text-align: center; min-width: 55px; background: #E9F0E9;">Nilai<br>Rapor</th>
                    <th style="text-align: center; min-width: 90px;">Keterangan<br><span style="font-size: 9px; font-weight: 400;">(KKM {{ \App\Http\Controllers\PenilaianRaporInternalController::KKM }})</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($siswaList as $i => $s)
                @php $rd = $rekapData[$s->id] ?? null; @endphp
                <tr>
                    <td style="text-align: center;">{{ $i + 1 }}</td>
                    <td style="font-weight: 500; white-space: nowrap;">
                        {{ $s->nama }}
                        <span style="font-size: 9px; color: var(--text-muted); display: block;">{{ $s->nis }}</span>
                    </td>
                    @foreach($indikators as $ind)
                    @php $n = $rd['nilai_per_indikator'][$ind->id] ?? null; @endphp
                    <td style="text-align: center;">
                        @if($n !== null)
                            <span style="font-weight: 600; color: {{ $n >= 80 ? '#5A7D5A' : ($n >= 60 ? '#D4A373' : '#A85A52') }}">{{ $n }}</span>
                        @else
                            <span style="color: #ccc;">-</span>
                        @endif
                    </td>
                    @endforeach
                    <td style="text-align: center;">
                        @if($rd)
                            <span class="badge-subject" style="font-size: 11px; background: #E9F0E9; color: #5A7D5A;">{{ $rd['r2_penilaian'] }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if($rd)
                            <span class="badge-subject" style="font-size: 11px;">{{ $rd['r2_harian'] }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td style="text-align: center; background: #f8faf8;">
                        @if($rd)
                            <span style="font-size: 14px; font-weight: 700; color: {{ $rd['r2_akhir'] >= 80 ? '#5A7D5A' : ($rd['r2_akhir'] >= 60 ? '#D4A373' : '#A85A52') }}">{{ $rd['r2_akhir'] }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if($rd)
                            <span style="font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: {{ $rd['lulus'] ? '#E9F0E9' : '#ffebee' }}; color: {{ $rd['lulus'] ? '#5A7D5A' : '#A85A52' }};">
                                {{ $rd['lulus'] ? 'LULUS' : 'TIDAK LULUS' }}
                            </span>
                        @else
                            -
                        @endif
                    </td>
                </tr>
                @endforeach
                {{-- Baris rata-rata per indikator --}}
                @if($siswaList->isNotEmpty())
                <tr style="background: var(--surface); font-weight: 700;">
                    <td colspan="4" style="text-align: right;">RATA-RATA</td>
                    @foreach($indikators as $ind)
                    @php
                        $vals = array_filter(array_map(fn ($s) => $rekapData[$s->id]['nilai_per_indikator'][$ind->id] ?? null, $siswaList->all()), fn ($v) => $v !== null);
                    @endphp
                    <td style="text-align: center;">
                        {{ count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : '-' }}
                    </td>
                    @endforeach
                    <td style="text-align: center;">{{ round(collect($rekapData)->avg('r2_penilaian') ?? 0, 1) }}</td>
                    <td style="text-align: center;">{{ round(collect($rekapData)->avg('r2_harian') ?? 0, 1) }}</td>
                    <td style="text-align: center; background: #E9F0E9;">{{ round(collect($rekapData)->avg('r2_akhir') ?? 0, 1) }}</td>
                    <td style="text-align: center; font-size: 11px;">
                        {{ collect($rekapData)->where('lulus', true)->count() }} LULUS / {{ collect($rekapData)->where('lulus', false)->count() }} TIDAK
                    </td>
                </tr>
                @endif
            </tbody>
        </table>
    </div>
    @else
    <div class="card-tartil" style="text-align: center; padding: 60px 40px;">
        <p style="color: var(--text-muted);">Pilih penilaian dan kelas untuk melihat rekap nilai.</p>
    </div>
    @endif
</div>
@endsection
