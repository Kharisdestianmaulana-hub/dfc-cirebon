<?php
/*
|--------------------------------------------------------------------------
| Uji Penggantian Kata Sandi Empat Panel
|--------------------------------------------------------------------------
| Sistem native tidak punya layar ganti kata sandi sama sekali. Kunci akun
| pemilik bahkan ditulis sebagai teks biasa di dalam berkas model dan
| dibandingkan memakai operator ===, sehingga siapa pun yang bisa membaca
| berkas itu langsung memegang semua panel.
|
| Yang diuji di sini: kunci lama wajib benar, kunci baru wajib kuat, sesi
| lama mati setelah kunci diganti, satu panel tidak bisa menyamar jadi panel
| lain, dan penembakan tebak-tebakan dibatasi per akun.
|
| Tiap bagian memakai akun sendiri karena penggantian kata sandi dibatasi
| lima permintaan per menit per akun.
|
| Jalankan: php tests/skrip/uji-sandi.php
*/

require __DIR__.'/PustakaUji.php';

use App\Models\AkunMitra;
use App\Models\AkunOwner;
use App\Models\AdminGudang;
use App\Models\AdminOutlet;
use App\Models\LogAktivitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

echo "== UJI PENGGANTIAN KATA SANDI ==\n";

// Jatah pembatas laju disimpan di cache. Dikosongkan lebih dulu supaya
// suite ini bisa dijalankan berulang dalam satu menit tanpa saling mengunci.
Cache::flush();

$sandiAwal = 'sandi-lama-123';
$sandiBaru = 'sandi-baru-456';

/**
 * Siapkan satu akun owner sementara dengan kata sandi yang sudah ber-hash.
 */
function akunOwnerUji(string $nama): AkunOwner
{
    return AkunOwner::query()->updateOrCreate(
        ['username' => $nama],
        ['password' => Hash::make('sandi-lama-123'), 'nama_pemilik' => 'Akun Uji Sandi']
    );
}

/**
 * Kuki sesi owner untuk satu akun, dilempar langsung supaya tidak memakai
 * salinan pustaka yang bisa basi setelah kata sandi diganti.
 *
 * @return array{0: string, 1: int}
 */
function masukOwner(string $nama, string $sandi): array
{
    $hasil = kirim('/owner/login', ['user' => $nama, 'pass' => $sandi], '', 'POST');

    return [$hasil['kuki'], $hasil['kode']];
}

// ---------------------------------------------------------------------
// 1. KUNCI LAMA WAJIB BENAR
// ---------------------------------------------------------------------
serangan(
    '1. Mengganti kunci tanpa membuktikan kunci lama',
    'native/app/models/Owner_model.php:11 membandingkan username dan password tertulis langsung dengan operator ===, tanpa hash dan tanpa pembandingan waktu konstan',
    'sandi lama diperiksa memakai Hash::check dan kegagalan dicatat ke log audit'
);

$nativeOwner = bacaNative('app/models/Owner_model.php');

periksa('Bukti pembanding: native membandingkan kredensial sebagai teks biasa',
    str_contains($nativeOwner, "=== '") && ! str_contains($nativeOwner, 'password_verify')
    && ! str_contains($nativeOwner, 'Hash::check'));

$akunTolak = akunOwnerUji('ujisandi-tolak');
[$kukiTolak] = masukOwner('ujisandi-tolak', $sandiAwal);

periksa('Akun owner sementara dapat masuk', $kukiTolak !== '', 'login owner gagal');

$salahKunci = kirim('/owner/ganti-sandi', [
    'sandi_lama' => 'sandi-salah-banget',
    'sandi_baru' => $sandiBaru,
    'sandi_ulangi' => $sandiBaru,
], $kukiTolak, 'POST');

periksa('Kata sandi lama yang salah ditolak', $salahKunci['kode'] === 302, 'status '.$salahKunci['kode']);
periksa('Penolakan dijelaskan lewat pesan galat', isset($salahKunci['pesan']['sandi_lama']),
    'pesan: '.json_encode(array_keys($salahKunci['pesan'])));
periksa('Kata sandi akun tidak ikut berubah saat penolakan',
    Hash::check($sandiAwal, (string) $akunTolak->fresh()->password));

$jejakGagal = LogAktivitas::query()
    ->where('pelaku', 'owner:ujisandi-tolak')
    ->where('aksi', 'Ganti Kata Sandi Gagal')
    ->exists();

