<?php
/*
|--------------------------------------------------------------------------
| Uji Halaman Riwayat Penjualan dan Unduhan CSV
|--------------------------------------------------------------------------
| Halaman riwayat dipakai pemilik untuk membaca angka penjualan. Yang diuji
| di sini adalah kebenaran hitungan, kekarisan filter tanggal, dan keamanan
| berkas CSV yang dihasilkannya.
|
| Bagian paling penting ada pada CSV: sel teks yang dimulai dengan tanda
| sama, plus, minus, atau @ dibaca Excel sebagai rumus. Nama pemesan berasal
| dari tangan konsumen, jadi satu pesanan bernama "=cmd|..." dapat berubah
| menjadi perintah yang jalan di komputer pemilik saat ia membuka laporan.
|
| Semua permintaan dilempar lewat kernel sehingga middleware, validasi,
| perlindungan CSRF, dan penjaga sesi ikut bekerja seperti di peramban.
| Nomor pesanan dan nomor telepon yang dipakai di sini fiktif dan seluruh
| barisnya dihapus lagi pada bagian akhir.
|
| Jalankan: php tests/skrip/uji-laporan.php
*/

require __DIR__.'/PustakaUji.php';

use App\Models\AkunOwner;
use App\Models\LogAktivitas;
use App\Models\TransaksiPesanan;
use Illuminate\Support\Facades\Hash;

echo "== UJI RIWAYAT PENJUALAN DAN UNDUHAN CSV ==\n";

$kodeOutletUji = 'ujilaporan';
$tanggalUji = '2020-03-03';
$nomorUji = '0800000000777';

/**
 * Sebar satu pesanan uji dengan jam dan status yang ditentukan sendiri.
 */
function buatPesananLaporan(string $nomor, string $nama, int $jam, int $total, string $status): TransaksiPesanan
{
    return TransaksiPesanan::query()->create([
        'order_id' => $nomor,
        'nama_pemesan' => $nama,
        'no_hp' => '0800000000'.random_int(100, 999),
        'kode_outlet' => 'ujilaporan',
        'total_bayar' => $total,
        'metode_bayar' => 'QRIS',
        'detail_pesanan' => json_encode([['nama' => 'Dada', 'harga' => $total, 'qty' => 1, 'catatan' => '']], JSON_UNESCAPED_UNICODE),
        'status_pesanan' => $status,
        'waktu_pesan' => '2020-03-03 '.sprintf('%02d', $jam).':15:00',
    ]);
}

$nomorPesananUji = [
    'UJI-LAP-A',
    'UJI-LAP-B',
    'UJI-LAP-C',
    'UJI-LAP-JAHAT',
];

// Baris sisa percobaan sebelumnya dibersihkan lebih dulu supaya hitungan
// pada uji ini benar-benar berasal dari empat pesanan di bawah.
TransaksiPesanan::query()->whereIn('order_id', $nomorPesananUji)->delete();

buatPesananLaporan('UJI-LAP-A', 'Uji Laporan Satu', 10, 10000, 'Selesai');
buatPesananLaporan('UJI-LAP-B', 'Uji Laporan Dua', 10, 20000, 'Selesai');
buatPesananLaporan('UJI-LAP-C', 'Uji Laporan Tiga', 21, 30000, 'Menunggu Konfirmasi');

// Nama ini disusun seperti muatan yang dipakai menyerang laporan Excel:
// awalan tanda sama agar dianggap rumus, lalu sisipan baris baru agar
// satu baris laporan pecah menjadi baris palsu.
buatPesananLaporan('UJI-LAP-JAHAT', "=cmd|'/c calc'!\r\nA0", 21, 500, 'Selesai');

$akunOwnerSementara = AkunOwner::query()->updateOrCreate(
    ['username' => 'ujilaporan'],
    ['password' => Hash::make('rahasia-uji-123'), 'nama_pemilik' => 'Akun Uji Laporan']
);

$kukiOwner = kukiLogin('owner', '/owner/login', 'user', 'pass', 'ujilaporan', 'rahasia-uji-123');

periksa('Akun owner sementara dapat masuk ke halaman laporan', $kukiOwner !== '', 'login owner gagal');

