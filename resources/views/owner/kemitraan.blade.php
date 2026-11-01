@extends('layouts.owner')

@section('konten')
<div class="content">
    <button class="mobile-toggle" onclick="toggleSidebar()"><i class="ph-bold ph-list"></i></button>
    <div class="page-header"><h2><i class="ph-fill ph-handshake" style="color:#ff0000;"></i> Pengajuan Mitra Baru</h2></div>

    @php $kredensial = session('kredensial'); @endphp
    @if ($kredensial)
        {{-- Kredensial sementara sengaja hanya dikirim sekali lewat flash session. --}}
        <div class="card" style="border-left:5px solid #2e7d32; margin-bottom:20px;">
            <h3 style="margin:0 0 10px; font-size:15px; color:#2e7d32;"><i class="ph-fill ph-key"></i> Akun mitra siap disampaikan</h3>
            <p style="margin:0 0 10px; color:#666; font-size:13px;">
                Atas nama <b>{{ $kredensial['nama'] }}</b>. Simpan sekarang juga — kata sandi ini tidak akan ditampilkan lagi dan tidak pernah disimpan apa adanya di database.
            </p>
            <div style="display:flex; gap:20px; flex-wrap:wrap; font-size:14px;">
                <span>Username: <code style="background:#f1f3f5; padding:4px 8px; border-radius:5px;">{{ $kredensial['username'] }}</code></span>
                <span>Kata Sandi: <code style="background:#f1f3f5; padding:4px 8px; border-radius:5px;">{{ $kredensial['kata_sandi'] }}</code></span>
            </div>
        </div>
    @endif

    <div class="card" style="margin-bottom:20px; padding:16px 20px;">
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <a href="{{ route('owner.kemitraan') }}" class="btn {{ $statusTerpilih === null ? 'btn-muted' : 'btn-edit' }}">Semua</a>
            @foreach ($rekap as $status => $jumlah)
                <a href="{{ route('owner.kemitraan', ['status' => $status]) }}"
                   class="btn {{ $statusTerpilih === $status ? 'btn-muted' : 'btn-edit' }}"
                   style="text-decoration:none;">{{ $status }} ({{ $jumlah }})</a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <table class="native-table" style="min-width:1150px;"><thead><tr><th>No</th><th>Tanggal Masuk</th><th>Nama Lengkap</th><th>Lokasi Usaha</th><th>Pesan</th><th>Status</th><th>Aksi Owner</th></tr></thead><tbody>
            @php $no = 1; @endphp
            @forelse ($pengajuan as $p)
                <tr>
                    <td>{{ $no++ }}</td>
                    <td>{{ $p->tanggal ? \Illuminate\Support\Carbon::parse($p->tanggal)->translatedFormat('d M Y, H:i') : '-' }}</td>
                    <td><b>{{ $p->nama }}</b><br><a class="native-status" style="background:#e3f2fd; color:#1565c0;" target="_blank" href="{{ $p->tautan_wa }}"><i class="ph-fill ph-whatsapp-logo"></i> {{ $p->nomor_wa_tampil }}</a></td>
                    <td>{{ $p->lokasi_usaha ?: '-' }}</td>
                    <td style="max-width:220px;">{{ $p->pesan ? \Illuminate\Support\Str::limit($p->pesan, 55) : '-' }}</td>
                    <td>
                        <span class="native-status {{ $p->status === 'Disetujui' ? 'status-disetujui' : ($p->status === 'Ditolak' ? 'status-ditolak' : 'status-pending') }}">{{ $p->status }}</span>
                        @if (!$p->masih_diproses)
                            <div style="font-size:11px; color:#888; margin-top:6px;">
                                Diproses {{ $p->waktu_diproses ? $p->waktu_diproses->translatedFormat('d M Y, H:i') : '-' }}
                                oleh {{ $p->proses_oleh ?: 'sistem' }}
                            </div>
                            @if ($p->alasan_tolak)
                                <div style="font-size:11px; color:#c62828; margin-top:4px;">Alasan: {{ $p->alasan_tolak }}</div>
                            @endif
                        @endif
                    </td>
                    <td style="display:flex; gap:8px; flex-wrap:wrap;">
                        @if ($p->masih_diproses)
                            <form method="POST" action="{{ route('owner.kemitraan.setujui', ['id' => $p->id]) }}" class="form-confirm" data-pesan="Setujui pengajuan {{ $p->nama }} dan buat akun mitranya?">
                                @csrf
                                <button class="btn btn-add" style="margin:0; padding:8px 16px;"><i class="ph-bold ph-check"></i> Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('owner.kemitraan.tolak', ['id' => $p->id]) }}" style="display:inline-flex; gap:6px;">
                                @csrf
                                <input type="text" name="alasan" required placeholder="Alasan penolakan" style="width:150px; padding:8px; border:1px solid #ddd; border-radius:6px;">
                                <button class="btn btn-del"><i class="ph-bold ph-x"></i> Tolak</button>
                            </form>
                        @else
                            <a href="{{ route('owner.akun_mitra') }}" class="btn btn-muted"><i class="ph-bold ph-users-three"></i> Lihat Akun</a>
                        @endif
                        <form method="POST" action="{{ route('owner.kemitraan.hapus', ['id' => $p->id]) }}" class="form-confirm">
                            @csrf
                            <button class="btn btn-del"><i class="ph-bold ph-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; color:#888; padding:30px;">Belum ada pengajuan kemitraan pada status ini.</td></tr>
            @endforelse
        </tbody></table>
    </div>
</div>
@endsection
