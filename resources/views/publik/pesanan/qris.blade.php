<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $judul }}</title>
    <style>
        body { background: #f4f4f4; font-family: sans-serif; text-align: center; padding: 40px 20px; }
        .qris-box { background: white; max-width: 400px; margin: 0 auto; padding: 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); }
        h2 { color: #fd020f; margin-top: 0; }
        .img-qris { width: 100%; max-width: 250px; border: 2px solid #eee; border-radius: 10px; margin: 20px 0; }
        .belum-qris { background: #fff8e1; color: #8d6e00; border: 1px dashed #e0b93b; border-radius: 10px; padding: 18px; font-size: 14px; margin: 20px 0; }
        .total { font-size: 24px; color: #fd020f; font-weight: bold; margin: 6px 0 18px; }
        .btn-lanjut { display: block; background: #25D366; color: white; text-decoration: none; padding: 15px; border-radius: 8px; font-weight: bold; margin-top: 20px; }
        .btn-klaim { width: 100%; background: #fd020f; color: white; border: none; padding: 15px; border-radius: 8px; font-weight: bold; font-size: 15px; cursor: pointer; margin-top: 20px; }
        .btn-klaim:hover { background: #d10000; }
        .catatan { font-size: 13px; color: #666; margin-top: 10px; }
        .galat { background: #fdecea; color: #b71c1c; padding: 10px; border-radius: 8px; font-size: 13px; margin-top: 14px; }
    </style>
</head>
<body>
    <div class="qris-box">
        <h2>Pembayaran QRIS</h2>
        <p>Order ID: <b>#{{ $pesanan->order_id }}</b></p>
        <p style="color:#666; font-size:14px;">Silakan scan kode QRIS <b>{{ $namaOutlet }}</b> menggunakan aplikasi M-Banking atau E-Wallet Anda (Dana, Ovo, Gopay, dll).</p>

        @if ($gambarQris)
            <img src="{{ $gambarQris }}" alt="QRIS {{ $namaOutlet }}" class="img-qris">
        @else
            {{-- Kode QR outlet belum dipasang pemilik. Lebih baik konsumen
                 bertanya ke kasir daripada memindai gambar yang salah. --}}
            <div class="belum-qris">
                <b>QRIS {{ $namaOutlet }} belum dipasang.</b>
                Silakan bayar tunai atau transfer di kasir, lalu tekan tombol di bawah
                supaya pedagang bersiap memeriksa mutasinya.
            </div>
        @endif

        <p style="margin-bottom:0; font-size:13px; color:#666;">Nomor yang harus dibayar</p>
        <div class="total">Rp{{ number_format((float) $pesanan->total_bayar, 0, ',', '.') }}</div>

        {{-- Pengakuan sudah bayar. Angka uang tidak dinyatakan masuk sebelum
             pedagang memeriksa mutasi rekeningnya sendiri. --}}
        <form method="POST" action="{{ route('pesanan.konfirmasi_bayar', $pesanan->order_id) }}">
            @csrf
            <input type="hidden" name="phone_key" value="{{ $phoneKey }}">
            <button type="submit" class="btn-klaim">Saya Sudah Bayar</button>
            <p class="catatan">Pedagang akan memeriksa mutasi dulu. Status pesanan berubah setelah pembayaran diverifikasi.</p>
        </form>

        @if ($errors->any())
            <div class="galat">{{ $errors->first() }}</div>
        @endif

        {{-- Tombol menuju halaman pelacakan tanpa mengakui pembayaran --}}
        <a href="{{ route('tracking.detail', ['id' => $pesanan->order_id, 'source' => 'checkout', 'phone_key' => $phoneKey]) }}" class="btn-lanjut">Lacak Pesanan &rarr;</a>
    </div>
</body>
</html>
