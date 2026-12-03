@extends('layouts.admin')
@section('title', 'Setting Capaian Kelas')

@section('content')
<div>
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title-display">Setting Capaian Kelas</h1>
            <p class="page-subtitle">Pilih kelas yang menampilkan poin C Capaian Hafalan Siswa pada rapor PDF</p>
        </div>
        <a href="{{ route('admin.penilaian-rapor-internal.index') }}" class="btn-tartil-outline" style="text-decoration: none;">Kembali</a>
    </div>

    <div class="card-tartil" style="margin-bottom: 16px; padding: 14px 16px; background: #E9F0E9; border-radius: 8px; font-size: 13px; color: #5A7D5A;">
        Poin C memuat setoran hafalan berstatus <strong>hafal</strong> pada semester rapor, dipisahkan per juz.
        Kelas yang tidak dipilih tidak akan menampilkan poin C pada rapornya.
    </div>

    <form method="POST" action="{{ route('admin.penilaian-rapor-internal.capaian-kelas.simpan') }}">
        @csrf
        <div class="card-tartil" style="padding: 20px; margin-bottom: 16px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                <h3 style="font-size: 14px; margin: 0; color: var(--text-primary); font-weight: 600;">Daftar Kelas Tartil Aktif</h3>
                <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 12px; color: var(--text-muted);">
                    <input type="checkbox" id="check-all" onclick="document.querySelectorAll('.kelas-check').forEach(c => c.checked = this.checked)">
                    <span>Pilih Semua</span>
                </label>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px;">
                @foreach($kelasList as $kelas)
                <label style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; cursor: pointer; background: {{ $kelas->tampil_capaian_hafalan ? '#E9F0E9' : '#fff' }};">
                    <input type="checkbox" name="kelas_ids[]" value="{{ $kelas->id }}" class="kelas-check" {{ $kelas->tampil_capaian_hafalan ? 'checked' : '' }}>
                    <span style="font-size: 13px;">
                        <span style="font-weight: 600; color: var(--text-primary);">{{ $kelas->nama }}</span>
                        <span class="badge-subject" style="font-size: 10px;">{{ $kelas->jenis }}</span><br>
                        <span style="font-size: 11px; color: var(--text-muted);">{{ $kelas->guru->nama ?? '-' }}</span>
                    </span>
                </label>
                @endforeach
            </div>
            @if($kelasList->isEmpty())
            <p style="color: var(--text-muted); font-size: 13px; text-align: center; padding: 20px;">Belum ada kelas tartil aktif.</p>
            @endif
        </div>

        <button type="submit" class="btn-tartil">Simpan Pengaturan</button>
    </form>
</div>
@endsection
