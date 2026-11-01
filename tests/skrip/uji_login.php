<?php
/*
|--------------------------------------------------------------------------
| Uji Login Nyata tiap Panel (memakai basis data MySQL)
|--------------------------------------------------------------------------
| Skrip ini mengirim formulir login yang sebenarnya ke perute tiap panel,
| lalu memakai kuki sesi hasil login itu untuk membuka halaman panelnya.
| Karena itu yang terbukti bukan hanya hash kata sandi, melainkan juga nama
| kolom pada formulir, pencocokan kolom pada guard, dan perantara penjaga
| panel. Berbeda dari uji paritas yang menyuntikkan pengguna langsung.
|
| Jalankan: php tests/skrip/uji_login.php
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$lolos = 0;
$gagal = 0;

/**
 * Cetak hasil satu pemeriksaan.
 */
function periksa(string $nama, bool $kondisi, string $detail = '')
{
    global $lolos, $gagal;
    if ($kondisi) {
        $lolos++;
        echo "  OK    $nama\n";
    } else {
        $gagal++;
        echo "  GAGAL $nama".($detail !== '' ? " -> $detail" : '')."\n";
    }
}

/**
 * Ambil nilai kuki sesi dari sebuah respons.
 */
function kukiSesi(Symfony\Component\HttpFoundation\Response $respons): ?string
{
    foreach ($respons->headers->getCookies() as $kuki) {
        if ($kuki->getName() === config('session.cookie')) {
            return (string) $kuki->getValue();
        }
    }

    return null;
}

/**
 * Buka kembali nomor sesi asli dari nilai kuki yang terenkripsi.
 *
 * Kerangka mengirim kuki sesi dalam keadaan terenkripsi, sama seperti yang
 * dilihat peramban. Nomor mentahnya diperlukan bila uji ingin memuat ulang
 * isi sesi itu sebelum permintaan dijalankan.
 */
function nomorSesi(string $kuki): string
{
    if ($kuki === '') {
        return '';
    }

    try {
        return (string) Illuminate\Cookie\CookieValuePrefix::validate(
            config('session.cookie'),
            (string) app('encrypter')->decrypt($kuki, false),
            [(string) app('encrypter')->getKey()],
        );
    } catch (\Throwable) {
        return '';
    }
}

/**
 * Kirim satu permintaan lewat kernel dan kembalikan ringkasannya.
 *
 * Kuki yang diberikan diperlakukan seperti peramban: sesi yang ditunjuknya
 * dimuat ulang agar status login dan token CSRF-nya ikut terpakai. Permintaan
 * tanpa kuki dibersihkan lebih dulu agar berjalan sebagai pengunjung baru.
 * Tanpa dua langkah itu, login dari permintaan sebelumnya di satu proses masih
 * terbawa sehingga hasil uji menipu.
 */
function kirim(string $alamat, array $isi = [], string $kukiSesi = '', bool $post = false): array
{
    global $kernel;

    app('auth')->forgetGuards();

    // Perantara StartSession mengambil sesi dari pengelola, bukan dari
    // permintaan, sehingga isinya harus disiapkan pada objek yang sama. Dengan
    // kuki, sesi milik kuki itu dimuat ulang agar status login dan token
    // CSRF-nya ikut; tanpa kuki, sesi dibersihkan supaya permintaan berikutnya
    // berlaku sebagai pengunjung baru.
    //
    // Penanda "sesi sudah ada" pada pengelola basis data ikut dilucuti sebab
    // penanda itu menempel antar permintaan dalam satu proses. Bila dibiarkan,
    // nomor sesi baru ditulis sebagai UPDATE atas baris yang belum ada sehingga
    // isinya hilang sebelum permintaan berikutnya dibaca.
    $sesi = app('session.store');
    $nomor = nomorSesi($kukiSesi);

    $sesi->setExists(false);
    $sesi->setId($nomor === '' ? null : $nomor);
    $sesi->flush();

    if ($nomor !== '') {
        $sesi->start();
    } else {
        $sesi->regenerateToken();
    }

    if ($post) {
        $isi['_token'] = $sesi->token();
    }

    $permintaan = Illuminate\Http\Request::create(
        $alamat,
        $post ? 'POST' : 'GET',
        $isi,
        $kukiSesi === '' ? [] : [config('session.cookie') => $kukiSesi]
    );

    $permintaan->setLaravelSession($sesi);

    $ringkasan = ['kode' => 0, 'tujuan' => '', 'kuki' => '', 'galat' => ''];

    try {
        $respons = $kernel->handle($permintaan);
        $kernel->terminate($permintaan, $respons);

        $ringkasan['kode'] = $respons->getStatusCode();
        $ringkasan['tujuan'] = (string) $respons->headers->get('Location');
        $ringkasan['kuki'] = (string) kukiSesi($respons);
    } catch (\Throwable $e) {
        $ringkasan['galat'] = get_class($e) . ': ' . $e->getMessage();
    }

    return $ringkasan;
}

/**
 * Buka halaman panel dengan kuki sesi tertentu.
 */
function bukaPanel(string $alamatPanel, string $kukiSesi): int
{
    return kirim($alamatPanel, [], $kukiSesi)['kode'];
}