periksa('Kegagalan ganti sandi meninggalkan jejak audit', $jejakGagal);

// ---------------------------------------------------------------------
// 2. KATA SANDI BARU WAJIB KUAT
// ---------------------------------------------------------------------
serangan(
    '2. Kata sandi lemah yang diterima begitu saja',
    'native tidak memiliki alur penggantian kata sandi, sehingga tidak ada aturan kekuatan yang bisa dibandingkan',
    'sandi baru disaring dengan aturan yang sama dipakai saat akun mitra dan outlet dibuat: minimal delapan karakter, huruf dan angka'
);

foreach (['pendek' => 'abc1', 'tanpa angka' => 'hanyaHurufSaja', 'sama dengan lama' => $sandiAwal] as $nama => $calon) {
    $tolak = kirim('/owner/ganti-sandi', [
        'sandi_lama' => $sandiAwal,
        'sandi_baru' => $calon,
        'sandi_ulangi' => $calon,
    ], $kukiTolak, 'POST');

    periksa('Kata sandi '.$nama.' ditolak', $tolak['kode'] === 302
        && isset($tolak['pesan']['sandi_baru']),
        'pesan: '.json_encode(array_keys($tolak['pesan'])));
}

$tidakSama = kirim('/owner/ganti-sandi', [
    'sandi_lama' => $sandiAwal,
    'sandi_baru' => $sandiBaru,
    'sandi_ulangi' => 'sandi-berbeda-999',
], $kukiTolak, 'POST');

periksa('Ulangan yang tidak sama dengan sandi baru ditolak', $tidakSama['kode'] === 302
    && isset($tidakSama['pesan']['sandi_ulangi']));
periksa('Sandi akun masih belum berubah setelah seluruh penolakan',
    Hash::check($sandiAwal, (string) $akunTolak->fresh()->password));

// ---------------------------------------------------------------------
// 3. PANEL TIDAK BISA MENYAMAR
// ---------------------------------------------------------------------
serangan(
    '3. Menyamar jadi panel lain lewat alamat URL',
    'native/outlet/controller/AuthController.php memeriksa sesi dengan satu penanda isLogin sehingga halaman outlet dan gudang saling bisa dibuka',
    'setiap rute ganti sandi punya guard sendiri di dalam kelompok jaga.* dan nama guard tidak pernah dibaca dari isi permintaan'
);

$akunOutlet = AdminOutlet::query()->updateOrCreate(
    ['username' => 'ujisandi-outlet'],
    ['password' => Hash::make($sandiAwal)]
);

$kukiOutlet = kukiLogin('outlet', '/outlet/login', 'username', 'password', 'ujisandi-outlet', $sandiAwal);
periksa('Akun outlet sementara dapat masuk', $kukiOutlet !== '', 'login outlet gagal');

$menyamar = kirim('/owner/ganti-sandi', [
    'sandi_lama' => $sandiAwal,
    'sandi_baru' => $sandiBaru,
    'sandi_ulangi' => $sandiBaru,
], $kukiOutlet, 'POST');

periksa('Karyawan outlet tidak bisa membuka rute ganti sandi owner', $menyamar['kode'] === 302
    && str_contains($menyamar['tujuan'], '/owner/login'), 'tujuan: '.$menyamar['tujuan']);
periksa('Kata sandi outlet tetap utuh walau rute owner ditembak',
    Hash::check($sandiAwal, (string) $akunOutlet->fresh()->password));

// ---------------------------------------------------------------------
// 4. SUKSES: SANDI BERGANTI DAN SESI LAMA MATI
// ---------------------------------------------------------------------
$akunBerhasil = akunOwnerUji('ujisandi-berhasil');
[$kukiBerhasil] = masukOwner('ujisandi-berhasil', $sandiAwal);

$berhasil = kirim('/owner/ganti-sandi', [
    'sandi_lama' => $sandiAwal,
    'sandi_baru' => $sandiBaru,
    'sandi_ulangi' => $sandiBaru,
], $kukiBerhasil, 'POST');

periksa('Ganti kata sandi berhasil', $berhasil['kode'] === 302
    && str_contains($berhasil['tujuan'], '/owner/login'),
    'status '.$berhasil['kode'].' | tujuan: '.$berhasil['tujuan']);

$akunBerhasil->refresh();

periksa('Kata sandi lama tidak lagi dikenali', ! Hash::check($sandiAwal, (string) $akunBerhasil->password));
periksa('Kata sandi baru tersimpan sebagai hash bcrypt', str_starts_with((string) $akunBerhasil->password, '$2y$'));
periksa('Kata sandi baru dikenali', Hash::check($sandiBaru, (string) $akunBerhasil->password));

