@extends('layouts.owner')

@section('konten')
@php
    $item = $lokasiItem;
    $isEdit = $mode === 'edit';
    $kategori = $item->kategori ?? '';
@endphp
<div class="content">
    <button class="mobile-toggle" onclick="toggleSidebar()">
        <i class="ph-bold ph-list"></i>
    </button>

    <div class="page-header">
        <h2><i class="ph-fill ph-map-pin" style="color:#ff0000;"></i> {{ $isEdit ? 'Edit' : 'Tambah' }} Lokasi</h2>
        <a href="{{ route('owner.lokasi.index') }}" class="owner-btn owner-btn-muted">
            <i class="ph-bold ph-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="owner-card owner-form">
        <form method="POST" action="{{ route('owner.lokasi.simpan') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="id" value="{{ $item->id ?? '' }}">

            <label>Kategori</label>
            <select name="kategori" required>
                <option value="">-- Pilih Kategori --</option>
                <option value="Pusat" {{ $kategori === 'Pusat' ? 'selected' : '' }}>Pusat</option>
                <option value="Outlet" {{ $kategori === 'Outlet' ? 'selected' : '' }}>Outlet</option>
                <option value="Mitra" {{ $kategori === 'Mitra' ? 'selected' : '' }}>Mitra</option>
                <option value="Cabang" {{ $kategori === 'Cabang' ? 'selected' : '' }}>Cabang</option>
            </select>

            <label>Nama Outlet</label>
            <input type="text" name="nama" value="{{ $item->nama ?? '' }}" placeholder="Cth: Mitra 1 (Riki) - Pemuda" required>

            <label>Alamat Lengkap</label>
            <textarea name="alamat" rows="3" placeholder="Cth: Jl. Pemuda, Sunyaragi, samping Kodim..." required>{{ $item->alamat ?? '' }}</textarea>

            <label>Telepon / WhatsApp Outlet</label>
            <input type="text" name="telepon" value="{{ $item->telepon ?? '' }}" placeholder="Cth: 081200000001">

            <div class="owner-form-row">
                <div>
                    <label>Latitude</label>
                    <input type="text" name="latitude" value="{{ $item->latitude ?? '' }}" placeholder="Cth: -6.732023">
                </div>
                <div>
                    <label>Longitude</label>
                    <input type="text" name="longitude" value="{{ $item->longitude ?? '' }}" placeholder="Cth: 108.552316">
                </div>
            </div>

            <label>Teks Pencarian Peta (cadangan)</label>
            <input type="text" name="map_query" value="{{ $item->map_query ?? '' }}" placeholder="Cth: Indomaret Sutawinangun Cirebon">

            <div style="background:#e3f2fd; padding:15px; border-radius:8px; font-size:13px; color:#0d47a1; margin-bottom:20px;">
                <strong>Cara mendapatkan koordinat:</strong><br>
                Buka Google Maps, klik kanan titik lokasi, lalu salin angka koordinat. Angka pertama untuk Latitude, angka kedua untuk Longitude.<br>
                Bila titik belum diketahui, kosongkan koordinat dan isi teks pencarian peta. Tombol arah pada halaman lokasi akan membuka pencarian peta memakai teks tersebut.
            </div>

            <label>Gambar QRIS Outlet</label>
            @if ($item->url_qris)
                <img src="{{ $item->url_qris }}" alt="QRIS {{ $item->nama }}" style="display:block; width:180px; border-radius:10px; border:1px solid #eee; margin-bottom:8px;"
                     onerror="this.style.display='none';">
            @endif
            <input type="file" name="qris" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            <small style="display:block; margin-top:-12px; margin-bottom:20px; color:#777;">
                Gambar ini ditampilkan ke konsumen saat memilih pembayaran QRIS. Kosongkan jika tidak ingin mengganti.
            </small>

            <div class="owner-actions" style="margin-bottom:0;">
                <button type="submit" class="owner-btn owner-btn-primary">
                    <i class="ph-bold ph-floppy-disk"></i> Simpan Lokasi
                </button>
                <a href="{{ route('owner.lokasi.index') }}" class="owner-btn owner-btn-muted">Batal</a>
            </div>
        </form>
    </div>
</div>
@endsection
