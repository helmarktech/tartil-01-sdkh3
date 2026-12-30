@extends('layouts.admin')
@section('title', 'Perpindahan Guru')

@section('content')
<div>
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title-display">Perpindahan Guru</h1>
            <p class="page-subtitle">Penempatan guru per kelas tartil & reguler — bandingkan dengan guru semester sebelumnya</p>
        </div>
    </div>

    <div class="card-tartil" style="margin-bottom: 20px; padding: 12px 16px; background: #E9F0E9; border-left: 4px solid #5A7D5A;">
        <div style="font-size: 13px; color: #3d5a3d;">
            <strong>Label "Lama"</strong> = guru pengampu pada semester sebelumnya, ditandai otomatis saat semester baru diaktifkan.
            Pilih guru baru per kelas lalu klik Simpan — label "Lama" tidak ikut berubah sampai aktivasi semester berikutnya.
        </div>
    </div>

    <form method="POST" action="{{ route('admin.perpindahan-guru.update') }}">
        @csrf

        {{-- ══════ KELAS TARTIL ══════ --}}
        <div class="card-tartil table-responsive" style="padding: 0; margin-bottom: 24px;">
            <div style="padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="font-size: 15px; font-weight: 600; margin: 0; color: var(--text-primary);">Kelas Tartil</h3>
                <button type="submit" class="btn-tartil" style="font-size: 13px;">Simpan Penempatan Tartil</button>
            </div>
            <table class="table-tartil" style="font-size: 13px;">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;">No</th>
                        <th>Kelas</th>
                        <th style="text-align: center;">Siswa</th>
                        <th>Guru Lama <span style="font-size: 9px; font-weight: 400; color: var(--text-muted);">(semester sebelumnya)</span></th>
                        <th style="min-width: 220px;">Guru Baru</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($kelasTartil as $i => $k)
                    @php
                        $berubah = ($k->guru_lama_id ?? null) != ($k->guru_id ?? null);
                    @endphp
                    <tr>
                        <td style="text-align: center;">{{ $i + 1 }}</td>
                        <td>
                            <span style="font-weight: 600;">{{ $k->nama }}</span>
                            <span class="badge-subject" style="margin-left: 4px;">{{ $k->jenis }}</span>
                        </td>
                        <td style="text-align: center;">{{ $k->siswas_count }}</td>
                        <td>
                            @if($k->guruLama)
                                <span style="font-size: 11px; font-weight: 600; color: #856404; background: #FFF8E1; padding: 2px 8px; border-radius: 999px;">Lama: {{ $k->guruLama->nama }}</span>
                            @else
                                <span style="color: var(--text-muted);">-</span>
                            @endif
                        </td>
                        <td>
                            <select name="guru_tartil[{{ $k->id }}]" class="form-input" style="font-size: 13px; min-width: 200px; {{ $berubah ? 'border-color: #B8860B;' : '' }}">
                                <option value="">— Kosongkan —</option>
                                @foreach($guruTartilList as $g)
                                <option value="{{ $g->id }}" {{ $k->guru_id == $g->id ? 'selected' : '' }}>{{ $g->nama }}</option>
                                @endforeach
                            </select>
                            @if($berubah)
                            <div style="font-size: 10px; color: #B8860B; margin-top: 2px;">berubah dari semester lalu</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 32px;">Belum ada kelas tartil aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- ══════ KELAS REGULER ══════ --}}
        <div class="card-tartil table-responsive" style="padding: 0;">
            <div style="padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="font-size: 15px; font-weight: 600; margin: 0; color: var(--text-primary);">Kelas Reguler</h3>
                <button type="submit" class="btn-tartil" style="font-size: 13px;">Simpan Penempatan Reguler</button>
            </div>
            <table class="table-tartil" style="font-size: 13px;">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;">No</th>
                        <th>Kelas</th>
                        <th style="text-align: center;">Siswa</th>
                        <th>Guru Lama <span style="font-size: 9px; font-weight: 400; color: var(--text-muted);">(semester sebelumnya)</span></th>
                        <th style="min-width: 220px;">Guru Baru</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($kelasReguler as $i => $k)
                    @php
                        $berubah = ($k->guru_lama_id ?? null) != ($k->guru_pengampu_id ?? null);
                    @endphp
                    <tr>
                        <td style="text-align: center;">{{ $i + 1 }}</td>
                        <td><span style="font-weight: 600;">{{ $k->nama }}</span></td>
                        <td style="text-align: center;">{{ $k->siswas_count }}</td>
                        <td>
                            @if($k->guruLama)
                                <span style="font-size: 11px; font-weight: 600; color: #856404; background: #FFF8E1; padding: 2px 8px; border-radius: 999px;">Lama: {{ $k->guruLama->nama }}</span>
                            @else
                                <span style="color: var(--text-muted);">-</span>
                            @endif
                        </td>
                        <td>
                            <select name="guru_reguler[{{ $k->id }}]" class="form-input" style="font-size: 13px; min-width: 200px; {{ $berubah ? 'border-color: #B8860B;' : '' }}">
                                <option value="">— Kosongkan —</option>
                                @foreach($guruRegulerList as $g)
                                <option value="{{ $g->id }}" {{ $k->guru_pengampu_id == $g->id ? 'selected' : '' }}>{{ $g->nama }}</option>
                                @endforeach
                            </select>
                            @if($berubah)
                            <div style="font-size: 10px; color: #B8860B; margin-top: 2px;">berubah dari semester lalu</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 32px;">Belum ada kelas reguler aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
@endsection
