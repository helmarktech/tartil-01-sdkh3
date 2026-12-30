@extends('layouts.siswa')

@section('title', 'Rapor Saya')

@section('content')
<div class="sr-wrap">

    {{-- Header --}}
    <div class="siswa-page-header">
        <div class="siswa-page-icon" style="background: linear-gradient(135deg, #1565c0, #1e3a8a);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
        </div>
        <div>
            <h1 class="siswa-page-title">Rapor Saya</h1>
            <p class="siswa-page-subtitle">Hasil belajar per semester — termasuk semester yang sedang berjalan</p>
        </div>
    </div>

    {{-- Daftar Rapor --}}
    @if(count($raporList) > 0)
    <div class="sr-list">
        @foreach($raporList as $r)
        <div class="sr-card">
            {{-- Badge Semester --}}
            <div class="sr-card-badge" style="{{ ($r['berjalan'] ?? false) ? 'background: #0c8a5f;' : '' }}">
                {{ $r['semester']->tahun_ajaran }} {{ ucfirst($r['semester']->jenis) }}{{ ($r['berjalan'] ?? false) ? ' · BERJALAN' : '' }}
            </div>

            {{-- Info Grid --}}
            <div class="sr-grid" style="grid-template-columns: repeat(3, 1fr);">
                <div class="sr-stat">
                    <div class="sr-stat-num {{ $r['r2_akhir'] !== null && $r['r2_akhir'] >= 80 ? 'good' : ($r['r2_akhir'] !== null && $r['r2_akhir'] >= 60 ? 'mid' : 'low') }}">
                        {{ $r['r2_akhir'] ?? '—' }}
                    </div>
                    <div class="sr-stat-label">Nilai Rapor</div>
                </div>
                <div class="sr-stat">
                    <div class="sr-stat-num">{{ $r['r2_harian'] }}</div>
                    <div class="sr-stat-label">R2 Harian (info)</div>
                </div>
                <div class="sr-stat">
                    <div class="sr-stat-num">{{ $r['r2_penilaian'] ?? '—' }}</div>
                    <div class="sr-stat-label">R2 Penilaian</div>
                </div>
            </div>

            {{-- Predikat + Kelulusan (KKM per semester) --}}
            <div class="sr-predikat {{ match($r['predikat']) { 'ISTIMEWA', 'SANGAT BAIK' => 'a', 'BAIK' => 'b', 'CUKUP BAIK' => 'c', default => 'd' } }}">
                {{ $r['predikat'] }}
            </div>
            @if($r['lulus'] !== null)
            <div style="text-align: center; margin-bottom: 14px;">
                <span style="font-size: 11px; font-weight: 700; padding: 3px 12px; border-radius: 999px; background: {{ $r['lulus'] ? '#E9F0E9' : '#ffebee' }}; color: {{ $r['lulus'] ? '#5A7D5A' : '#A85A52' }};">
                    {{ $r['lulus'] ? 'LULUS (KKM '.$r['kkm'].')' : 'TIDAK LULUS (KKM '.$r['kkm'].')' }}
                </span>
            </div>
            @endif

            {{-- Lihat & Download Rapor (hanya semester ditutup) --}}
            @if(!($r['berjalan'] ?? false))
            <a href="{{ route('siswa.rapor', ['semester_id' => $r['semester']->id]) }}" class="sr-download" target="_blank" rel="noopener">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                Lihat Rapor PDF
            </a>
            @else
            <div style="text-align: center; font-size: 12px; color: var(--ink-muted, #78716c);">Semester sedang berjalan — nilai masih dapat berubah sampai semester ditutup.</div>
            @endif
        </div>
        @endforeach
    </div>
    @else
    <div class="sr-empty">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
        <h3>Belum Ada Rapor</h3>
        <p>Rapor akan tersedia setelah ada penilaian rapor yang diisi guru.</p>
    </div>
    @endif

</div>

<style>
/* sr-wrap — mengikuti lebar .tartil-content, tidak pakai max-width sendiri */
.sr-wrap { width: 100%; }
.sr-head { margin-bottom: 24px; }
.sr-title { font-size: 22px; font-weight: 800; letter-spacing: -0.5px; margin: 0; }
.sr-sub { font-size: 13px; color: #78716c; margin: 4px 0 0; }

.sr-list { display: flex; flex-direction: column; gap: 16px; }

.sr-card {
    background: #fff; border: 1px solid #e7e5e4; border-radius: 14px;
    padding: 24px; position: relative;
    transition: all 0.2s;
}
.sr-card:hover { border-color: #d6d3d1; box-shadow: 0 4px 20px rgba(0,0,0,0.04); }

.sr-card-badge {
    position: absolute; top: -1px; right: 20px;
    background: #1c1917; color: #fff;
    padding: 4px 14px; border-radius: 0 0 10px 10px;
    font-size: 11px; font-weight: 700; letter-spacing: 0.5px;
}

.sr-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 16px; }
@media (max-width: 560px) { .sr-grid { grid-template-columns: repeat(2, 1fr); } }

.sr-stat { text-align: center; }
.sr-stat-num { font-size: 24px; font-weight: 800; letter-spacing: -0.5px; color: #1c1917; }
.sr-stat-num.good { color: #166534; }
.sr-stat-num.mid { color: #854d0e; }
.sr-stat-num.low { color: #991b1b; }
.sr-stat-label { font-size: 11px; color: #78716c; margin-top: 2px; }

.sr-bck-mini { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
.sr-bck-tag { padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; font-family: 'JetBrains Mono', monospace; }
.sr-bck-tag-b { background: #f0fdf4; color: #166534; }
.sr-bck-tag-c { background: #fefce8; color: #854d0e; }
.sr-bck-tag-k { background: #fef2f2; color: #991b1b; }

.sr-predikat { padding: 8px 16px; border-radius: 10px; font-size: 13px; font-weight: 700; margin-bottom: 16px; text-align: center; }
.sr-predikat.a { background: #f0fdf4; color: #166534; }
.sr-predikat.b { background: #e0f2fe; color: #075985; }
.sr-predikat.c { background: #fefce8; color: #854d0e; }
.sr-predikat.d { background: #fef2f2; color: #991b1b; }

.sr-download {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 10px 20px; background: #1c1917; color: #fff;
    border-radius: 10px; font-size: 13px; font-weight: 600;
    text-decoration: none; transition: all 0.15s;
    width: 100%; justify-content: center;
}
.sr-download:hover { background: #44403c; transform: translateY(-1px); }

.sr-empty { text-align: center; padding: 60px 20px; color: #a8a29e; }
.sr-empty svg { margin-bottom: 16px; opacity: 0.3; }
.sr-empty h3 { font-size: 16px; color: #44403c; margin-bottom: 8px; }
.sr-empty p { font-size: 13px; line-height: 1.6; }
</style>
@endsection
