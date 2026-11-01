@extends('layouts.owner')

@section('konten')
@php
    // Nilai tertinggi dipakai sebagai skala batang grafik dan peta jam sibuk.
    $maksHari = max(1, ...array_column($perHari, 'nilai'));
    $maksJam = max(1, ...array_values($perJam));
    $puncakJam = array_keys($perJam, max($perJam))[0] ?? null;
@endphp
<div class="content">
    <button class="mobile-toggle" onclick="toggleSidebar()"><i class="ph-bold ph-list"></i></button>
    <div class="page-header"><h2><i class="ph-fill ph-receipt" style="color:#ff0000;"></i> Riwayat Penjualan</h2></div>

    {{-- Filter rentang tanggal dan outlet --}}
    <div class="native-filter">
        <form method="GET" action="{{ route('owner.riwayat_penjualan') }}">
            <div><label>Dari Tanggal</label><input type="date" name="tgl_mulai" value="{{ $tglMulai }}"></div>
            <div><label>Sampai Tanggal</label><input type="date" name="tgl_akhir" value="{{ $tglAkhir }}"></div>
            <div>
                <label>Pilih Outlet</label>
                <select name="outlet">
                    <option value="semua">-- Semua Outlet --</option>
                    @foreach ($outlets as $o)
                        <option value="{{ $o->username_admin }}" {{ $filterOutlet === $o->username_admin ? 'selected' : '' }}>{{ $o->nama }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-add" type="submit"><i class="ph-bold ph-funnel"></i> Tampilkan</button>
        </form>
        <div class="pil-rentang">
            <span>Cepat:</span>
            @foreach (['hari' => 'Hari ini', 'minggu' => '7 hari terakhir', 'bulan' => 'Bulan ini'] as $kode => $label)
                <a href="{{ route('owner.riwayat_penjualan', ['rentang' => $kode, 'outlet' => $filterOutlet]) }}"
                   class="pil {{ $rentangAktif === $kode ? 'pil-aktif' : '' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('owner.riwayat_penjualan', array_merge(request()->query(), ['unduh' => 'csv'])) }}"
               class="pil pil-unduh"><i class="ph-bold ph-download-simple"></i> Unduh CSV</a>
        </div>
    </div>

    {{-- Ringkasan periode --}}
    <div class="grid-ringkas">
        <div class="kotak-ringkas">
            <span class="label-ringkas">Pesanan</span>
            <b>{{ number_format($ringkas['jumlah'], 0, ',', '.') }}</b>
        </div>
        <div class="kotak-ringkas">
            <span class="label-ringkas">Nilai Transaksi</span>
            <b>Rp {{ number_format($ringkas['nilai'], 0, ',', '.') }}</b>
        </div>
        <div class="kotak-ringkas">
            <span class="label-ringkas">Rata-rata per Pesanan</span>
            <b>Rp {{ number_format($ringkas['rata'], 0, ',', '.') }}</b>
        </div>
        <div class="kotak-ringkas">
            <span class="label-ringkas">Selesai / Masih Berjalan</span>
            <b>{{ $ringkas['selesai'] }} <small style="color:#777;">/ {{ $ringkas['berjalan'] }}</small></b>
        </div>
    </div>

    {{-- Grafik nilai penjualan harian --}}
    <div class="card blok-grafik">
        <h3 class="judul-blok"><i class="ph-fill ph-chart-bar" style="color:#ff0000;"></i> Nilai Penjualan per Hari</h3>
        @if (count($perHari) === 0)
            <div class="native-empty">Belum ada hari yang bisa digambar pada rentang ini.</div>
        @else
            <div class="grafik-batang">
                @foreach ($perHari as $hari)
                    @php $tinggi = $hari['nilai'] > 0 ? max(3, (int) round($hari['nilai'] / $maksHari * 100)) : 1; @endphp
                    <div class="batang-satuan" title="{{ $hari['hari'] }}: {{ $hari['jumlah'] }} pesanan, Rp {{ number_format($hari['nilai'], 0, ',', '.') }}">
                        <div class="batang" style="height: {{ $tinggi }}%;"></div>
                        <span class="label-batang">{{ $hari['label'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Peta jam sibuk --}}
    <div class="card blok-grafik">
        <h3 class="judul-blok">
            <i class="ph-fill ph-clock" style="color:#ff0000;"></i> Peta Jam Sibuk
            @if ($puncakJam !== null && max($perJam) > 0)
                <small style="color:#777; font-weight:normal;">puncak pada {{ str_pad((string) $puncakJam, 2, '0', STR_PAD_LEFT) }}.00 ({{ max($perJam) }} pesanan)</small>
            @endif
        </h3>
        <div class="peta-jam">
            @foreach ($perJam as $jam => $jumlah)
                <div class="sel-jam {{ $jumlah > 0 ? 'terisi' : '' }}"
                     style="{{ $jumlah > 0 ? 'background: rgba(253,2,15,' . number_format(0.12 + ($jumlah / $maksJam) * 0.75, 2) . ');' : '' }}"
                     title="{{ str_pad((string) $jam, 2, '0', STR_PAD_LEFT) }}.00: {{ $jumlah }} pesanan">
                    <b>{{ str_pad((string) $jam, 2, '0', STR_PAD_LEFT) }}</b>
                    <small>{{ $jumlah }}</small>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Rincian per status dan per outlet --}}
    <div class="grid-dua">
        <div class="card blok-grafik">
            <h3 class="judul-blok"><i class="ph-fill ph-tag" style="color:#ff0000;"></i> Per Status Pesanan</h3>
            @forelse ($ringkas['status'] as $s)
                <div class="baris-rincian">
                    <span>{{ $s->status_pesanan }}</span>
                    <b>{{ $s->jumlah }} &middot; Rp {{ number_format((float) $s->nilai, 0, ',', '.') }}</b>
                </div>
            @empty
                <div class="native-empty">Tidak ada pesanan pada rentang ini.</div>
            @endforelse
        </div>
        <div class="card blok-grafik">
            <h3 class="judul-blok"><i class="ph-fill ph-storefront" style="color:#ff0000;"></i> Per Outlet</h3>
            @forelse ($ringkas['outlet'] as $o)
                <div class="baris-rincian">
                    <span>{{ $o->kode_outlet }}</span>
                    <b>{{ $o->jumlah }} &middot; Rp {{ number_format((float) $o->nilai, 0, ',', '.') }}</b>
                </div>
            @empty
                <div class="native-empty">Tidak ada pesanan pada rentang ini.</div>
            @endforelse
        </div>
    </div>

    <div class="card"><table class="native-table" style="min-width:1000px;"><thead><tr><th>Waktu Pesan</th><th>Order ID & Pemesan</th><th>Outlet</th><th>Detail Rincian (JSON)</th><th>Status</th><th>Total Bayar</th></tr></thead><tbody>
        @foreach ($orders as $o)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($o->waktu_pesan)->translatedFormat('d M Y, H:i') }}</td>
                <td><b>{{ $o->order_id }}</b><br>{{ $o->nama_pemesan }}<br><small>{{ $o->no_hp }}</small></td>
                <td>{{ $o->kode_outlet }}</td>
                <td><code style="font-size:11px; white-space:normal;">{{ substr($o->detail_pesanan ?? '-', 0, 120) }}</code></td>
                <td>{{ $o->status_pesanan }}</td>
                <td><b>Rp {{ number_format($o->total_bayar, 0, ',', '.') }}</b></td>
            </tr>
        @endforeach
        @if ($orders->count() === 0)
            <tr><td colspan="6" class="native-empty">Tidak ada transaksi pesanan web di periode ini.</td></tr>
        @endif
        <tr class="native-total-row"><td colspan="4" style="text-align:right;">TOTAL TERPILIH: &nbsp; {{ number_format($ringkas['jumlah'], 0, ',', '.') }} Pesanan</td><td colspan="2" style="color:#ff0000;">Rp {{ number_format($ringkas['nilai'], 0, ',', '.') }}<br><small style="color:#777; font-size:11px;">*Hanya dari pesanan web, seluruh periode terpilih</small></td></tr>
    </tbody></table>
    <div style="padding:14px 18px;">{{ $orders->links() }}</div>
    </div>