// ---------------------------------------------------------------------
// 1. FILTER DAN HITUNGAN
// ---------------------------------------------------------------------
serangan(
    '1. Angka laporan yang bisa dibelokkan lewat alamat URL',
    'native/app/controllers/Owner.php:364 membaca tgl_mulai dan tgl_akhir langsung dari $_GET tanpa pemeriksaan bentuk, sementara native/app/views/owner/sisa/riwayat_penjualan.php:14 menjumlah total di dalam peramban dari seluruh baris yang ditarik tanpa batas',
    'batas tanggal divalidasi sebagai tanggal, rentang terbalik dibalik, hitungan diambil dari query yang sama dengan daftar yang ditampilkan, dan daftar dipecah per 50 baris'
);

$alamatPeriode = '/owner/riwayat-penjualan?tgl_mulai='.$tanggalUji.'&tgl_akhir='.$tanggalUji.'&outlet='.$kodeOutletUji;
$halaman = kirim($alamatPeriode, [], $kukiOwner);

periksa('Halaman riwayat terbuka untuk periode uji', $halaman['kode'] === 200, 'status '.$halaman['kode']);
periksa('Jumlah pesanan dihitung dari periode terpilih', str_contains($halaman['isi'], '<b>4</b>'),
    'angka pesanan tidak ditemukan di halaman');
periksa('Nilai transaksi empat pesanan uji dijumlahkan dengan benar', str_contains($halaman['isi'], 'Rp 60.500'),
    'total Rp 60.500 tidak muncul di halaman');
periksa('Pecahan selesai dan berjalan ikut ditampilkan',
    str_contains($halaman['isi'], 'Selesai / Masih Berjalan') && str_contains($halaman['isi'], '/ 1</small>'));
periksa('Jam sibuk muncul di halaman', str_contains($halaman['isi'], 'Peta Jam Sibuk'));
periksa('Grafik harian ikut tergambar', str_contains($halaman['isi'], 'Nilai Penjualan per Hari'));

// Preset tanggal dipakai orang lewat tautan, jadi hasilnya harus tetap
// masuk akal: 'minggu' menutup tujuh hari termasuk hari ini.
$halamanPreset = kirim('/owner/riwayat-penjualan?rentang=minggu', [], $kukiOwner);
$batasPreset = now()->subDays(6)->toDateString();

periksa('Preset tujuh hari memakai tanggal mulai yang benar', $halamanPreset['kode'] === 200
    && str_contains($halamanPreset['isi'], 'value="'.$batasPreset.'"'),
    'mulai '.$batasPreset.' tidak ditemukan');

// Tanggal rusak tidak boleh mengubah pertanyaan menjadi kesalahan server
// maupun bocornya galat basis data.
$halamanRusak = kirim('/owner/riwayat-penjualan?tgl_mulai=2020-13-99&tgl_akhir=abc', [], $kukiOwner);

periksa('Tanggal tidak masuk akal tidak menjatuhkan halaman', $halamanRusak['kode'] === 302,
    'status '.$halamanRusak['kode']);
periksa('Galat basis data tidak ikut dipamerkan',
    ! str_contains($halamanRusak['isi'], 'SQLSTATE') && ! str_contains($halamanRusak['isi'], 'syntax error'),
    'potongan: '.substr($halamanRusak['isi'], 0, 120));

// Rentang terbalik tetap menampilkan data, bukan daftar kosong.
$halamanBalik = kirim('/owner/riwayat-penjualan?tgl_mulai=2020-12-31&tgl_akhir='.$tanggalUji.'&outlet='.$kodeOutletUji, [], $kukiOwner);

periksa('Rentang terbalik dibalik sehingga data tetap terbaca', $halamanBalik['kode'] === 200
    && str_contains($halamanBalik['isi'], 'Rp 60.500'));

// ---------------------------------------------------------------------
// 2. UNDUHAN CSV
// ---------------------------------------------------------------------
serangan(
    '2. Laporan Excel yang berubah menjadi perintah',
    'native tidak menghasilkan berkas unduhan sama sekali, sehingga tidak ada perlindungan rumus yang bisa dibandingkan',
    'setiap sel teks yang dimulai dengan = + - @ atau tab diberi tanda petik satu di depan sehingga Excel membacanya sebagai teks'
);

$unduhTamu = kirim($alamatPeriode.'&unduh=csv');

