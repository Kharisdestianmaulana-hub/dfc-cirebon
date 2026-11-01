<?php
/*
|--------------------------------------------------------------------------
| Uji Keamanan DFC Cirebon (Native versus Laravel)
|--------------------------------------------------------------------------
| Skrip ini memerankan sisi penyerang: menyuntik SQL, menyalin XSS, membuang
| token CSRF, membajak pesanan outlet lain, memalsukan harga dari peramban,
| menyamar unggahan webshell, menembak kata sandi, dan mengubah isi log
| audit. Setiap serangan harus gagal, dan setiap kegagalan harus terbukti
| dari status jawaban atau dari isi basis data, bukan dari dugaan.
|
| Tiap bagian menyebut pembandingnya di folder ../native dengan nomor baris,
| sehingga hasil uji ini dapat dipakai langsung sebagai laporan pentest.
|
| Jalankan:
|   php artisan serve
|   php tests/skrip/uji-keamanan.php
|   php artisan audit:periksa
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AkunMitra;
use App\Models\AkunOwner;
use App\Models\AdminGudang;
use App\Models\AdminOutlet;
use App\Models\ChatPesanan;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Menu;
use App\Models\NotifikasiKeluar;
use App\Models\StokOutlet;
use App\Models\TransaksiPesanan;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$lolos = 0;
$gagal = 0;

// Satu kuki sesi per akun, dibuat lewat halaman login yang sebenarnya dan
// dipakai bersama oleh bagian-bagian yang perlu bergerak sebagai peran tertenu.
$kukiTersimpan = [];

// Daftar berkas PHP native. Dipakai beberapa kali sebagai bukti pembanding:
// klaim tentang versi lama harus terbukti dari berkasnya, bukan dari ingatan.
$daftarBerkasNative = array_merge(
    glob(dirname(__DIR__, 3).'/native/{app,outlet}/**/*.php', GLOB_BRACE) ?: [],
    glob(dirname(__DIR__, 3).'/native/outlet/*.php') ?: []
);

/**
 * Cetak hasil satu pemeriksaan.
 */
function periksa(string $nama, bool $kondisi, string $detail = ''): void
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
 * Tulis judul satu kelas serangan beserta pembandingnya di proyek native.
 */
function serangan(string $judul, string $native, string $laravel): void
{
    echo "\n[".$judul."]\n";
    echo '  native  : '.$native."\n";
    echo '  laravel : '.$laravel."\n";
}

/**
 * Baca satu berkas proyek native sebagai pembanding bukti.
 *
 * Laporan pentest yang baik tidak hanya menunjukkan pertahanan yang bekerja,
 * tetapi juga menunjukkan celah versi lama dengan baris kode yang sebenarnya.
 */
function bacaNative(string $jalur): string
{
    return (string) @file_get_contents(dirname(__DIR__, 3).'/native/'.$jalur);
}

/**
 * Ambil nilai kuki sesi dari sebuah respons.
 */
