@extends('layouts.admin')

@section('title', 'Statistik')

@section('content')
{{-- Chart.js CDN --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
.stat-card {
    background: #ffffff;
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}
.stat-card-title {
    font-size: 13px;
    font-weight: 600;
    color: #555;
    margin-bottom: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.chart-container {
    position: relative;
    height: 260px;
}
.ta-section {
    margin-bottom: 32px;
}
.ta-header {
    font-size: 18px;
    font-weight: 700;
    color: #1a1a2e;
    margin-bottom: 16px;
    padding-bottom: 8px;
    border-bottom: 2px solid #0c8a5f;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.ta-header .ta-status {
    font-size: 11px;
    padding: 3px 12px;
    border-radius: 20px;
    font-weight: 600;
}
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 16px;
}
.summary-box {
    background: #ffffff;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    padding: 16px;
    text-align: center;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.summary-box .val {
    font-size: 24px;
    font-weight: 700;
    color: #0c8a5f;
}
.summary-box .lbl {
    font-size: 11px;
    color: #888;
    margin-top: 4px;
}
.grid-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin-bottom: 20px;
}
.mq-bar-item {
    background: #f8faf8;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 8px;
    border-left: 4px solid #0c8a5f;
}
.mq-bar-label {
    font-size: 12px;
    font-weight: 600;
    color: #333;
    margin-bottom: 6px;
}
.mq-bar-track {
    height: 24px;
    background: #e8e8e8;
    border-radius: 12px;
    overflow: hidden;
    position: relative;
}
.mq-bar-fill {
    height: 100%;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    padding-right: 10px;
    font-size: 11px;
    font-weight: 700;
    color: #fff;
    transition: width 1s ease;
}
.badge-green { background: #0c8a5f; }
.badge-blue { background: #1565c0; }
.badge-orange { background: #e65100; }
.empty-state {
    text-align: center;
    padding: 48px;
    color: #888;
    font-size: 14px;
}
.doughnut-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.page-intro {
    background: #e8f5e9;
    border: 1px solid #c8e6c9;
    border-radius: 12px;
    padding: 20px 24px;
    margin-bottom: 24px;
}
</style>

<div class="page-header" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 class="page-title-display" style="font-family: 'DM Serif Display', serif; font-size: 28px; margin: 0; color: #1a1a2e;">Statistik</h1>
        <p style="color: #666; font-size: 14px; margin: 4px 0 0;">Dashboard grafik perkembangan 3 Tahun Ajaran terakhir</p>
    </div>
    <a href="{{ route('admin.statistik.export') }}" class="btn-tartil" style="text-decoration: none;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        Export Excel Lengkap
    </a>
</div>

<div class="page-intro">
    <h2 style="font-size: 16px; font-weight: 700; color: #1a1a2e; margin-bottom: 6px;">&#128202; Perbandingan 3 Tahun Ajaran</h2>
    <p style="font-size: 13px; color: #555; margin: 0;">Data ditampilkan per TA: TA aktif + 2 TA sebelumnya. TA tanpa data akan menunjukkan grafik kosong (nilai 0).</p>
</div>

@if(empty($chartData['taLabels']))
    <div class="empty-state">
        <div style="font-size: 48px; margin-bottom: 16px;">&#128202;</div>
        <h3>Belum ada data statistik</h3>
        <p>Data akan muncul setelah ada semester yang ditutup dan di-lock.</p>
    </div>
@else

    {{-- ══════ GRAFIK PER SEMESTER (semua TA) ══════ --}}
    <div class="grid-2">
        <div class="stat-card">
            <div class="stat-card-title">&#128200; Nilai Rapor per Semester</div>
            <div class="chart-container"><canvas id="chartR2Akhir"></canvas></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-title">&#128200; Perbandingan R2 Harian (info) vs R2 Penilaian</div>
            <div class="chart-container"><canvas id="chartR2Compare"></canvas></div>
        </div>
    </div>

    <div class="grid-2">
        <div class="stat-card">
            <div class="stat-card-title">&#128101; Jumlah Siswa per Semester</div>
            <div class="chart-container"><canvas id="chartSiswa"></canvas></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-title">&#128218; Rata-rata Hari Mengaji per Semester</div>
            <div class="chart-container"><canvas id="chartJurnal"></canvas></div>
        </div>
    </div>

    {{-- ══════ PERBANDINGAN HAFALAN PER TA ══════ --}}
    <div class="grid-2" style="margin-bottom: 20px;">
        <div class="stat-card">
            <div class="stat-card-title">&#128218; Juz Tuntas per Tahun Ajaran</div>
            <div class="chart-container"><canvas id="chartHafalan"></canvas></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-title">&#128218; Hafalan — Ringkasan per Tahun Ajaran</div>
            <div class="table-responsive">
                <table class="table-tartil" style="font-size: 13px;">
                    <thead>
                        <tr>
                            <th>Metrik</th>
                            @foreach($chartData['taLabels'] as $ta)
                            <th style="text-align: center;">TA {{ $ta }}@if($loop->last) <span class="badge-success" style="font-size: 9px;">AKTIF</span>@endif</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Setoran Hafal (entri)</td>
                            @foreach($chartData['taLabels'] as $ta)
                            <td style="text-align: center;">{{ $chartData['hafalanTA'][$ta]['setoran'] ?? 0 }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Juz Tuntas (100% ayat)</td>
                            @foreach($chartData['taLabels'] as $ta)
                            <td style="text-align: center;"><strong>{{ $chartData['hafalanTA'][$ta]['juzTuntas'] ?? 0 }}</strong></td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Siswa Menyetor</td>
                            @foreach($chartData['taLabels'] as $ta)
                            <td style="text-align: center;">{{ $chartData['hafalanTA'][$ta]['siswaPenyetor'] ?? 0 }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Siswa Tuntas ≥ 1 Juz</td>
                            @foreach($chartData['taLabels'] as $ta)
                            <td style="text-align: center;"><strong>{{ $chartData['hafalanTA'][$ta]['siswaTuntas'] ?? 0 }}</strong></td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Rata-rata Juz Tuntas per Siswa</td>
                            @foreach($chartData['taLabels'] as $ta)
                            <td style="text-align: center;">{{ $chartData['hafalanTA'][$ta]['rataJuzTuntas'] ?? 0 }}</td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ══════ PERBANDINGAN RINGKASAN PER TA ══════ --}}
    @php
        // Agregat munaqosyah per TA untuk baris tabel perbandingan
        $mqRows = [];
        foreach ($chartData['taLabels'] as $ta) {
            $mqT = collect($chartData['munaqosyah'][$ta] ?? []);
            $peserta = $mqT->sum('total');
            $lulus = $mqT->sum('lulus');
            $mqRows[$ta] = [
                'peserta' => $peserta,
                'lulus' => $lulus,
                'persen' => $peserta > 0 ? round(($lulus / $peserta) * 100, 1) : 0,
            ];
        }
    @endphp
    <div class="stat-card" style="margin-bottom: 20px;">
        <div class="stat-card-title">&#128202; Perbandingan Ringkasan per Tahun Ajaran</div>
        <div class="table-responsive">
            <table class="table-tartil" style="font-size: 13px;">
                <thead>
                    <tr>
                        <th>Metrik</th>
                        @foreach($chartData['taLabels'] as $ta)
                        <th style="text-align: center;">TA {{ $ta }}@if($loop->last) <span class="badge-success" style="font-size: 9px;">AKTIF</span>@endif</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Total Siswa</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;"><strong>{{ $chartData['perTA'][$ta]['totalSiswa'] ?? 0 }}</strong></td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Jumlah Semester</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $chartData['perTA'][$ta]['totalSemester'] ?? 0 }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Nilai Rapor Rata-rata</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $chartData['perTA'][$ta]['rataR2Akhir'] ?? 0 }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Mengaji Rata-rata (hari)</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $chartData['perTA'][$ta]['rataMengaji'] ?? 0 }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Siswa Lulus (KKM 80)</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;"><strong style="color: #5A7D5A;">{{ $chartData['perTA'][$ta]['lulus'] ?? 0 }}</strong></td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Siswa Tidak Lulus</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;"><strong style="color: #A85A52;">{{ $chartData['perTA'][$ta]['tidakLulus'] ?? 0 }}</strong></td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Peserta Munaqosyah</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $mqRows[$ta]['peserta'] }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>Lulus Munaqosyah</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $mqRows[$ta]['lulus'] }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td>% Kelulusan Munaqosyah</td>
                        @foreach($chartData['taLabels'] as $ta)
                        <td style="text-align: center;">{{ $mqRows[$ta]['persen'] }}%</td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- ══════ KELULUSAN PER SEMESTER (KKM 80) ══════ --}}
    <div class="stat-card" style="margin-bottom: 20px;">
        <div class="stat-card-title">&#127942; Kelulusan per Semester (KKM 80) — Lulus vs Tidak Lulus</div>
        <div class="chart-container"><canvas id="chartKelulusan"></canvas></div>
    </div>

    {{-- ══════ PERBANDINGAN MUNAQOSYAH PER TINGKAT ══════ --}}
    <div class="stat-card" style="margin-bottom: 20px;">
        <div class="stat-card-title">&#127942; Perbandingan Munaqosyah per TA — % Kelulusan per Tingkat</div>
        <div class="chart-container"><canvas id="chartMqCompare"></canvas></div>
    </div>

    <script>
    const labels = @json($chartData['semesterLabels'] ?? []);
    const colors = {
        green: '#0c8a5f', greenLight: 'rgba(12,138,95,0.2)',
        blue: '#1565c0', blueLight: 'rgba(21,101,192,0.2)',
        orange: '#e65100', orangeLight: 'rgba(230,81,0,0.2)',
        purple: '#6a1b9a', purpleLight: 'rgba(106,27,154,0.2)',
    };

    // Chart 1: Nilai Rapor
    new Chart(document.getElementById('chartR2Akhir'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Nilai Rapor',
                data: @json($chartData['r2Akhir'] ?? []),
                borderColor: colors.green, backgroundColor: colors.greenLight,
                fill: true, tension: 0.3, pointRadius: 5, pointBackgroundColor: colors.green,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, max: 100, ticks: { font: { size: 10 } } },
                x: { ticks: { font: { size: 9 } } }
            }
        }
    });

    // Chart 2: R2 Harian (info) vs R2 Penilaian
    new Chart(document.getElementById('chartR2Compare'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'R2 Harian (info)', data: @json($chartData['r2Harian'] ?? []), backgroundColor: colors.blue, borderRadius: 4 },
                { label: 'R2 Penilaian', data: @json($chartData['r2Penilaian'] ?? []), backgroundColor: colors.orange, borderRadius: 4 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top', labels: { font: { size: 11 } } } },
            scales: {
                y: { beginAtZero: true, max: 100, ticks: { font: { size: 10 } } },
                x: { ticks: { font: { size: 9 } } }
            }
        }
    });

    // Chart 3: Siswa
    new Chart(document.getElementById('chartSiswa'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{ label: 'Jumlah Siswa', data: @json($chartData['siswa'] ?? []), backgroundColor: colors.purple, borderRadius: 4 }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 9 } } } }
        }
    });

    // Chart 4: Jurnal
    new Chart(document.getElementById('chartJurnal'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Hari Mengaji (rata-rata)', data: @json($chartData['jurnalHari'] ?? []),
                borderColor: colors.orange, backgroundColor: colors.orangeLight,
                fill: true, tension: 0.3, pointRadius: 5, pointBackgroundColor: colors.orange,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 9 } } } }
        }
    });

    // Chart: Perbandingan Munaqosyah per TA per tingkat
    new Chart(document.getElementById('chartMqCompare'), {
        type: 'bar',
        data: {
            labels: @json(array_map(fn($ta) => 'TA '.$ta, $chartData['taLabels'] ?? [])),
            datasets: [
                { label: 'Unit', data: @json(array_map(fn($ta) => $chartData['munaqosyah'][$ta]['unit']['persentaseLulus'] ?? 0, $chartData['taLabels'])), backgroundColor: colors.green, borderRadius: 4 },
                { label: 'Yayasan', data: @json(array_map(fn($ta) => $chartData['munaqosyah'][$ta]['yayasan']['persentaseLulus'] ?? 0, $chartData['taLabels'])), backgroundColor: colors.blue, borderRadius: 4 },
                { label: 'Pesantren', data: @json(array_map(fn($ta) => $chartData['munaqosyah'][$ta]['pesantren']['persentaseLulus'] ?? 0, $chartData['taLabels'])), backgroundColor: colors.orange, borderRadius: 4 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top', labels: { font: { size: 11 } } } },
            scales: { y: { beginAtZero: true, max: 100, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } }
        }
    });

    // Chart: Kelulusan per Semester (Lulus vs Tidak Lulus, KKM 80)
    new Chart(document.getElementById('chartKelulusan'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'Lulus (>= KKM 80)', data: @json($chartData['lulusSemester'] ?? []), backgroundColor: colors.green, borderRadius: 4 },
                { label: 'Tidak Lulus', data: @json($chartData['tidakLulusSemester'] ?? []), backgroundColor: '#ef5350', borderRadius: 4 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top', labels: { font: { size: 11 } } } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 9 } } } }
        }
    });

    // Chart: Juz Tuntas per TA
    new Chart(document.getElementById('chartHafalan'), {
        type: 'bar',
        data: {
            labels: @json(array_map(fn($ta) => 'TA '.$ta, $chartData['taLabels'] ?? [])),
            datasets: [{
                label: 'Juz Tuntas (100% ayat)',
                data: @json(array_map(fn($ta) => $chartData['hafalanTA'][$ta]['juzTuntas'] ?? 0, $chartData['taLabels'])),
                backgroundColor: colors.purple, borderRadius: 4,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } }
        }
    });
    </script>

@endif
@endsection