$sesiLama = kirim('/owner', [], $kukiBerhasil);

periksa('Kuki sesi lama tidak lagi membuka panel owner', $sesiLama['kode'] === 302,
    'status '.$sesiLama['kode']);

$jejakBerhasil = LogAktivitas::query()
    ->where('pelaku', 'owner:ujisandi-berhasil')
    ->where('aksi', 'Ganti Kata Sandi')
    ->exists();

periksa('Kegantian sandi tercatat sebagai aksi tersendiri', $jejakBerhasil);

[$kukiPulih, $kodePulih] = masukOwner('ujisandi-berhasil', $sandiBaru);
$bukaLagi = kirim('/owner', [], $kukiPulih);

periksa('Akun dapat masuk kembali memakai kata sandi baru', $bukaLagi['kode'] === 200,
    'status '.$bukaLagi['kode'].' | login '.$kodePulih);

$kunciLamaDitolak = kirim('/owner/login', ['user' => 'ujisandi-berhasil', 'pass' => $sandiAwal], '', 'POST');
$panelKunciLama = kirim('/owner', [], $kunciLamaDitolak['kuki']);

periksa('Kata sandi lama tidak bisa dipakai masuk lagi', $kunciLamaDitolak['kode'] === 302
    && $panelKunciLama['kode'] === 302, 'panel dengan kuki lama: status '.$panelKunciLama['kode']);

// ---------------------------------------------------------------------
// 5. PERMINTAAN TANPA TOKEN CSRF
// ---------------------------------------------------------------------
serangan(
    '5. Formulir kirim tanpa tanda tangan sesi',
    'native/app/controllers/Owner.php:746 memproses perubahan data hanya dengan memeriksa ada tidaknya nama tombol, tanpa token anti-palsu',
    'setiap rute ganti sandi berada di kelompok web sehingga token CSRF wajib, dan hanya webhook pembayaran yang dibebaskan'
);

$permintaanPalsu = Request::create('/owner/ganti-sandi', 'POST', [
    'sandi_lama' => $sandiBaru,
    'sandi_baru' => 'sandi-perusak-777',
    'sandi_ulangi' => 'sandi-perusak-777',
]);
$permintaanPalsu->headers->set('Cookie', [config('session.cookie') => $kukiPulih]);

try {
    $responsPalsu = $kernel->handle($permintaanPalsu);
    $kodePalsu = $responsPalsu->getStatusCode();
} catch (\Throwable $e) {
    $kodePalsu = 0;
}

periksa('Formulir ganti sandi tanpa token CSRF ditolak', $kodePalsu === 419, 'status '.$kodePalsu);
periksa('Kata sandi tidak berubah oleh permintaan tanpa token',
    Hash::check($sandiBaru, (string) $akunBerhasil->fresh()->password));

// ---------------------------------------------------------------------
// 6. PEMBATAS LAJU PER AKUN
// ---------------------------------------------------------------------
serangan(
    '6. Tebak kata sandi lama tanpa henti',
    'native/app/controllers/Owner.php:53 menerima berapa pun percobaan login dari alamat mana pun, tanpa penghitung dan tanpa jeda',
    'layar ganti sandi dibatasi lima permintaan per menit untuk satu akun, sehingga akun lain di alamat yang sama tidak ikut dikunci'
);

$akunTembak = akunOwnerUji('ujisandi-tembak');
[$kukiTembak] = masukOwner('ujisandi-tembak', $sandiAwal);

$kodeTembak = [];

for ($percobaan = 1; $percobaan <= 7; $percobaan++) {
    $hasil = kirim('/owner/ganti-sandi', [
        'sandi_lama' => 'tebakan-'.$percobaan,
        'sandi_baru' => $sandiBaru,
        'sandi_ulangi' => $sandiBaru,
    ], $kukiTembak, 'POST');

    $kodeTembak[] = $hasil['kode'];
}

periksa('Tebakan sandi beruntun dibatasi, bukan dilayani terus', in_array(429, $kodeTembak, true),
    'kode: '.implode(',', $kodeTembak));
periksa('Akun yang ditebak tetap aman',
    Hash::check($sandiAwal, (string) $akunTembak->fresh()->password));