periksa('Tamu tidak bisa mengunduh laporan pemilik', $unduhTamu['kode'] === 302, 'status '.$unduhTamu['kode']);

$unduh = kirim($alamatPeriode.'&unduh=csv', [], $kukiOwner);

periksa('Unduhan CSV berhasil diambil', $unduh['kode'] === 200, 'status '.$unduh['kode']);
periksa('Berkas dibuka dengan penanda UTF-8 agar Excel tidak merusak rupiah',
    str_starts_with($unduh['isi'], chr(239).chr(187).chr(191)));

$baris = array_values(array_filter(explode("\r\n", trim($unduh['isi'], chr(239).chr(187).chr(191)."\r\n"))));

periksa('Jumlah baris sama dengan kepala ditambah empat pesanan', count($baris) === 5,
    'dapat '.count($baris).' baris');
periksa('Kepala berkas memakai bahasa Indonesia', str_contains($baris[0], 'Pemesan')
    && str_contains($baris[0], 'Nomor HP') && str_contains($baris[0], 'Nilai (Rp)'));
periksa('Rincian menu ditulis ulang menjadi teks, bukan JSON mentah',
    str_contains($unduh['isi'], '1x Dada') && ! str_contains($unduh['isi'], '&quot;nama&quot;'));

$barisJahat = current(array_filter($baris, fn (string $b): bool => str_contains($b, 'cmd'))) ?: '';

periksa('Nama pemesan bermuatan rumus tidak tersisa apa adanya', $barisJahat !== ''
    && str_contains($barisJahat, '"\'=cmd|'),
    'potongan: '.substr($barisJahat, 0, 120));
periksa('Baris baru di dalam nama tidak memecah laporan menjadi baris palsu',
    substr_count($unduh['isi'], 'A0') === 1 && ! preg_match('/"A0"/', $unduh['isi']));

// Nilai uang sengaja tidak diapit tanda petik supaya langsung bisa dihitung.
periksa('Kolom nilai berbentuk angka murni', (bool) preg_match('/,(\d{4,6})$/', $baris[1]),
    'potongan: '.substr($baris[1], 0, 120));

// ---------------------------------------------------------------------
// 3. JEJAK AUDIT UNDUHAN
// ---------------------------------------------------------------------
serangan(
    '3. Laporan yang keluar dari panel tanpa meninggalkan jejak',
    'native/outlet/models/ActivityLog.php:9 hanya menyimpan waktu, pelaku, aksi, dan detail tanpa penjaga keutuhan, dan tidak ada satu pun berkas native yang mencatat tindakan mengunduh',
    'setiap unduhan dicatat sebagai aksi khusus beserta periode dan jumlah pesanan, lalu sidiknya dirantai seperti baris audit lain'
);

$jejakUnduh = LogAktivitas::query()
    ->where('pelaku', 'owner:ujilaporan')
    ->where('aksi', 'Mengunduh CSV Riwayat Penjualan')
    ->orderByDesc('id')
    ->first();

periksa('Unduhan CSV meninggalkan jejak audit', $jejakUnduh !== null);
periksa('Jejak audit menyebut periode yang diunduh', $jejakUnduh !== null
    && str_contains((string) $jejakUnduh->detail, $tanggalUji)
    && str_contains((string) $jejakUnduh->detail, '4 pesanan'),
    'detail: '.substr((string) ($jejakUnduh->detail ?? ''), 0, 140));

// ---------------------------------------------------------------------
// 4. PEMBERESIHAN
// ---------------------------------------------------------------------
TransaksiPesanan::query()->whereIn('order_id', $nomorPesananUji)->delete();
LogAktivitas::query()->where('pelaku', 'owner:ujilaporan')->delete();
$akunOwnerSementara->delete();

$sisa = TransaksiPesanan::query()->where('kode_outlet', $kodeOutletUji)->count()
    + AkunOwner::query()->where('username', 'ujilaporan')->count()
    + LogAktivitas::query()->where('pelaku', 'owner:ujilaporan')->count();

periksa('Pesanan, akun, dan log uji tidak meninggalkan sisa', $sisa === 0, 'sisa '.$sisa);
periksa('Rantai audit tetap utuh setelah uji laporan', LogAktivitas::periksaRantai()['putusnya'] === 0);

exit(simpulUji());