</div>

<style>
    .pil-rentang { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 12px; font-size: 13px; color: #777; }
    .pil { padding: 6px 12px; border-radius: 999px; border: 1px solid #e4e4e4; background: #fff; color: #444; text-decoration: none; }
    .pil:hover { border-color: #fd020f; color: #fd020f; }
    .pil-aktif { background: #fd020f; border-color: #fd020f; color: #fff; }
    .pil-unduh { background: #e8f5e9; border-color: #25D366; color: #1b7e3f; }
    .grid-ringkas { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px,1fr)); gap: 14px; margin: 18px 0; }
    .kotak-ringkas { background: #fff; border-radius: 12px; padding: 16px 18px; box-shadow: 0 4px 14px rgba(0,0,0,.05); }
    .kotak-ringkas .label-ringkas { display: block; font-size: 12px; color: #888; margin-bottom: 6px; }
    .kotak-ringkas b { font-size: 20px; color: #222; }
    .blok-grafik { padding: 18px 20px; margin-bottom: 18px; }
    .judul-blok { margin: 0 0 14px; font-size: 15px; color: #333; }
    .grafik-batang { display: flex; align-items: flex-end; gap: 3px; height: 170px; overflow-x: auto; padding-bottom: 4px; }
    .batang-satuan { flex: 1 0 22px; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
    .batang { width: 100%; max-width: 26px; background: linear-gradient(180deg,#fd020f,#ff6b6b); border-radius: 4px 4px 0 0; }
    .label-batang { font-size: 9px; color: #999; margin-top: 5px; white-space: nowrap; }
    .peta-jam { display: grid; grid-template-columns: repeat(auto-fit, minmax(52px,1fr)); gap: 6px; }
    .sel-jam { border: 1px solid #eee; border-radius: 8px; padding: 8px 4px; text-align: center; background: #fafafa; color: #777; }
    .sel-jam.terisi { color: #fff; border-color: transparent; }
    .sel-jam b { display: block; font-size: 13px; }
    .sel-jam small { font-size: 11px; opacity: .85; }
    .grid-dua { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px,1fr)); gap: 18px; }
    .baris-rincian { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px dashed #eee; font-size: 13px; }
    .baris-rincian:last-child { border-bottom: 0; }
</style>
@endsection