// Akun lain di alamat IP yang sama tidak boleh ikut terkunci oleh tebak-tebakan
// di atas; kalau ikut, satu penyerang bisa memblokir seluruh panel.
[$kukiBebas, $kodeBebas] = masukOwner('ujisandi-berhasil', $sandiBaru);
$tetapBisa = kirim('/owner', [], $kukiBebas);

periksa('Panel akun lain tetap terbuka walau ada akun yang sedang dibatasi', $tetapBisa['kode'] === 200,
    'status '.$tetapBisa['kode'].' | login '.$kodeBebas);

// ---------------------------------------------------------------------
// 7. TIGA PANEL LAIN: LAYAR PASANG DAN GANTI BERHASIL
// ---------------------------------------------------------------------
serangan(
    '7. Empat panel yang tidak punya cara mengganti kunci',
    'native hanya memiliki satu berkas tampilan login per panel dan tidak ada satu pun formulir penggantian kata sandi',
    'satu potongan tampilan dipakai bersama oleh owner, outlet, gudang, dan mitra; nama rute dikirim dari halaman induk, bukan dari permintaan'
);

$peranLain = [
    'outlet' => [AdminOutlet::class, 'ujisandi-outlet', '/outlet', 'username', 'password'],
    'gudang' => [AdminGudang::class, 'ujisandi-gudang', '/gudang', 'username', 'password'],
    'mitra' => [AkunMitra::class, 'ujisandi-mitra', '/mitra', 'username', 'password'],
];

foreach ($peranLain as $penjaga => [$model, $namaAkun, $alamat, $kolomUser, $kolomSandi]) {
    if ($model === AkunMitra::class) {
        $model::query()->updateOrCreate(['username' => $namaAkun], [
            'password' => Hash::make($sandiAwal),
            'nama_mitra' => 'Uji Sandi Mitra',
        ]);
    } else {
        $model::query()->updateOrCreate(['username' => $namaAkun], ['password' => Hash::make($sandiAwal)]);
    }

    $kuki = kukiLogin($penjaga, '/'.$penjaga.'/login', $kolomUser, $kolomSandi, $namaAkun, $sandiAwal);
    $halaman = kirim($alamat, [], $kuki);

    periksa('Panel '.$penjaga.' menampilkan formulir ganti kata sandi',
        $halaman['kode'] === 200 && str_contains($halaman['isi'], 'Ganti Kata Sandi')
        && str_contains($halaman['isi'], $penjaga.'/ganti-sandi'),
        'status '.$halaman['kode'].' | kuki '.($kuki === '' ? 'kosong' : 'ada'));

    $ganti = kirim($penjaga.'/ganti-sandi', [
        'sandi_lama' => $sandiAwal,
        'sandi_baru' => $sandiBaru,
        'sandi_ulangi' => $sandiBaru,
    ], $kuki, 'POST');

    $akun = $model::query()->where('username', $namaAkun)->first();

    periksa('Panel '.$penjaga.' benar-benar mengganti kata sandi', $ganti['kode'] === 302
        && Hash::check($sandiBaru, (string) $akun->password),
        'status '.$ganti['kode'].' | tujuan: '.$ganti['tujuan']);
}

// ---------------------------------------------------------------------
// 8. PEMBERESIHAN
// ---------------------------------------------------------------------
// Pembersihan memakai awalan, bukan daftar nama, supaya sisa dari percobaan
// yang berhenti di tengah jalan ikut terangkat.
AkunOwner::query()->where('username', 'like', 'ujisandi%')->delete();
AdminOutlet::query()->where('username', 'like', 'ujisandi%')->delete();
AdminGudang::query()->where('username', 'like', 'ujisandi%')->delete();
AkunMitra::query()->where('username', 'like', 'ujisandi%')->delete();

LogAktivitas::query()->where('pelaku', 'like', '%ujisandi%')->delete();

$sisa = AkunOwner::query()->where('username', 'like', 'ujisandi%')->count()
    + AdminOutlet::query()->where('username', 'like', 'ujisandi%')->count()
    + AdminGudang::query()->where('username', 'like', 'ujisandi%')->count()
    + AkunMitra::query()->where('username', 'like', 'ujisandi%')->count()
    + LogAktivitas::query()->where('pelaku', 'like', '%ujisandi%')->count();

periksa('Seluruh akun dan log uji sandi dibersihkan', $sisa === 0, 'sisa '.$sisa);
periksa('Rantai audit tetap utuh setelah uji sandi', LogAktivitas::periksaRantai()['putusnya'] === 0);

exit(simpulUji());
