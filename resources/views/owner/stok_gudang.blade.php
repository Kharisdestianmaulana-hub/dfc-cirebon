@extends('layouts.owner')

@section('konten')
<div class="content">
    <button class="mobile-toggle" onclick="toggleSidebar()"><i class="ph-bold ph-list"></i></button>
    <div class="page-header">
        <h2><i class="ph-fill ph-package" style="color:#ff0000;"></i> Master Stok Gudang</h2>
        <button class="btn btn-add" onclick="document.getElementById('formTambahStok').style.display = document.getElementById('formTambahStok').style.display === 'none' ? 'block' : 'none';"><i class="ph-bold ph-plus"></i> Tambah</button>
    </div>

    {{-- Formulir tambah barang gudang, tersembunyi sampai tombol ditekan --}}
    <div id="formTambahStok" class="native-filter owner-form" style="display:none;">
        <form method="POST" action="{{ route('owner.stok_gudang.tambah') }}">
            @csrf
            <div><label>Nama Barang</label><input type="text" name="nama_barang" required></div>
            <div><label>Stok Awal</label><input type="number" name="stok" min="0" required></div>
            <div><label>Satuan</label><input type="text" name="satuan" placeholder="Kg / Pack / Liter" required></div>
            <div>
                <label>Kategori</label>
                <input type="text" name="kategori" list="daftar-kategori" placeholder="Cth: Ayam Marinasi">
            </div>
            <div>
                <label>Pemilik Barang</label>
                <select name="mitra">
                    <option value="">Gudang Pusat (semua mitra boleh melihat)</option>
                    @foreach ($daftarMitra as $mitra)
                        <option value="{{ $mitra->username }}">Titipan mitra {{ $mitra->nama_mitra }}</option>
                    @endforeach
                </select>
            </div>
            <button class="owner-btn owner-btn-primary" type="submit"><i class="ph-bold ph-plus"></i> Tambah</button>
        </form>
    </div>

    {{-- Pilihan kategori yang sudah pernah dipakai, dipakai ulang oleh semua formulir --}}
    <datalist id="daftar-kategori">
        @foreach ($kategoriTerpakai as $kategori)
            <option value="{{ $kategori }}"></option>
        @endforeach
    </datalist>

    <div class="card">
        <table class="native-table"><thead><tr><th>No</th><th>Nama Barang</th><th>Kategori</th><th>Pemilik</th><th>Sisa</th><th>Satuan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
            @php $no = 1; @endphp
            @foreach ($stok as $item)
                @php $idFormulir = 'form-edit-stok-' . $item->id; @endphp
                <tr>
                    <td>{{ $no++ }}</td>
                    <td><input type="text" name="nama_barang" form="{{ $idFormulir }}" value="{{ $item->nama_barang }}" style="width:220px; border:none; font-weight:700;"></td>
                    <td><input type="text" name="kategori" form="{{ $idFormulir }}" value="{{ $item->kategori }}" list="daftar-kategori" placeholder="isi / pilih" style="width:150px; border:none;"></td>
                    <td>
                        <select name="mitra" form="{{ $idFormulir }}" style="width:170px; border:none; font-weight:700; color:{{ $item->milik_pusat ? '#555' : '#e65100' }};">
                            <option value="">Gudang Pusat</option>
                            @foreach ($daftarMitra as $mitra)
                                <option value="{{ $mitra->username }}" {{ $item->mitra_username === $mitra->username ? 'selected' : '' }}>{{ $mitra->nama_mitra }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td><input type="number" name="stok" form="{{ $idFormulir }}" value="{{ $item->stok }}" min="0" style="width:90px; border:none; font-weight:700;"></td>
                    <td><input type="text" name="satuan" form="{{ $idFormulir }}" value="{{ $item->satuan }}" style="width:100px; border:none;"></td>
                    <td><span class="native-status {{ $item->kritis ? 'status-kritis' : 'status-aman' }}"><i class="ph-bold ph-check"></i> {{ $item->kritis ? 'Kritis' : 'Aman' }}</span></td>
                    <td style="display:flex; gap:8px;">
                        {{-- Form diletakkan di dalam sel agar struktur tabel tetap valid --}}
                        <form id="{{ $idFormulir }}" method="POST" action="{{ route('owner.stok_gudang.edit') }}" style="display:contents;">
                            @csrf
                            <input type="hidden" name="id_barang" value="{{ $item->id }}">
                            <button class="btn btn-edit" type="submit"><i class="ph-bold ph-pencil-simple"></i> Edit</button>
                        </form>
                        <form method="POST" action="{{ route('owner.stok_gudang.hapus', ['id' => $item->id]) }}" class="form-confirm">
                            @csrf
                            <button class="btn btn-del" type="submit"><i class="ph-bold ph-trash"></i> Hapus</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody></table>
    </div>

    {{-- Tabel riwayat perubahan stok gudang --}}
    <div class="page-header" style="margin-top:35px;"><h2><i class="ph-fill ph-clock-counter-clockwise" style="color:#ff0000;"></i> Riwayat Perubahan Stok</h2></div>
    <div class="card">
        <table class="native-table"><thead><tr><th>Waktu Input</th><th>Oleh Admin</th><th>Nama Barang</th><th>Pemilik</th><th>Stok Awal</th><th>Stok Akhir</th><th>Perubahan</th></tr></thead><tbody>
            @foreach ($riwayat as $r)
                @php $selisih = (int) $r->selisih; @endphp
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->waktu ?? $r->tanggal ?? 'now')->translatedFormat('d M Y, H:i') }}</td>
                    <td>{{ $r->admin }}</td>
                    <td><b>{{ $r->nama_barang }}</b></td>
                    <td>{{ $r->mitra_username ? 'Titipan ' . $r->mitra_username : 'Gudang Pusat' }}</td>
                    <td>{{ $r->stok_lama }}</td>
                    <td>{{ $r->stok_baru }}</td>
                    <td style="font-weight:800; color:{{ $selisih < 0 ? '#d32f2f' : '#2e7d32' }};">{{ $selisih > 0 ? '+' : '' }}{{ $selisih }}</td>
                </tr>
            @endforeach
        </tbody></table>
    </div>
</div>
@endsection