/**
 * Kirim formulir login yang sebenarnya, lalu buktikan hanya sesi hasil login
 * benar yang dapat membuka panel. Nama kolom pada formulir, pencocokan kolom
 * pada guard, dan perantara penjaga panel ikut teruji — bukan hanya hash
 * kata sandinya.
 */
function ujiLoginHttp(string $guard, string $alamatLogin, string $kolomUser, string $kolomSandi, string $namaAkun, string $sandiBenar, string $alamatPanel): void
{
    echo "\n[Login $guard melalui $alamatLogin]\n";

    $berhasil = kirim($alamatLogin, [$kolomUser => $namaAkun, $kolomSandi => $sandiBenar], '', true);

    periksa('Permintaan login '.$guard.' diproses tanpa galat server', $berhasil['galat'] === '', $berhasil['galat']);
    periksa('Login '.$guard.' yang benar dialihkan', $berhasil['kode'] === 302, 'status '.$berhasil['kode']);
    periksa('Tujuan pengalihan adalah '.$guard, str_contains($berhasil['tujuan'], $alamatPanel),
        'tujuan: '.$berhasil['tujuan']);
    periksa('Sesi login '.$guard.' diberi kuki', $berhasil['kuki'] !== '');

    periksa('Panel '.$guard.' terbuka untuk sesi login yang benar',
        bukaPanel($alamatPanel, $berhasil['kuki']) === 200);

    $keliru = kirim($alamatLogin, [$kolomUser => $namaAkun, $kolomSandi => 'kata-sandi-ngawur'], '', true);

    periksa('Login '.$guard.' dengan kata sandi salah ditolak tanpa galat server',
        $keliru['galat'] === '' && $keliru['kode'] === 302,
        'status '.$keliru['kode'].($keliru['galat'] !== '' ? ' | '.$keliru['galat'] : ''));
    periksa('Panel '.$guard.' tetap tertutup untuk sesi penolakan',
        bukaPanel($alamatPanel, $keliru['kuki']) === 302);
}

echo "== UJI LOGIN NYATA (BASIS DATA MySQL) ==\n";

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

ujiLoginHttp('gudang', '/gudang/login', 'username', 'password', 'Gudang', 'GudangDemo2026', '/gudang');

ujiLoginHttp('outlet', '/outlet/login', 'username', 'password', 'sutawinangun', 'outlet123', '/outlet');

ujiLoginHttp('outlet', '/outlet/login', 'username', 'password', 'cipto', 'outlet123', '/outlet');

ujiLoginHttp('mitra', '/mitra/login', 'username', 'password', 'kharis', 'kharis123', '/mitra');

ujiLoginHttp('mitra', '/mitra/login', 'username', 'password', 'fajar', 'fajar123', '/mitra');

// Owner memakai akun berhash di tabel akun_owner, bukan kata sandi yang
// tertulis di berkas konfigurasi. Akun sementara dipakai supaya pengujian
// tidak perlu tahu kata sandi asli milik pemilik usaha.
$akunSementara = App\Models\AkunOwner::query()->create([
    'username' => 'uji-owner-sementara',
    'password' => Illuminate\Support\Facades\Hash::make('rahasia-uji-123'),
    'nama_pemilik' => 'Akun Uji Sementara',
]);

periksa('Hash owner tersimpan sebagai bcrypt',
    str_starts_with((string) $akunSementara->password, '$2y$'));

// Formulir owner mengirim kolom bernama user dan pass, berbeda dari tiga
// panel lain. Bentuk kolom itu harus tetap sama supaya halaman login warisan
// native tidak perlu diubah, dan tetap cocok dengan tabel akun_owner.
ujiLoginHttp('owner', '/owner/login', 'user', 'pass', 'uji-owner-sementara', 'rahasia-uji-123', '/owner');

$akunSementara->delete();

// Akun yang tidak ada di basis data harus mendapat perlakuan yang sama
// dengan kata sandi keliru, supaya penebak tidak tahu mana username nyata.
echo "\n[Akun tidak dikenal ditolak]\n";

foreach ([
    ['gudang', '/gudang/login', 'username', 'password'],
    ['outlet', '/outlet/login', 'username', 'password'],
    ['mitra', '/mitra/login', 'username', 'password'],
    ['owner', '/owner/login', 'user', 'pass'],
] as [$guard, $alamat, $kolomUser, $kolomSandi]) {
    $asing = kirim($alamat, [
        $kolomUser => 'akun-yang-tidak-ada',
        $kolomSandi => 'rahasia-uji-123',
    ], '', true);

    // Perlakuan harus sama dengan kata sandi keliru, supaya penebak tidak
    // dapat membedakan username yang nyata ada dari yang tidak ada.
    periksa('Login '.$guard.' dengan akun asing ditolak tanpa galat server',
        $asing['galat'] === '' && $asing['kode'] === 302,
        'status '.$asing['kode'].($asing['galat'] !== '' ? ' | '.$asing['galat'] : ''));
}

echo "\n".str_repeat('=', 55)."\n";
echo "Lolos: $lolos | Bermasalah: $gagal\n";
