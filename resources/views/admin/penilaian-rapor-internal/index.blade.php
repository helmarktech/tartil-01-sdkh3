@extends('layouts.admin')
@section('title', 'Penilaian Rapor Internal')

@section('content')
<div>
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title-display">Penilaian Rapor Internal</h1>
            <p class="page-subtitle">Buat penilaian untuk guru mengisi nilai siswa</p>
        </div>
        <a href="{{ route('admin.penilaian-rapor-internal.capaian-kelas') }}" class="btn-tartil-outline" style="text-decoration: none; margin-right: 8px;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.9 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            Setting Capaian Kelas
        </a>
        <a href="{{ route('admin.penilaian-rapor-internal.import') }}" class="btn-tartil-outline" style="text-decoration: none;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            Import Nilai via Excel
        </a>
    </div>

    {{-- Form Buat --}}
    <div class="card-tartil" style="margin-bottom: 20px; padding: 24px;">
        <h3 style="font-size: 16px; margin-bottom: 16px; color: var(--text-primary); font-weight: 600;">Buat Penilaian Baru</h3>
        <form method="POST" action="{{ route('admin.penilaian-rapor-internal.store') }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;">
            @csrf
            <div style="flex: 1; min-width: 200px;">
                <label class="form-label" style="display: block; margin-bottom: 6px; font-size: 13px;">Nama Penilaian</label>
                <input type="text" name="nama" class="form-input" placeholder="Contoh: Penilaian Ganjil 2025/2026" required>
            </div>
            <div style="min-width: 200px;">
                <label class="form-label" style="display: block; margin-bottom: 6px; font-size: 13px;">Semester</label>
                <select name="semester_id" class="form-input" required>
                    @foreach(\App\Models\Semester::orderBy('tanggal_mulai', 'desc')->get() as $s)
                    <option value="{{ $s->id }}">{{ $s->nama }} ({{ $s->tahunAjaran->nama ?? '-' }})</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-tartil">Buat</button>
        </form>
    </div>

    {{-- List --}}
    <div class="card-tartil table-responsive">
        <table class="table-tartil">
            <thead>
                <tr>
                    <th>Nama Penilaian</th>
                    <th>Semester</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($penilaians as $p)
                <tr>
                    <td style="font-weight: 500;">{{ $p->nama }}</td>
                    <td>{{ $p->semester->nama ?? '-' }}</td>
                    <td>
                        @if($p->status == 'aktif')
                            <span class="badge-success">Aktif</span>
                        @else
                            <span class="badge-subject">Selesai</span>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.penilaian-rapor-internal.destroy', $p->id) }}" style="display:inline;" onsubmit="return confirm('Hapus penilaian ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-tartil-danger" style="padding: 6px 12px; font-size: 12px;">Hapus</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: 40px;">Belum ada penilaian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $penilaians->links() }}
</div>
@endsection
