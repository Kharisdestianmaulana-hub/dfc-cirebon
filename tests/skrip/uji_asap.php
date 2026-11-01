<?php
// Uji asap: pastikan setiap route dapat dirender tanpa galat.
// Jalankan: php tests/skrip/uji_asap.php
// Memakai MariaDB yang sama dengan aplikasi, karena setiap peran kini
// diautentikasi lewat akun nyata di basis data tersebut.

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$urut = [
    '/', '/menu', '/lokasi', '/profil', '/kemitraan', '/pesanan',
    '/tracking/riwayat',
    '/gudang/login', '/outlet/login', '/mitra/login', '/owner/login',
];

$lolos = 0; $gagal = 0; $rincian = [];
foreach ($urut as $uri) {
    $request = Illuminate\Http\Request::create($uri, 'GET');
    try {
        $response = $kernel->handle($request);
        $status = $response->getStatusCode();
        if ($status === 200) {
            echo "OK   [$status] $uri\n"; $lolos++;
        } else {
            echo "WARN [$status] $uri\n"; $gagal++;
            $rincian[$uri] = "HTTP $status";
        }
    } catch (\Throwable $e) {
        echo "FAIL $uri -> ".get_class($e).': '.$e->getMessage()."\n";
        echo '     di '.$e->getFile().':'.$e->getLine()."\n";
        $gagal++;
        $rincian[$uri] = $e->getMessage();
    }
}
echo "\nLolos: $lolos | Bermasalah: $gagal\n";

// Tampilkan pesan error dari log bila ada
$log = dirname(__DIR__, 2).'/storage/logs/laravel.log';
if ($gagal > 0 && is_file($log)) {
    echo "\n---- 60 baris terakhir log ----\n";
    $baris = file($log);
    echo implode('', array_slice($baris, -60));
}
