<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $judul }}</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body { background: #fff3e0; }
        .container-stok { max-width: 500px; }
        .card-stok { border-radius: 10px; }
        .header-stok { border-bottom: 2px solid #ff9800; }
        h2.title { color: #e65100; }

        .dot-status {
            height: 8px; width: 8px; background-color: #ccc;
            border-radius: 50%; display: inline-block;
        }
        .online { background-color: #4caf50; box-shadow: 0 0 5px #4caf50; animation: pulse 1.5s infinite; }

        .qty {
            background: #e3f2fd; color: #0d47a1;
            padding: 6px 14px; border-radius: 20px;
            font-weight: bold; font-size: 15px;
            transition: all 0.3s ease;
            border: 1px solid #bbdefb;
        }
        .habis { background: #ffebee; color: #c62828; border-color: #ffcdd2; }
        .updated { background-color: #fff176 !important; transform: scale(1.1); }

        .btn-wa { background: #25d366; color: #fff; font-weight: bold; }
        .btn-wa:hover { background: #1ebe57; color: #fff; }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
    </style>
</head>
<body>
<div class="container container-stok py-4">
    <div class="card card-stok shadow-sm p-3">
        <div class="text-center header-stok pb-3 mb-3">
            <h2 class="title mb-1">STOK GUDANG PUSAT</h2>
            <div class="small text-muted d-flex justify-content-center align-items-center gap-2">
                <span class="dot-status" id="status-dot"></span>
                <span id="status-text">Menghubungkan...</span>
            </div>
            <div class="small text-muted mt-1">Halo, {{ $namaMitra }}</div>
        </div>

        {{-- Daftar stok gudang, nilai awal langsung dari server --}}
        @forelse ($daftarStok as $row)
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                <div>
                    <strong class="d-block" style="color:#333; font-size:15px;">
                        {{ $row->nama_barang }}
                    </strong>
                    <small class="text-muted">
                        {{ $row->satuan }} &middot; {{ $row->kategori_tampil }}
                        @unless ($row->milik_pusat)
                            <span class="badge text-bg-warning">titipan saya</span>
                        @endunless
                    </small>
                </div>

                <div id="stok-{{ (int) $row->id }}" class="qty {{ $row->kritis ? 'habis' : '' }}">
                    {{ number_format((int) $row->stok, 0, ',', '.') }}
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-4">
                Belum ada barang gudang yang dapat Anda pantau.
            </div>
        @endforelse

        <a href="https://wa.me/{{ $waAdmin }}?text=Halo%20Admin%20Gudang,%20saya%20mitra%20mau%20restock%20barang..."
           class="btn btn-wa w-100 mt-4">
            Pesan Barang via WhatsApp
        </a>

        <form method="POST" action="{{ route('mitra.logout') }}" class="mt-2">
            @csrf
            <button type="submit" class="btn btn-outline-danger w-100">
                Keluar (Logout)
            </button>
        </form>
    </div>
</div>

<div class="container py-3" style="max-width: 560px;">
    @include('partials.ganti-sandi', ['ruteGantiSandi' => 'mitra.ganti_sandi'])
</div>

<script>
    // Alamat endpoint pemantauan stok, dipanggil berkala.
    const URL_CEK_STOK = "{{ route('mitra.cek_stok') }}";
    const BATAS_KRITIS = {{ (int) $batasKritis }};

    /**
     * Mengambil stok terbaru lalu memperbarui angka pada halaman
     * tanpa memuat ulang seluruh halaman.
     */
    function updateStok() {
        fetch(URL_CEK_STOK + '?t=' + new Date().getTime())
        .then(response => {
            if (!response.ok) throw new Error("Gagal");
            return response.json();
        })
        .then(data => {
            document.getElementById('status-dot').classList.add('online');
            document.getElementById('status-text').innerText = "Live Update Aktif";

            data.forEach(item => {
                const elemenStok = document.getElementById('stok-' + item.id);
                if (elemenStok) {
                    const stokBaru = parseInt(item.stok);
                    const stokLama = parseInt(elemenStok.innerText.replace(/\./g, ''));

                    if (stokBaru !== stokLama) {
                        elemenStok.innerText = stokBaru.toLocaleString('id-ID');

                        elemenStok.classList.add('updated');
                        setTimeout(() => elemenStok.classList.remove('updated'), 500);

                        if (stokBaru <= 10) {
                            elemenStok.classList.add('habis');
                        } else {
                            elemenStok.classList.remove('habis');
                        }
                    }
                }
            });
        })
        .catch(err => {
            console.error("Error:", err);
            document.getElementById('status-dot').classList.remove('online');
            const statusText = document.getElementById('status-text');
            statusText.innerText = "Terputus. Mencoba lagi...";
            statusText.style.color = "red";
        });
    }

    // Tarik sekali saat halaman dibuka supaya penanda status tidak menggantung
    // pada tulisan "Menghubungkan..." sampai satu siklus penuh berakhir.
    updateStok();
    setInterval(updateStok, {{ (int) config('dfc.jeda_realtime_detik', 10) * 1000 }});
</script>
</body>
</html>
