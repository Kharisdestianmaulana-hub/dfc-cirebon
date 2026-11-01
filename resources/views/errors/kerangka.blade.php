{{-- Kerangka bersama halaman galat. Sengaja berdiri sendiri tanpa memakai
     tata letak publik supaya tetap terrender saat aplikasi sedang bermasalah. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $judul }} — DFC Cirebon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center;
               background: #fff5f5; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #1f2937; }
        .kartu-galat { max-width: 460px; margin: 24px; padding: 40px 32px; background: #fff; border-radius: 18px;
                       box-shadow: 0 12px 32px rgba(0,0,0,.08); text-align: center; }
        .kode-galat { font-size: 56px; font-weight: 800; color: #fd020f; margin: 0; line-height: 1; }
        .judul-galat { font-size: 20px; font-weight: 700; margin: 14px 0 8px; }
        .pesan-galat { font-size: 15px; color: #4b5563; margin: 0 0 26px; line-height: 1.55; }
        .tombol-rumah { display: inline-block; padding: 11px 26px; border-radius: 999px; background: #fd020f;
                        color: #fff; text-decoration: none; font-weight: 600; font-size: 15px; }
        .tombol-rumah:hover { background: #d8020d; color: #fff; }
    </style>
</head>
<body>
    <main class="kartu-galat">
        <p class="kode-galat">{{ $kode }}</p>
        <p class="judul-galat">{{ $judulPesan }}</p>
        <p class="pesan-galat">{{ $pesan }}</p>
        <a class="tombol-rumah" href="{{ url('/') }}">Kembali ke Beranda</a>
    </main>
</body>
</html>
