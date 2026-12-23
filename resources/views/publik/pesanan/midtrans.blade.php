<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#fd020f" />
    <title>{{ $judul }}</title>
    <link rel="icon" type="image/jpg" href="{{ asset('assets/img/Logodexpress (2).jpg') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    @if ($clientKey !== '' && $snapToken !== '')
        <script src="{{ $snapJsUrl }}" data-client-key="{{ $clientKey }}"></script>
    @endif
    <style>
        body { background: #f4f4f4; font-family: sans-serif; text-align: center; padding: 40px 20px; margin: 0; }
        .kotak-bayar { background: white; max-width: 440px; margin: 0 auto; padding: 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); }
        h2 { color: #fd020f; margin-top: 0; }
        .badge-mode { display: inline-block; font-size: 11px; font-weight: bold; padding: 4px 10px; border-radius: 99px; margin-bottom: 12px; background: #fff3e0; color: #e65100; }
        .badge-status { display: inline-block; font-size: 13px; font-weight: bold; padding: 6px 12px; border-radius: 8px; margin: 8px 0 14px; }
        .status-lunas { background: #e8f5e9; color: #2e7d32; }
        .status-menunggu { background: #eceff1; color: #455a64; }
        .status-periksa { background: #fff3e0; color: #e65100; }
        .status-gagal { background: #fdecea; color: #b71c1c; }
        .total { font-size: 26px; color: #fd020f; font-weight: bold; margin: 6px 0 18px; }
        .btn-bayar { width: 100%; background: #fd020f; color: white; border: none; padding: 15px; border-radius: 8px; font-weight: bold; font-size: 16px; cursor: pointer; margin-top: 10px; }
        .btn-bayar:hover { background: #d10000; }
        .btn-bayar:disabled { background: #ccc; cursor: not-allowed; }
        .btn-tautan { display: block; background: #333; color: white; text-decoration: none; padding: 13px; border-radius: 8px; font-weight: bold; font-size: 14px; margin-top: 12px; }
        .btn-lanjut { display: block; background: #25D366; color: white; text-decoration: none; padding: 14px; border-radius: 8px; font-weight: bold; margin-top: 16px; }
        .pesan-info { display: none; border-radius: 8px; padding: 12px; font-size: 13px; margin-top: 16px; text-align: left; }
        .pesan-info.sukses { display: block; background: #e8f5e9; color: #2e7d32; }
        .pesan-info.menunggu { display: block; background: #fff8e1; color: #8d6e00; }
        .pesan-info.gagal { display: block; background: #fdecea; color: #b71c1c; }
        .catatan { font-size: 12px; color: #666; margin-top: 14px; line-height: 1.5; }
        .peringatan-kosong { background: #fff8e1; color: #8d6e00; border: 1px dashed #e0b93b; border-radius: 10px; padding: 16px; font-size: 13px; margin: 16px 0; }
    </style>
</head>
<body>
    @php
        $statusBayar = (string) $pembayaran->status;
        $kelasStatus = match ($statusBayar) {
            'Lunas' => 'status-lunas',
            'Perlu Diperiksa' => 'status-periksa',
            'Gagal', 'Refund' => 'status-gagal',
            default => 'status-menunggu',
        };
    @endphp

    <div class="kotak-bayar">
        @if ($isSandbox)
            <span class="badge-mode"><i class="fas fa-flask"></i> Mode Sandbox (Uji Coba)</span>
        @endif

        <h2><i class="fas fa-credit-card"></i> Pembayaran Online</h2>
        <p>Order ID: <b>#{{ $pesanan->order_id }}</b></p>
        <div class="badge-status {{ $kelasStatus }}">Status Pembayaran: {{ $statusBayar }}</div>

        <p style="margin-bottom:0; font-size:13px; color:#666;">Total yang harus dibayar</p>
        <div class="total">Rp{{ number_format((float) $pesanan->total_bayar, 0, ',', '.') }}</div>

        @if ($statusBayar === 'Lunas')
            <div class="pesan-info sukses">
                <i class="fas fa-check-circle"></i> Pembayaran pesanan ini telah dikonfirmasi Lunas oleh sistem.
            </div>
        @elseif ($snapToken !== '' && $clientKey !== '')
            <button type="button" id="tombolBayar" class="btn-bayar">
                <i class="fas fa-lock"></i> Bayar Sekarang
            </button>

            @if ($snapRedirectUrl !== '')
                <a href="{{ $snapRedirectUrl }}" target="_blank" rel="noopener noreferrer" class="btn-tautan">
                    <i class="fas fa-external-link-alt"></i> Buka di Halaman Midtrans
                </a>
            @endif

            <div id="pesanPembayaran" class="pesan-info"></div>

            <p class="catatan">
                Pilih metode pembayaran yang tersedia (QRIS, Virtual Account, GoPay, ShopeePay, atau Kartu Kredit sesuai akun Midtrans).
                Status resmi pesanan diperbarui otomatis setelah sistem menerima konfirmasi terverifikasi dari Midtrans.
            </p>
        @else
            <div class="peringatan-kosong">
                <b>Transaksi Midtrans belum tersedia saat ini.</b><br>
                Pastikan konfigurasi Midtrans sudah aktif atau hubungi kasir outlet melalui halaman pelacakan.
            </div>
        @endif

        <a href="{{ route('tracking.detail', ['id' => $pesanan->order_id, 'source' => 'bayar', 'phone_key' => $phoneKey]) }}" class="btn-lanjut">
            Lacak Pesanan &rarr;
        </a>
    </div>

    @if ($snapToken !== '' && $clientKey !== '' && $statusBayar !== 'Lunas')
    <script>
        (function () {
            var tombol = document.getElementById('tombolBayar');
            var pesan = document.getElementById('pesanPembayaran');
            var snapToken = @json($snapToken);
            var urlLacak = @json(route('tracking.detail', ['id' => $pesanan->order_id, 'source' => 'bayar', 'phone_key' => $phoneKey]));

            function tampilkanPesan(kelas, teks) {
                if (!pesan) return;
                pesan.className = 'pesan-info ' + kelas;
                pesan.textContent = teks;
            }

            if (tombol) {
                tombol.addEventListener('click', function () {
                    if (typeof window.snap === 'undefined') {
                        tampilkanPesan('gagal', 'Jendela pembayaran Midtrans gagal dimuat. Silakan coba tombol "Buka di Halaman Midtrans".');
                        return;
                    }

                    tombol.disabled = true;

                    window.snap.pay(snapToken, {
                        onSuccess: function () {
                            tampilkanPesan('menunggu', 'Pembayaran sedang diverifikasi oleh server Midtrans. Mengalihkan ke halaman pelacakan...');
                            setTimeout(function () { window.location.href = urlLacak; }, 1500);
                        },
                        onPending: function () {
                            tampilkanPesan('menunggu', 'Menunggu pembayaran Anda diselesaikan. Status akan otomatis diperbarui setelah Midtrans mengonfirmasi.');
                            tombol.disabled = false;
                        },
                        onError: function () {
                            tampilkanPesan('gagal', 'Pembayaran gagal atau dibatalkan. Silakan coba kembali.');
                            tombol.disabled = false;
                        },
                        onClose: function () {
                            tampilkanPesan('menunggu', 'Jendela pembayaran ditutup. Anda dapat menekan "Bayar Sekarang" lagi kapan saja.');
                            tombol.disabled = false;
                        }
                    });
                });
            }
        })();
    </script>
    @endif
</body>
</html>