function kukiSesi(Symfony\Component\HttpFoundation\Response $respons): string
{
    foreach ($respons->headers->getCookies() as $kuki) {
        if ($kuki->getName() === config('session.cookie')) {
            return (string) $kuki->getValue();
        }
    }

    return '';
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
        $terbuka = app('encrypter')->decrypt($kuki, false);

        return (string) Illuminate\Cookie\CookieValuePrefix::validate(
            config('session.cookie'),
            (string) $terbuka,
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
 * dimuat ulang supaya status login dan token CSRF-nya ikut dipakai. Permintaan
 * tanpa kuki dibersihkan lebih dulu agar berjalan sebagai pengunjung baru;
 * tanpa langkah itu, status login permintaan sebelumnya di proses yang sama
 * masih terbawa sehingga hasil uji menipu.
 */
function kirim(string $alamat, array $isi = [], string $kuki = '', string $metode = 'GET', array $berkas = []): array
{
    global $kernel;

    Auth::forgetGuards();

    // Perantara StartSession memakai sesi dari pengelola, jadi isi sesi harus
    // disiapkan pada objek yang sama. Dengan kuki, sesi pemilik kuki dimuat
    // ulang agar status login dan token CSRF-nya ikut; tanpa kuki, keadaan
    // dibersihkan supaya permintaan berikutnya berperan sebagai tamu baru.
    //
    // Penanda "sesi sudah ada" pada pengelola basis data ikut dilucuti karena
    // penanda itu menempel antar permintaan dalam satu proses. Tanpa lucuti,
    // nomor sesi baru ditulis sebagai UPDATE atas baris yang tidak ada sehingga
    // pesan galat hasil POST hilang sebelum halaman berikutnya dimuat.
    $sesi = app('session.store');
    $nomor = nomorSesi($kuki);

    $sesi->setExists(false);
    $sesi->setId($nomor === '' ? null : $nomor);
    $sesi->flush();

    if ($nomor !== '') {
        $sesi->start();
    } else {
        $sesi->regenerateToken();
    }

    if ($metode === 'POST') {
        $isi = ['_token' => $sesi->token()] + $isi;
    }

    $permintaan = Request::create(
        $alamat,
        $metode,
        $isi,
        $kuki === '' ? [] : [config('session.cookie') => $kuki],
        $berkas
    );

    $permintaan->setLaravelSession($sesi);

    $ringkasan = ['kode' => 0, 'isi' => '', 'tujuan' => '', 'kuki' => '', 'galat' => '', 'pesan' => []];

    try {
        $respons = $kernel->handle($permintaan);

        // Galat validasi dibaca sebelum sesi ditutup karena isinya hanya
        // bertahan satu permintaan, sama seperti di peramban sungguhan.
        $ringkasan['pesan'] = (array) data_get($sesi->get('errors'), 'default.messages', []);

        $kernel->terminate($permintaan, $respons);

        $ringkasan['kode'] = $respons->getStatusCode();
        $ringkasan['isi'] = (string) $respons->getContent();
        $ringkasan['tujuan'] = (string) $respons->headers->get('Location');
        $ringkasan['kuki'] = kukiSesi($respons);
    } catch (\Throwable $e) {
        $ringkasan['galat'] = get_class($e).': '.$e->getMessage();
    }

    return $ringkasan;
}

/**
 * Login sungguhan lewat perute panel dan kembalikan kuki sesinya.
 */
function kukiLogin(string $guard, string $alamat, string $kolomUser, string $kolomSandi, string $namaAkun, string $sandi): string
{
    global $kukiTersimpan;

    $kunci = $guard.'|'.$namaAkun;

    if (! isset($kukiTersimpan[$kunci])) {
        $hasil = kirim($alamat, [$kolomUser => $namaAkun, $kolomSandi => $sandi], '', 'POST');
        $kukiTersimpan[$kunci] = $hasil['kuki'];
    }

    return $kukiTersimpan[$kunci];
}

echo "== UJI KEAMANAN DFC Cirebon ==\n";

// Seluruh uji memakai pesanan sementara milik dua outlet berbeda, memakai
// nomor pesanan yang diawali UJI-KEAM supaya mudah dikenali dan dibersihkan.
$nomorUji = '080000001112';
$pesananSutawinangun = 'UJI-KEAM-SUTAWINANGUN';
$pesananCipto = 'UJI-KEAM-CIPTO';

foreach ([$pesananSutawinangun => 'sutawinangun', $pesananCipto => 'cipto'] as $idUji => $kode) {
    TransaksiPesanan::query()->where('order_id', $idUji)->delete();
    TransaksiPesanan::query()->create([
        'order_id' => $idUji,
        'nama_pemesan' => 'Pelanggan Uji Keamanan',
        'no_hp' => $nomorUji,
        'kode_outlet' => $kode,
        'total_bayar' => 25000,
        'metode_bayar' => 'Cash',
        'detail_pesanan' => json_encode([['id' => 1, 'nama' => 'Menu Uji', 'harga' => 25000, 'qty' => 1, 'catatan' => '']]),
        'status_pesanan' => 'Menunggu Konfirmasi',
        'waktu_pesan' => now(),
    ]);
}

// Pesan yang akan dipesan harus benar-benar tersedia stoknya di sebuah outlet,
// supaya pengujian harga tidak tertolak oleh aturan stok yang memang benar.
$pasanganSiap = StokOutlet::query()
    ->join('lokasi', 'lokasi.username_admin', '=', 'stok_outlet.kode_outlet')
    ->join('menu', 'menu.id', '=', 'stok_outlet.menu_id')
    ->where('stok_outlet.stok', '>=', 4)
    ->where('menu.harga', '>', 0)
    ->select('stok_outlet.menu_id', 'stok_outlet.kode_outlet', 'lokasi.nama as nama_lokasi', 'menu.nama as nama_menu', 'menu.harga')
    ->first();

if ($pasanganSiap === null) {
    echo "\nTidak ada pasangan menu-outlet berstok. Pengujian dihentikan.\n";
    exit(1);
}

$menuUji = Menu::query()->findOrFail($pasanganSiap->menu_id);

// ---------------------------------------------------------------------
// 1. INJEKSI SQL
// ---------------------------------------------------------------------
serangan(
    '1. Injeksi SQL pada login dan pelacakan',
    'sudah memakai prepared statement placeholder bernama, lihat native/outlet/models/Auth.php:10 dan native/app/models/Pesanan_model.php:74',
    'Eloquent juga hanya memakai binding parameter, jadi muatan dibaca sebagai teks belaka'
);

$muatanSql = [
    "sandi' OR '1'='1",
    "admin' OR 1=1 -- -",
    "1' UNION SELECT username, password FROM admin -- ",
    "x'; DROP TABLE transaksi_pesanan; -- ",
];

foreach ($muatanSql as $muatan) {
    $jawab = kirim('/owner/login', ['user' => $muatan, 'pass' => $muatan], '', 'POST');

    periksa(
        'Login owner tidak jebol oleh '.substr($muatan, 0, 28),
        $jawab['galat'] === '' && $jawab['kode'] === 302 && ! str_contains($jawab['tujuan'], '/owner'),
        'status '.$jawab['kode'].' | '.$jawab['galat']
    );
}

periksa('Tabel pesanan masih utuh setelah muatan DROP TABLE',
    TransaksiPesanan::query()->where('order_id', $pesananSutawinangun)->exists());

$lacak = kirim('/tracking/detail?id='.urlencode("x' OR 1=1 -- -").'&phone_key='.$nomorUji);
periksa('Pelacakan dengan muatan SQL tidak menyerahkan pesanan apa pun', $lacak['kode'] === 404,
    'status '.$lacak['kode']);

$lacakArray = kirim('/tracking/detail?id%5B0%5D=1&phone_key='.$nomorUji);
periksa('Parameter pesanan berbentuk array tidak menjatuhkan peladen', $lacakArray['galat'] === '',
    $lacakArray['galat']);

$pesanan = kirim('/pesanan/struk/UJI-KEAM%27%20OR%201%3D1--');
periksa('Nomor pesanan berisi muatan SQL ditolak', $pesanan['kode'] === 404, 'status '.$pesanan['kode']);

// ---------------------------------------------------------------------
// 2. XSS TERSIMPAN
// ---------------------------------------------------------------------
serangan(
    '2. Sisipan skrip lewat percakapan chat',
    'fitur chat belum ada pada native, sehingga tidak ada pola htmlspecialchars yang bisa dibandingkan',
    'Blade {{ }} meng-escape otomatis dan penyanitasi manual yang mudah lupa dipakai sudah dihapus'
);

$muatanXss = [
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    "'><svg/onload=alert(1)>",
];

// Sisa muatan dari percobaan sebelumnya dibersihkan lebih dulu supaya jumlah
// baris yang diperiksa benar-benar berasal dari permintaan pada uji ini.
ChatPesanan::query()->where('pesan', 'like', 'Uji keamanan:%')->delete();

foreach ($muatanXss as $muatan) {
    $kirim = kirim('/tracking/chat', [
        'order_id' => $pesananSutawinangun,
        'phone_key' => $nomorUji,
        'pesan' => 'Uji keamanan: '.$muatan,
    ], '', 'POST');

    periksa('Muatan '.substr($muatan, 0, 22).' ditampung sebagai teks', $kirim['kode'] === 302,
        'status '.$kirim['kode'].' | '.$kirim['galat']);
}

$halaman = kirim('/tracking/detail?id='.$pesananSutawinangun.'&phone_key='.$nomorUji);

periksa('Halaman pelacakan terbuka untuk uji XSS', $halaman['kode'] === 200, 'status '.$halaman['kode']);
periksa('Tidak ada tag script hasil kiriman penyerang yang utuh', ! str_contains($halaman['isi'], '<script>alert(1)'));
periksa('Tidak ada penangan onerror yang aktif', ! str_contains($halaman['isi'], 'onerror=alert(1)>'));
periksa('Muatan tampil sebagai teks yang sudah di-escape', str_contains($halaman['isi'], '&lt;script&gt;')
    || str_contains($halaman['isi'], '&lt;img'));

$tersimpan = ChatPesanan::query()
    ->where('order_id', $pesananSutawinangun)
    ->where('pesan', 'like', 'Uji keamanan:%')
    ->count();

periksa('Ketiga muatan tersimpan apa adanya tanpa disanitasi diam-diam', $tersimpan === count($muatanXss),
    'tersimpan '.$tersimpan.' dari '.count($muatanXss));

$tampilanPelacakan = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/publik/tracking/detail.blade.php');
$tampilanOutlet = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/outlet/pesanan_masuk.blade.php');

periksa('Tampilan chat konsumen memakai penyanitasi, bukan kolom mentah', str_contains($tampilanPelacakan, '{!! $pesan->pesan_aman !!}')
    && ! str_contains($tampilanPelacakan, '{{ $pesan->pesan }}'));
periksa('Tampilan chat panel outlet memakai penyanitasi, bukan kolom mentah', str_contains($tampilanOutlet, '{!! $pesan->pesan_aman !!}')
    && ! str_contains($tampilanOutlet, '{{ $pesan->pesan }}'));

// Penyanitasi chat wajib membersihkan lebih dulu, baru menghidupkan tag
// yang diizinkan. Urutan terbalik sama saja meloloskan sisipan.
$penyanitasi = (string) file_get_contents(dirname(__DIR__, 2).'/app/Models/ChatPesanan.php');

periksa('Penyanitasi membersihkan seluruh isi sebelum tag diizinkan', str_contains($penyanitasi, 'e((string) $this->pesan)'));

$contoh = new ChatPesanan(['pesan' => "<img src='https://contoh.id/bayar.jpg' onclick='alert(1)'><script>alert(2)</script><b>tebal</b>"]);
$hasilContoh = $contoh->pesan_aman;

periksa('Gambar bukti lama tetap tampil walau penyanitasi dipakai', str_contains($hasilContoh, '<img src="https://contoh.id/bayar.jpg"'));
periksa('Penangan onclick pada gambar bukti dibuang', ! str_contains($hasilContoh, 'onclick'));
periksa('Tag skrip sisipan tidak pernah dihidupkan kembali', str_contains($hasilContoh, '&lt;script&gt;')
    && ! str_contains($hasilContoh, '<script>'));
periksa('Tebal dan ganti baris tetap terbaca seperti di native', str_contains($hasilContoh, '<strong>tebal</strong>'));

$contohJahat = (new ChatPesanan(['pesan' => "<img src='javascript:alert(1)'>"]))->pesan_aman;

periksa('Sumber gambar skrip tidak diubah menjadi tag hidup', ! str_contains($contohJahat, '<img src="javascript'));

// ---------------------------------------------------------------------
// 3. CSRF
// ---------------------------------------------------------------------
serangan(
    '3. Permintaan tanpa token CSRF',
    'tidak satu pun formulir native membawa token, dibuktikan dengan grep "_token" pada folder native',
    'perantara VerifyCsrfToken aktif penuh dan sakelar penonaktifnya untuk uji sudah dihapus dari bootstrap'
);

foreach ([
    'chat konsumen' => ['/tracking/chat', ['order_id' => $pesananSutawinangun, 'phone_key' => $nomorUji, 'pesan' => 'Uji keamanan: tanpa token.']],
    'checkout pesanan' => ['/pesanan/proses-checkout', ['cust_name' => 'Penyerang', 'cust_phone' => $nomorUji, 'payment' => 'Cash', 'cart_data' => '[]', 'outlet_name' => $pasanganSiap->nama_lokasi]],
    'pengajuan kemitraan' => ['/kemitraan/kirim', ['nama' => 'Penyerang', 'telepon' => '080000000000', 'alamat' => 'Jalan Uji']],
] as $nama => [$alamat, $isi]) {
    Auth::forgetGuards();

    $permintaan = Request::create($alamat, 'POST', $isi);
    $permintaan->setLaravelSession(app('session.store'));

    $kode = 0;
    try {
        $kode = $kernel->handle($permintaan)->getStatusCode();
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        $kode = $e->getStatusCode();
    }

    periksa($nama.' tanpa token ditolak', $kode === 419, 'status '.$kode);
}

Auth::forgetGuards();

$permintaanPalsu = Request::create('/tracking/chat', 'POST', [
    '_token' => 'token-palsu-000000000000',
    'order_id' => $pesananSutawinangun,
    'phone_key' => $nomorUji,
    'pesan' => 'Uji keamanan: token palsu.',
]);
$permintaanPalsu->setLaravelSession(app('session.store'));

$kodePalsu = 0;
try {
    $kodePalsu = $kernel->handle($permintaanPalsu)->getStatusCode();
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    $kodePalsu = $e->getStatusCode();
}

periksa('Chat dengan token CSRF palsu ditolak', $kodePalsu === 419, 'status '.$kodePalsu);

$berkasBertokenNative = array_filter($daftarBerkasNative,
    fn (string $f): bool => str_contains((string) file_get_contents($f), '_token'));

periksa('Bukti pembanding: tidak ada satu pun berkas native yang membawa token CSRF',
    $berkasBertokenNative === [] && count($daftarBerkasNative) > 0,
    'berkas: '.implode(',', array_map('basename', $berkasBertokenNative)));

periksa('Pesan tanpa token tidak masuk basis data',
    ! ChatPesanan::query()->where('pesan', 'like', 'Uji keamanan: tanpa token%')->exists());

// ---------------------------------------------------------------------
// 4. IDOR DAN BUKTI KEPEMILIKAN PESANAN
// ---------------------------------------------------------------------
serangan(
    '4. Mengubah atau membaca pesanan outlet dan konsumen lain',
    'native/outlet/controller/OrderController.php mengubah status bermodal order_id kiriman tanpa mengecek pemiliknya, native/outlet/models/Order.php:8 menyaring dengan LIKE berkarakter liar, dan native/app/controllers/Tracking.php:36 membaca phone_key tanpa membandingkannya',
    'pencocokan kode outlet memakai nilai persis dan halaman publik menuntut kunci kepemilikan berisi nomor HP pemesan'
);

$kukiSutawinangun = kukiLogin('outlet', '/outlet/login', 'username', 'password', 'sutawinangun', 'outlet123');

$bajakStatus = kirim('/outlet/pesanan-masuk/status', [
    'order_id' => $pesananCipto,
    'status_baru' => 'Selesai',
], $kukiSutawinangun, 'POST');

periksa('Outlet lain tidak dapat mengubah status pesanan tetangga', $bajakStatus['kode'] === 404,
    'status '.$bajakStatus['kode'].' | '.$bajakStatus['galat']);

periksa('Status pesanan milik outlet lain tidak berubah',
    (string) TransaksiPesanan::query()->where('order_id', $pesananCipto)->value('status_pesanan') === 'Menunggu Konfirmasi');

$balasLain = kirim('/outlet/pesanan-masuk/chat', [
    'order_id' => $pesananCipto,
    'pesan' => 'Uji keamanan: balasan lintas outlet.',
], $kukiSutawinangun, 'POST');

periksa('Outlet lain tidak dapat membalas pesanan tetangga', $balasLain['kode'] === 404,
    'status '.$balasLain['kode']);

periksa('Balasan lintas outlet tidak tersimpan', ! ChatPesanan::query()
    ->where('pesan', 'Uji keamanan: balasan lintas outlet.')->exists());

foreach ([
    'kunci dikosongkan' => '',
    'kunci milik nomor lain' => '081200000000',
    'kunci hanya spasi' => '   ',
] as $nama => $kunci) {
    foreach ([
        'pelacakan' => '/tracking/detail?id='.$pesananSutawinangun.'&phone_key='.urlencode($kunci),
        'qris' => '/pesanan/qris/'.$pesananSutawinangun.'?phone_key='.urlencode($kunci),
        'struk' => '/pesanan/struk/'.$pesananSutawinangun.'?phone_key='.urlencode($kunci),
    ] as $sebut => $alamat) {
        $jawab = kirim($alamat);

        // Nomor pesanan saja tidak pernah cukup.
        periksa($nama.' ditolak pada halaman '.$sebut, in_array($jawab['kode'], [403, 404], true),
            'status '.$jawab['kode'].' | '.$jawab['galat']);
    }
}

periksa('Nomor dengan tanda baca tetap diakui sebagai pemilik',
    kirim('/tracking/detail?id='.$pesananSutawinangun.'&phone_key=0800-0000-1112')['kode'] === 200);

periksa('Nomor tanpa aw nol atau dengan aw 62 tetap diakui',
    kirim('/tracking/detail?id='.$pesananSutawinangun.'&phone_key=6280000001112')['kode'] === 200);

periksa('Halaman pelacakan tanpa parameter kunci sama sekali tertutup',
    in_array(kirim('/tracking/detail?id='.$pesananSutawinangun)['kode'], [403, 404], true));

$nativeOrder = bacaNative('outlet/controller/OrderController.php');
$nativeModelOrder = bacaNative('outlet/models/Order.php');
$tubuhUbahStatus = substr($nativeModelOrder, (int) strpos($nativeModelOrder, 'function updateStatus'));

periksa('Bukti pembanding: native mengubah status pesanan bermodal nomor saja',
    str_contains($nativeOrder, "updateStatus(\$_POST['order_id']")
        && str_contains($tubuhUbahStatus, 'WHERE order_id = :id')
        && ! str_contains($tubuhUbahStatus, 'kode_outlet'),
    'potongan: '.substr(strip_tags($tubuhUbahStatus), 0, 90));

periksa('Bukti pembanding: native menyaring daftar pesanan outlet dengan LIKE berkarakter liar',
    str_contains($nativeModelOrder, 'kode_outlet LIKE :outlet')
        && str_contains($nativeModelOrder, "'%' . \$outlet . '%'"));

$nativeLacak = bacaNative('app/controllers/Tracking.php');

periksa('Bukti pembanding: native membaca kunci HP tanpa pernah membandingkannya',
    str_contains($nativeLacak, "\$_GET['phone_key']") && ! str_contains($nativeLacak, 'cust_phone'));

// ---------------------------------------------------------------------
// 5. PEMALSUAN HARGA DAN STRUKTUR KERANJANG
// ---------------------------------------------------------------------
serangan(
    '5. Mengubah harga dan isi keranjang dari peramban',
    'native/app/controllers/Pesanan.php:55 memakai $_POST["total_final"] sebagai total bayar dan :59 menyusun nomor pesanan dari uniqid',
    'harga dan total dihitung ulang dari tabel menu; kolom total kiriman peramban tidak lagi dibaca sama sekali'
);

$muatanKeranjang = [
    'harga dan total dipalsukan menjadi Rp 1' => [
        'keranjang' => [['id' => (int) $menuUji->id, 'nama' => 'Nama Palsu', 'harga' => 1, 'qty' => 2, 'catatan' => '']],
        'diterima' => true,
    ],
    'menu yang sudah tidak dijual' => [
        'keranjang' => [['id' => 999999, 'qty' => 1]],
        'diterima' => false,
    ],
    'jumlah nol' => [
        'keranjang' => [['id' => (int) $menuUji->id, 'qty' => 0]],
        'diterima' => false,
    ],
    'jumlah negatif' => [
        'keranjang' => [['id' => (int) $menuUji->id, 'qty' => -5]],
        'diterima' => false,
    ],
    'jumlah raksasa' => [
        'keranjang' => [['id' => (int) $menuUji->id, 'qty' => 999999]],
        'diterima' => false,
    ],
    'keranjang bukan JSON' => [
        'keranjang' => 'tidak-json',
        'diterima' => false,
    ],
    'keranjang kosong' => [
        'keranjang' => [],
        'diterima' => false,
    ],
    'outlet tidak terdaftar' => [
        'keranjang' => [['id' => (int) $menuUji->id, 'qty' => 1]],
        'outlet' => 'Outlet Tidak Pernah Ada',
        'diterima' => false,
    ],
];

foreach ($muatanKeranjang as $nama => $muatan) {
    $jumlahSebelum = TransaksiPesanan::query()->count();

    $kirim = kirim('/pesanan/proses-checkout', [
        'cust_name' => 'Penyerang Uji',
        'cust_phone' => $nomorUji,
        'payment' => 'Cash',
        'total_final' => 1,
        'cart_data' => json_encode($muatan['keranjang']),
        'outlet_name' => $muatan['outlet'] ?? $pasanganSiap->nama_lokasi,
    ], '', 'POST');

    $tercatat = TransaksiPesanan::query()->count() > $jumlahSebelum;

    if ($muatan['diterima']) {
        periksa($nama.' diterima lalu dihitung ulang', $kirim['galat'] === '' && $tercatat,
            'status '.$kirim['kode'].' | '.$kirim['galat']);
    } else {
        periksa($nama.' ditolak', ! $tercatat, 'status '.$kirim['kode'].' | pesanan tercatat');
    }
}

$pesananUji = TransaksiPesanan::query()->where('nama_pemesan', 'Penyerang Uji')->latest('id')->first();
$harusTotal = (int) $menuUji->harga * 2;

periksa('Total disimpan dari harga basis data, bukan Rp 1 kiriman peramban',
    $pesananUji !== null && (int) $pesananUji->total_bayar === $harusTotal,
    $pesananUji ? 'tersimpan '.$pesananUji->total_bayar.' | seharusnya '.$harusTotal : 'tidak ada pesanan tercatat');

periksa('Nama menu diambil dari basis data, bukan dari browser', $pesananUji !== null
    && str_contains((string) $pesananUji->items[0]['nama'], (string) $menuUji->nama));

if ($pesananUji !== null) {
    periksa('Nomor pesanan memakai bentuk tetap dan cukup acak',
        (bool) preg_match('/^DFC-\d{6}-[A-Z0-9]{10}$/', (string) $pesananUji->order_id),
        'nomor: '.$pesananUji->order_id);

    // Pulihkan stok yang tadi turun dan buang barang uji beserta kabar
    // pedagang yang ikut dibuat oleh alur pemesanan.
    StokOutlet::query()
        ->where('menu_id', $menuUji->id)
        ->where('kode_outlet', $pesananUji->kode_outlet)
        ->increment('stok', (int) $pesananUji->items[0]['qty']);

    NotifikasiKeluar::query()->where('pesanan', $pesananUji->order_id)->delete();
    $pesananUji->delete();
}

periksa('Pengendali tidak lagi membaca kolom total kiriman peramban',
    ! str_contains((string) file_get_contents(dirname(__DIR__, 2).'/app/Http/Controllers/PesananController.php'), "'total_final'"));

$nomorAsli = TransaksiPesanan::query()->pluck('order_id');
periksa('Semua nomor pesanan asli unik', $nomorAsli->unique()->count() === $nomorAsli->count());

$nativePesanan = bacaNative('app/controllers/Pesanan.php');
$barisTotalNative = current(array_filter(explode("\n", $nativePesanan),
    fn (string $b): bool => str_contains($b, 'total_final'))) ?: '';

periksa('Bukti pembanding: native menaruh total dari peramban dan memakai nomor dari uniqid',
    str_contains($nativePesanan, '$_POST[\'total_final\']')
        && str_contains($nativePesanan, 'substr(uniqid(), -4)'),
    'potongan: '.trim((string) $barisTotalNative));

// ---------------------------------------------------------------------
// 6. UNGGAH WEBSELL
// ---------------------------------------------------------------------
serangan(
    '6. Menyamar berkas skrip sebagai gambar',
    'native/app/controllers/Owner.php:746 menyaring ekstensi dari nama kiriman peramban, tanpa memeriksa isi berkas maupun ukuran hasil',
    'ekstensi diambil dari isi berkas, hanya jpg jpeg png webp yang disimpan, dan nama berkas disusun ulang secara acak'
);

$akunOwnerSementara = AkunOwner::query()->updateOrCreate(
    ['username' => 'ujikeamanan'],
    ['password' => Hash::make('rahasia-uji-123'), 'nama_pemilik' => 'Akun Uji Keamanan']
);

$kukiOwner = kukiLogin('owner', '/owner/login', 'user', 'pass', 'ujikeamanan', 'rahasia-uji-123');

periksa('Akun owner sementara dapat dipakai mengunggah', $kukiOwner !== '', 'login owner gagal');

// Gambar asli satu piksel dipakai untuk menguji dua celah sekaligus: nama
// kiriman yang mengaku skrip, dan nama berakhiran gambar ganda yang dipakai
// native agar berkas tertulis apa adanya di folder publik.
$pngAsli = (string) base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
);

$muatanUnggah = [
    'kerangka php bernama cangkang.php' => ['<?php print "masuk"; ?>', 'cangkang.php', 'tolak'],
    'php di belakang nama gambar' => ['<?php print "masuk"; ?>', 'gambar.png.php', 'tolak'],
    'php8 bernama cangkang.php8' => ['<?= "masuk" ?>', 'cangkang.php8', 'tolak'],
    'skrip berkedok nama png' => ['<?php print "masuk"; ?>', 'menyamar.png', 'tolak'],
    'png asli bernama shell.php' => [$pngAsli, 'shell.php', 'tolak'],
    'png asli bernama shell.php.png' => [$pngAsli, 'shell.php.png', 'ganti'],
];

foreach ($muatanUnggah as $nama => [$isi, $namaBerkas, $harus]) {
    Menu::query()->where('nama', 'Menu Uji Webshell')->delete();

    $berkasSebelum = glob(public_path('assets/img/owner/*')) ?: [];

    $jalanSementara = sys_get_temp_dir().'/uji-keamanan-'.$namaBerkas;
    file_put_contents($jalanSementara, $isi);

    $kirim = kirim('/owner/menu/simpan', [
        'nama' => 'Menu Uji Webshell',
        'harga' => 1000,
        'kategori' => 'satuan',
        'pemilik_menu' => Menu::PEMILIK_PUSAT,
    ], $kukiOwner, 'POST', [
        'foto' => new UploadedFile($jalanSementara, $namaBerkas, null, null, true),
    ]);

    @unlink($jalanSementara);

    $berkasBaru = array_values(array_diff(glob(public_path('assets/img/owner/*')) ?: [], $berkasSebelum));
    $namaDisimpan = array_map('basename', $berkasBaru);
    $galatFoto = (array) ($kirim['pesan']['foto'] ?? []);

    if ($harus === 'tolak') {
        // Penolakan harus datang dari pemeriksaan unggahan, bukan dari kolom
        // lain pada formulir, karena muatan dikirim dengan data menu yang sah.
        periksa($nama.' ditolak oleh pemeriksaan berkas, bukan oleh kolom lain',
            count($berkasBaru) === 0 && $kirim['galat'] === '' && $galatFoto !== []
                && ! Menu::query()->where('nama', 'Menu Uji Webshell')->exists(),
            'status '.$kirim['kode'].' | berkas baru '.count($berkasBaru).' | galat: '.implode(',', $galatFoto));
    } else {
        // Berkas yang isinya gambar sah tetap diterima, tetapi dituliskan
        // dengan nama acak berekstensi gambar, bukan nama kiriman.
        periksa($nama.' disimpan dengan nama acak berekstensi gambar',
            count($berkasBaru) === 1
                && (bool) preg_match('/^[a-f0-9]{16}\.png$/', (string) ($namaDisimpan[0] ?? ''))
                && ! in_array('shell.php.png', $namaDisimpan, true)
                && Menu::query()->where('nama', 'Menu Uji Webshell')->exists(),
            'berkas: '.implode(',', $namaDisimpan).' | status '.$kirim['kode'].
                ' | galat server '.$kirim['galat'].' | menu '.(int) Menu::query()->where('nama', 'Menu Uji Webshell')->count());
    }

    foreach ($berkasBaru as $sisa) {
        @unlink($sisa);
    }
}

Menu::query()->where('nama', 'Menu Uji Webshell')->delete();

$htaccessUnggahan = dirname(__DIR__, 2).'/public/assets/img/.htaccess';

periksa('Folder gambar dilengkapi aturan sendiri', is_file($htaccessUnggahan));
periksa('Aturan folder gambar mematikan eksekusi skrip',
    str_contains((string) file_get_contents($htaccessUnggahan), '-ExecCGI'));

$kodeOwner = (string) file_get_contents(dirname(__DIR__, 2).'/app/Http/Controllers/OwnerController.php');
periksa('Ekstensi diambil dari isi berkas, bukan dari nama kiriman pengunggah',
    str_contains($kodeOwner, 'guessExtension'));
periksa('Ukuran berkas dibatasi di tingkat aplikasi', str_contains($kodeOwner, "'max:'"));

$nativeUnggah = bacaNative('app/controllers/Owner.php');
periksa('Bukti pembanding: native menyaring unggahan dari nama saja tanpa memeriksa isi atau ukuran',
    str_contains($nativeUnggah, 'pathinfo($originalName, PATHINFO_EXTENSION)')
        && ! str_contains($nativeUnggah, 'finfo')
        && ! str_contains($nativeUnggah, 'getimagesize'));

// ---------------------------------------------------------------------
// 7. PENEBOKAN KATA SANDI
// ---------------------------------------------------------------------
serangan(
    '7. Menebak kata sandi berulang dari satu alamat',
    'native tidak punya pembatas laju dan native/outlet/controller/AuthController.php hanya mencatat login yang berhasil',
    'limiter dfc-login membatasi lima percobaan per menit per alamat dan per akun, dan penolakan selalu tercatat'
);

Cache::flush();

$akunUjiLaju = 'sutawinangun';
$jawabanLaju = [];

for ($percobaan = 1; $percobaan <= 8; $percobaan++) {
    $jawabanLaju[] = kirim('/outlet/login', ['username' => $akunUjiLaju, 'password' => 'salah-'.$percobaan], '', 'POST');
}

$kodeLaju = array_map(fn (array $j): int => $j['kode'], $jawabanLaju);

periksa('Lima percobaan pertama masih dilayani', ! in_array(429, array_slice($kodeLaju, 0, 5), true),
    'status: '.implode(',', $kodeLaju));
periksa('Percobaan keenam dan seterusnya dibatasi laju', in_array(429, array_slice($kodeLaju, 5), true),
    'status: '.implode(',', $kodeLaju));

$isiTerbatas = (string) ($jawabanLaju[7]['isi'] ?? '');
periksa('Halaman pembatas memakai tampilan berbahasa Indonesia',
    str_contains($isiTerbatas, 'Terlalu Banyak Permintaan') || str_contains($isiTerbatas, 'Permintaanmu terlalu sering'),
    'potongan: '.substr(strip_tags($isiTerbatas), 0, 80));

$catatanLaju = LogAktivitas::query()
    ->where('aksi', 'Percobaan Masuk Gagal')
    ->where('pelaku', $akunUjiLaju)
    ->count();

periksa('Setiap penolakan tercatat ke jejak audit', $catatanLaju >= 5, 'tercatat '.$catatanLaju);

$adaPembatas = array_filter($daftarBerkasNative,
    fn (string $f): bool => preg_match('/throttle|usleep|sleep\s*\(|Too Many/i', (string) file_get_contents($f)) === 1);
$authNative = bacaNative('outlet/controller/AuthController.php');

periksa('Bukti pembanding: native tidak punya pembatas laju dan hanya mencatat login berhasil',
    $adaPembatas === []
        && substr_count($authNative, '->add(') === 1
        && str_contains($authNative, 'Login Masuk'),
    'berkas berpembatas: '.implode(',', array_map('basename', $adaPembatas)));

// ---------------------------------------------------------------------
// 8. ENUMERASI AKUN DAN PENYIMPANAN KATA SANDI
// ---------------------------------------------------------------------
serangan(
    '8. Membedakan akun yang ada dari yang tidak ada',
    'native/app/models/Owner_model.php:11 membandingkan kata sandi owner teks biasa yang tertulis di dalam kode program',
    'jawaban untuk akun asing dan kata sandi keliru dibuat identik dan seluruh kata sandi disimpan sebagai hash bcrypt'
);

Cache::flush();

$sandiKeliru = kirim('/outlet/login', ['username' => 'sutawinangun', 'password' => 'sandi-ngawur'], '', 'POST');
$akunAsing = kirim('/outlet/login', ['username' => 'akun-tidak-ada-uji', 'password' => 'sandi-ngawur'], '', 'POST');

periksa('Kedua penolakan memakai status yang sama', $sandiKeliru['kode'] === $akunAsing['kode'],
    $sandiKeliru['kode'].' versus '.$akunAsing['kode']);
periksa('Kedua penolakan mengarahkan ke tempat yang sama', $sandiKeliru['tujuan'] === $akunAsing['tujuan'],
    $sandiKeliru['tujuan'].' versus '.$akunAsing['tujuan']);

$halamanKeliru = kirim('/outlet/login', [], $sandiKeliru['kuki']);
$halamanAsing = kirim('/outlet/login', [], $akunAsing['kuki']);

$pesanUmum = 'Username atau';

$pesanKeliru = (array) ($sandiKeliru['pesan']['login'] ?? []);
$pesanAsing = (array) ($akunAsing['pesan']['login'] ?? []);

periksa('Halaman login hanya menampilkan pesan umum untuk kata sandi keliru',
    str_contains($halamanKeliru['isi'], $pesanUmum),
    'kode '.$halamanKeliru['kode'].' | POST '.$sandiKeliru['kode'].' | kuki '.strlen((string) $sandiKeliru['kuki']).
        ' | nomor '.strlen(nomorSesi($sandiKeliru['kuki'])).' | alert '.(int) str_contains($halamanKeliru['isi'], 'alert-danger').
        ' | panjang '.strlen($halamanKeliru['isi']).' | galat: '.implode(',', $pesanKeliru));
periksa('Halaman login hanya menampilkan pesan umum untuk akun asing',
    str_contains($halamanAsing['isi'], $pesanUmum),
    'kode '.$halamanAsing['kode'].' | POST '.$akunAsing['kode'].' | galat: '.implode(',', $pesanAsing));

foreach (['tidak ditemukan', 'tidak terdaftar', 'akun tidak ada'] as $bocor) {
    periksa('Pesan "'.$bocor.'" tidak pernah muncul',
        ! str_contains(strtolower($halamanKeliru['isi']), $bocor)
        && ! str_contains(strtolower($halamanAsing['isi']), $bocor));
}

$hashOutlet = AdminOutlet::query()->whereNotNull('password')->pluck('password')->all();
$hashGudang = AdminGudang::query()->pluck('password')->all();
$hashMitra = AkunMitra::query()->pluck('password')->all();
$semuaHash = array_merge($hashOutlet, $hashGudang, $hashMitra, [$akunOwnerSementara->password]);

periksa('Tidak ada kata sandi tersimpan sebagai teks biasa', count($semuaHash) > 0
    && ! in_array('', array_map(fn ($h) => (string) $h, $semuaHash), true)
    && count(array_filter($semuaHash, fn ($h) => ! str_starts_with((string) $h, '$2y$'))) === 0,
    'sampel: '.implode(',', array_slice(array_map(fn ($h) => substr((string) $h, 0, 4), $semuaHash), 0, 4)));

periksa('Bukti pembanding: native membandingkan kata sandi owner dengan teks biasa di dalam kode',
    preg_match('/\$password\s*===\s*[\'"][^\'"]+[\'"]/', bacaNative('app/models/Owner_model.php')) === 1);

periksa('Laravel tidak lagi menaruh kredensial di berkas konfigurasi',
    ! str_contains((string) file_get_contents(dirname(__DIR__, 2).'/config/dfc.php'), 'owner_password'));

// ---------------------------------------------------------------------
// 9. INTEGRITAS LOG AUDIT
// ---------------------------------------------------------------------
serangan(
    '9. Mengubah isi log aktivitas setelah kejadian',
    'native/outlet/models/ActivityLog.php:9 hanya menyimpan waktu, pelaku, aksi, dan detail tanpa penjaga keutuhan',
    'setiap baris menyimpan sidik SHA-256 atas isinya ditambah sidik baris sebelumnya sehingga perubahan langsung terlihat'
);

$rantaiAwal = LogAktivitas::periksaRantai();
periksa('Rantai audit utuh sebelum gangguan', $rantaiAwal['putusnya'] === 0 && $rantaiAwal['total'] > 0,
    'total '.$rantaiAwal['total'].' | putus '.$rantaiAwal['putusnya']);

$sampel = LogAktivitas::query()->orderBy('id')->skip(3)->first();

if ($sampel === null) {
    echo "  (dilewati: log belum cukup panjang untuk disadap di tengah rantai)\n";
} else {
    $isiAsli = (string) $sampel->detail;

    DB::table('log_aktivitas')->where('id', $sampel->id)->update(['detail' => 'Diubah peretas.']);

    periksa('Baris yang diedit tidak cocok lagi dengan sidiknya',
        ! LogAktivitas::query()->find($sampel->id)->sidikSah());

    $rusak = LogAktivitas::periksaRantai();
    periksa('Pemeriksaan rantai menemukan baris yang disadap',
        $rusak['putusnya'] > 0 && $rusak['baris_pertama_rusak'] === $sampel->id,
        'baris pertama rusak: '.$rusak['baris_pertama_rusak']);

    DB::table('log_aktivitas')->where('id', $sampel->id)->update(['detail' => $isiAsli]);

    periksa('Sidik kembali cocok setelah isi asli dipasang kembali',
        LogAktivitas::query()->find($sampel->id)->sidikSah());
    periksa('Seluruh rantai utuh lagi', LogAktivitas::periksaRantai()['putusnya'] === 0);
}

LogAktivitas::catat('ujikeamanan', 'Uji Rantai', 'Penambahan sah di ujung rantai.');
$ekor = LogAktivitas::query()->orderByDesc('id')->first();

periksa('Penambahan sah tidak memutus rantai', $ekor !== null && $ekor->sidikSah()
    && LogAktivitas::periksaRantai()['putusnya'] === 0);

$kolomTambahan = ['peran', 'alamat_ip', 'pengguna_agent', 'tautan_sebelumnya', 'sidik_jari'];
$adaKolom = array_filter($kolomTambahan, fn (string $k): bool => Schema::hasColumn('log_aktivitas', $k));

periksa('Log menyimpan lebih daripada waktu, pelaku, aksi, dan detail',
    count($adaKolom) === count($kolomTambahan), count($adaKolom).' dari '.count($kolomTambahan));

// ---------------------------------------------------------------------
// 10. KEPALA JAWABAN KEAMANAN
// ---------------------------------------------------------------------
serangan(
    '10. Kepala jawaban yang membocorkan teknologi atau mengizinkan penanaan',
    'native tidak memanggil header() keamanan di berkas PHP mana pun; satu-satunya CSP adalah meta upgrade-insecure-requests di native/outlet/views/outlet.php:7',
    'perantara TambahPenandaKeamanan menambahkan nosniff, frame sama-sumber, CSP, dan menambal Cache-Control area privat'
);

Auth::forgetGuards();
$beranda = $kernel->handle(Request::create('/', 'GET'));

periksa('Nosniff dikirim', $beranda->headers->get('X-Content-Type-Options') === 'nosniff',
    (string) $beranda->headers->get('X-Content-Type-Options'));

$kebijakan = (string) $beranda->headers->get('Content-Security-Policy-Report-Only');

periksa('Kebijakan gambar memakai kepala Report-Only agar tampilan lama tidak patah',
    $beranda->headers->has('Content-Security-Policy-Report-Only') && ! $beranda->headers->has('Content-Security-Policy'));
periksa('Halaman tidak boleh ditanai situs lain', str_contains($kebijakan, "frame-ancestors 'self'"), $kebijakan);
periksa('Formulir hanya boleh dikirim ke situs sendiri', str_contains($kebijakan, "form-action 'self'"));

periksa('Versi PHP tidak diumbar', ! $beranda->headers->has('X-Powered-By'));

// Kepala yang dipasang peladen PHP tidak hilang hanya dengan menghapusnya dari
// objek jawaban, jadi diperiksa juga pada jawaban peladen yang sebenarnya.
$kodePenanda = (string) file_get_contents(dirname(__DIR__, 2).'/app/Http/Middleware/TambahPenandaKeamanan.php');
periksa('Kepala peladen dibersihkan sampai tingkat SAPI', str_contains($kodePenanda, "header_remove('X-Powered-By')"));

$kepalaSungguhan = @get_headers('http://127.0.0.1:8000/');

if ($kepalaSungguhan === false) {
    echo "  lewat   kepala peladen sungguhan (php artisan serve tidak berjalan)\n";
} else {
    $adaVersi = (bool) preg_grep('/^X-Powered-By:/i', $kepalaSungguhan);
    periksa('Peladen sungguhan tidak mengumbar versi PHP', ! $adaVersi,
        implode(' | ', array_slice($kepalaSungguhan, 0, 3)));
}

$berkasKepalaNative = array_filter($daftarBerkasNative,
    fn (string $f): bool => preg_match('/header\s*\(\s*[\'"]X-(Frame|Content-Type|Powered)/i', (string) file_get_contents($f)) === 1);

periksa('Bukti pembanding: native tidak mengirim satu pun kepala keamanan lewat PHP',
    $berkasKepalaNative === [] && count($daftarBerkasNative) > 0,
    'berkas berkirim kepala: '.implode(',', array_map('basename', $berkasKepalaNative)));

Auth::forgetGuards();
$panel = $kernel->handle(Request::create('/owner', 'GET', [], [config('session.cookie') => $kukiOwner]));

periksa('Area privat dilarang disimpan peramban maupun proksi',
    str_contains((string) $panel->headers->get('Cache-Control'), 'no-store'),
    (string) $panel->headers->get('Cache-Control'));

Auth::forgetGuards();
$publik = $kernel->handle(Request::create('/', 'GET'));

periksa('Halaman publik tidak ikut dilarang menyimpan', ! str_contains((string) $publik->headers->get('Cache-Control'), 'no-store'),
    (string) $publik->headers->get('Cache-Control'));

// ---------------------------------------------------------------------
// 11. PEMBERSIHAN DATA UJI
// ---------------------------------------------------------------------
echo "\n[11. Pembersihan data uji]\n";

ChatPesanan::query()->where('pesan', 'like', 'Uji keamanan:%')->delete();
TransaksiPesanan::query()->whereIn('order_id', [$pesananSutawinangun, $pesananCipto])->delete();
Menu::query()->where('nama', 'Menu Uji Webshell')->delete();
$akunOwnerSementara->delete();
Cache::flush();

$sisa = TransaksiPesanan::query()->where('order_id', 'like', 'UJI-KEAM%')->count()
    + ChatPesanan::query()->where('pesan', 'like', 'Uji keamanan:%')->count()
    + AkunOwner::query()->where('username', 'ujikeamanan')->count()
    + Menu::query()->where('nama', 'Menu Uji Webshell')->count();

periksa('Data uji tidak meninggalkan sisa', $sisa === 0, 'sisa '.$sisa);
periksa('Rantai audit tetap utuh setelah pembersihan', LogAktivitas::periksaRantai()['putusnya'] === 0);

echo "\n".str_repeat('=', 55)."\n";
echo "Lolos: $lolos | Bermasalah: $gagal\n";
