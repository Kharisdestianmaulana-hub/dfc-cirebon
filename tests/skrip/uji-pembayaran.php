<?php
/*
|--------------------------------------------------------------------------
| Uji Fitur Pembayaran, Verifikasi Pedagang, dan Notifikasi WhatsApp
|--------------------------------------------------------------------------
| Yang diuji adalah perjalanan uang: pesanan lahir bersama catatan
| pembayaran, konsumen mengaku sudah transfer, pedagang memeriksa mutasi,
| gerbang pembayaran mengirim notifikasi bertanda tangan, dan rekonsiliasi
| menangkap selisih antara tagihan dan uang yang dinyatakan masuk.
|
| Semua permintaan dilempar lewat kernel sehingga middleware, validasi,
| perlindungan CSRF, dan pembatas laju ikut bekerja seperti di peramban.
| Nomor pesanan dan nomor telepon yang dipakai di sini fiktif dan seluruh
| barisnya dihapus lagi pada bagian akhir.
|
| Jalankan: php tests/skrip/uji-pembayaran.php
*/

require __DIR__.'/PustakaUji.php';

use App\Models\AdminOutlet;
use App\Models\AkunOwner;
use App\Models\Lokasi;
use App\Models\LogAktivitas;
use App\Models\Menu;
use App\Models\NotifikasiKeluar;
use App\Models\StokOutlet;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use App\Services\LayananNotifikasi;
use App\Services\LayananPembayaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

echo "== UJI PEMBAYARAN, VERIFIKASI PEDAGANG, DAN NOTIFIKASI ==\n";

$layananPembayaran = app(LayananPembayaran::class);

$menuUji = Menu::query()->orderBy('id')->first();
$stokUji = StokOutlet::query()
    ->where('menu_id', $menuUji->id)
    ->where('kode_outlet', 'sutawinangun')
    ->first();

periksa('Menu dan stok uji tersedia', $menuUji !== null && $stokUji !== null);

if ($menuUji === null || $stokUji === null) {
    exit(simpulUji());
}

$totalUji = (int) $menuUji->harga * 2;

// Semua barang uji memakai nomor telepon fiktif agar tidak ada pesan
// pengujian yang nyasar ke nomor pedagang sungguhan.
$nomorKonsumen = '0800000000223';
$nomorPedagang = '0800000000999';
$tanggalLama = '2020-01-05';

$namaBarang = ['Uji Pembayaran', 'Uji Pembayaran Lintas', 'Uji Rekonsiliasi', 'Uji Rekap'];
$nomorPesananUji = [];

$stokAwal = (int) $stokUji->stok;
$akunOutlet = AdminOutlet::query()->where('username', 'sutawinangun')->first();
$nomorPedagangLama = (string) ($akunOutlet->nomor_wa ?? '');
$akunOutlet->update(['nomor_wa' => $nomorPedagang]);

// Pemeriksaan yang berhenti di tengah jalan tidak boleh meninggalkan barang
// uji yang membuat pemeriksaan berikutnya salah baca.
TransaksiPesanan::query()->whereIn('nama_pemesan', $namaBarang)->delete();
NotifikasiKeluar::query()->where('judul', 'Rekap harian '.$tanggalLama)->delete();
Cache::flush();

$kunciClientLama = (string) config('dfc.midtrans.client_key');
$kunciServerLama = (string) config('dfc.midtrans.server_key');

/**
 * Buat satu pesanan fiktif tanpa melewati formulir pemesanan.
 */
function buatPesananUji(
    string $nomor,
    string $namaPemesan,
    string $kodeOutlet,
    int $total,
    string $status,
    string $nomorHp,
    ?string $waktu = null,
    string $metode = 'QRIS',
): TransaksiPesanan {
    TransaksiPesanan::query()->where('order_id', $nomor)->delete();

    return TransaksiPesanan::query()->create([
        'order_id' => $nomor,
        'nama_pemesan' => $namaPemesan,
        'no_hp' => $nomorHp,
        'kode_outlet' => $kodeOutlet,
        'total_bayar' => $total,
        'metode_bayar' => $metode,
        'detail_pesanan' => json_encode([['id' => 1, 'nama' => 'Menu Uji', 'harga' => $total, 'qty' => 1, 'catatan' => '']]),
        'status_pesanan' => $status,
        'waktu_pesan' => $waktu ?? now(),
    ]);
}

// ---------------------------------------------------------------------
// 1. PESANAN LAHIR BERSAMA CATATAN PEMBAYARAN
// ---------------------------------------------------------------------
serangan(
    '1. Membukukan pembayaran sejak pesanan dibuat',
    'native menyimpan metode bayar hanya sebagai teks pada tabel transaksi sehingga tidak ada jejak uang yang bisa diaudit',
    'setiap pesanan dibuat bersama satu baris transaksi_pembayaran berisi kanal, nilai, dan status yang berubah lewat jalur tercatat'
);

$hasilCheckout = kirim('/pesanan/proses-checkout', [
    'cust_name' => 'Uji Pembayaran',
    'cust_phone' => $nomorKonsumen,
    'payment' => 'QRIS',
    'cart_data' => json_encode([['id' => (int) $menuUji->id, 'qty' => 2, 'catatan' => '']]),
    'outlet_name' => (string) Lokasi::query()->where('username_admin', 'sutawinangun')->value('nama'),
], '', 'POST');

$nomorPesananA = '';
if (preg_match('#/pesanan/qris/([^?]+)#', $hasilCheckout['tujuan'], $cocok)) {
    $nomorPesananA = $cocok[1];
}

$pesananA = TransaksiPesanan::query()->where('order_id', $nomorPesananA)->first();
$nomorPesananUji[] = $nomorPesananA;

periksa('Pemesanan QRIS mengarahkan ke halaman pembayaran', $pesananA !== null, 'tujuan: '.$hasilCheckout['tujuan']);
periksa('Total dihitung dari harga basis data, bukan dari peramban',
    $pesananA !== null && (int) $pesananA->total_bayar === $totalUji,
    $pesananA ? 'tersimpan '.$pesananA->total_bayar.' | seharusnya '.$totalUji : 'tidak ada pesanan');

$pembayaranA = TransaksiPembayaran::query()->where('order_id', $nomorPesananA)->first();

periksa('Catatan pembayaran dibuat otomatis bersama pesanan', $pembayaranA !== null);
periksa('Kanal awal pembayaran adalah manual', (string) ($pembayaranA->kanal ?? '') === 'manual');
periksa('Nilai pembayaran meniru tagihan',
    $pembayaranA !== null && abs((float) $pembayaranA->jumlah - $totalUji) < 0.01,
    'jumlah: '.(string) ($pembayaranA->jumlah ?? '-'));
periksa('Status awal pembayaran Menunggu',
    (string) ($pembayaranA->status ?? '') === TransaksiPembayaran::MENUNGGU,
    'status: '.(string) ($pembayaranA->status ?? '-'));
periksa('Stok outlet turun sebanyak porsi yang dipesan',
    (int) StokOutlet::query()->where('menu_id', $menuUji->id)->where('kode_outlet', 'sutawinangun')->value('stok') === $stokAwal - 2,
    'stok sekarang: '.StokOutlet::query()->where('menu_id', $menuUji->id)->where('kode_outlet', 'sutawinangun')->value('stok'));

$notifikasiBaru = NotifikasiKeluar::query()->where('pesanan', $nomorPesananA)->orderByDesc('id')->first();

periksa('Pedagang dicatat menerima kabar pesanan baru', $notifikasiBaru !== null,
    'judul: '.(string) ($notifikasiBaru->judul ?? '-'));
periksa('Nomor WhatsApp pedagang yang dipakai sebagai tujuan',
    (string) ($notifikasiBaru->tujuan ?? '') === $nomorPedagang,
    'tujuan: '.(string) ($notifikasiBaru->tujuan ?? '-'));
periksa('Mode tanpa gateway menyimpan tautan kirim, bukan mengirim diam-diam',
    (string) ($notifikasiBaru->status ?? '') === NotifikasiKeluar::PERLU_TAUTAN,
    'status: '.(string) ($notifikasiBaru->status ?? '-'));
$tautanBaru = (string) ($notifikasiBaru->tautan ?? '');

periksa('Tautan menunjuk ke nomor pedagang dengan awalan 62',
    str_starts_with($tautanBaru, 'https://wa.me/6800000000999?text='), 'tautan: '.substr($tautanBaru, 0, 60));
periksa('Isi pesan dikode penuh sehingga baris baru tidak merusak tautan',
    ! str_contains($tautanBaru, ' ') && str_contains($tautanBaru, '%0A'), 'tautan: '.substr($tautanBaru, 0, 60));

// ---------------------------------------------------------------------
// 2. METODE YANG BELUM BISA DITUNTASKAN TIDAK DITAWARKAN
// ---------------------------------------------------------------------
serangan(
    '2. Menawarkan metode bayar yang tidak bisa dipakai',
    'native menampilkan tiga opsi bayar tanpa memeriksa apakah gerbangnya ada, sehingga pesanan bisa berakhir tanpa jalur penutupan',
    'pilihan Midtrans hanya dibuka bila kunci gerbang terpasang, dan tautan gerbang mengembalikan null saat layanan tidak dapat dihubungi'
);

$sebelumDitolak = TransaksiPesanan::query()->count();

$hasilMidtrans = kirim('/pesanan/proses-checkout', [
    'cust_name' => 'Uji Midtrans Belum Siap',
    'cust_phone' => $nomorKonsumen,
    'payment' => 'Midtrans',
    'cart_data' => json_encode([['id' => (int) $menuUji->id, 'qty' => 1, 'catatan' => '']]),
    'outlet_name' => 'Outlet 1 - Sutawinangun',
], '', 'POST', [], true);

periksa('Metode Midtrans ditolak selama kunci belum dipasang', $hasilMidtrans['kode'] === 422,
    'status '.$hasilMidtrans['kode'].' | galat: '.($hasilMidtrans['galat'] ?? ''));
periksa('Pesanan dengan metode fiktif tidak ikut tercatat',
    TransaksiPesanan::query()->count() === $sebelumDitolak);
periksa('Tautan gerbang mengembalikan null tanpa kunci',
    $layananPembayaran->tautanMidtrans($pesananA) === null);
$siapSebelum = LayananPembayaran::midtransSiap();

config([
    'dfc.midtrans.server_key' => 'SB-Midtrans-server-ujicoba',
    'dfc.midtrans.client_key' => 'SB-Midtrans-client-ujicoba',
]);

$siapSesudah = LayananPembayaran::midtransSiap();
config(['dfc.midtrans.server_key' => '']);

periksa('Gerbang dibuka hanya bila kedua kunci terisi',
    ! $siapSebelum && $siapSesudah && ! LayananPembayaran::midtransSiap(),
    'sebelum: '.var_export($siapSebelum, true).' | sesudah: '.var_export($siapSesudah, true));

config(['dfc.midtrans.server_key' => $kunciServerLama, 'dfc.midtrans.client_key' => $kunciClientLama]);

// ---------------------------------------------------------------------
// 3. PENGAKUAN BAYAR KONSUMEN
// ---------------------------------------------------------------------
serangan(
    '3. Menyatakan pesanan orang lain sudah dibayar',
    'native tidak punya tahap klaim bayar sama sekali; bukti transfer hanya berupa unggahan gambar tanpa pencocokan pemilik',
    'klaim menuntut nomor HP pemilik pesanan, dan pengakuan itu hanya menaikkan status menjadi Perlu Diperiksa'
);

$alamatKlaim = '/pesanan/konfirmasi-bayar/'.$nomorPesananA;

$klaimTanpaKunci = kirim($alamatKlaim, [], '', 'POST', [], true);
$klaimNomorOrang = kirim($alamatKlaim, ['phone_key' => '0800000000777'], '', 'POST', [], true);

periksa('Klaim tanpa nomor HP ditolak', $klaimTanpaKunci['kode'] === 422, 'status '.$klaimTanpaKunci['kode']);
periksa('Klaim dengan nomor HP milik orang lain ditolak', $klaimNomorOrang['kode'] === 422, 'status '.$klaimNomorOrang['kode']);

$statusSetelahDitolak = (string) TransaksiPembayaran::query()->where('order_id', $nomorPesananA)->value('status');
periksa('Status pembayaran tidak berubah setelah klaim ditolak',
    $statusSetelahDitolak === TransaksiPembayaran::MENUNGGU, 'status: '.$statusSetelahDitolak);

$klaimBenar = kirim($alamatKlaim, ['phone_key' => '0800 0000 00223'], '', 'POST', [], true);
$pembayaranA = TransaksiPembayaran::query()->where('order_id', $nomorPesananA)->first();

periksa('Nomor HP dengan pemisah tetap dikenali sebagai pemiliknya', $klaimBenar['kode'] === 200,
    'status '.$klaimBenar['kode'].' | '.substr($klaimBenar['isi'], 0, 80));
periksa('Pengakuan bayar menaikkan status menjadi Perlu Diperiksa',
    (string) $pembayaranA->status === TransaksiPembayaran::PERLU_DIPERIKSA, 'status: '.$pembayaranA->status);
periksa('Pengakuan konsumen tidak pernah langsung menyatakan lunas',
    (string) $pembayaranA->status !== TransaksiPembayaran::LUNAS && $pembayaranA->waktu_verifikasi === null,
    'verifikasi: '.(string) $pembayaranA->verifikasi_oleh);
periksa('Waktu pengakuan ikut tersimpan', $pembayaranA->waktu_diklaim !== null);

$notifikasiKlaim = NotifikasiKeluar::query()
    ->where('pesanan', $nomorPesananA)
    ->where('judul', 'like', 'Klaim pembayaran %')
    ->first();

periksa('Pedagang diberi tahu untuk memeriksa mutasi', $notifikasiKlaim !== null
    && str_contains(strtolower((string) $notifikasiKlaim->isi), 'mohon periksa mutasi'),
    'judul: '.(string) ($notifikasiKlaim->judul ?? '-'));

periksa('Pengakuan bayar tercatat pada jejak audit',
    LogAktivitas::query()->where('aksi', 'Klaim Pembayaran')->where('detail', 'like', '%'.$nomorPesananA.'%')->exists());

// ---------------------------------------------------------------------
// 4. VERIFIKASI OLEH PEDAGANG
// ---------------------------------------------------------------------
$pesananB = buatPesananUji('UJI-BAYAR-CIPTO', 'Uji Pembayaran Lintas', 'cipto', 25000, 'Menunggu Konfirmasi', '0800000000445');
$nomorPesananUji[] = $pesananB->order_id;

serangan(
    '4. Mengubah status pembayaran dari panel yang salah',
    'native/outlet/controller/OrderController.php mengubah status pesanan cukup dengan mengirim order_id, tanpa mengecek pemiliknya',
    'verifikasi menuntut sesi panel, menyaring pesanan lintas outlet, dan hanya menerima status Lunas atau Gagal'
);

$verifikasiTamu = kirim('/outlet/pesanan-masuk/verifikasi-bayar',
    ['order_id' => $pesananA->order_id, 'status' => 'Lunas'], '', 'POST', [], true);

periksa('Tamu tidak dapat memverifikasi pembayaran', $verifikasiTamu['kode'] === 302, 'status '.$verifikasiTamu['kode']);
periksa('Status tidak berubah oleh permintaan tamu',
    (string) TransaksiPembayaran::query()->where('order_id', $nomorPesananA)->value('status') === TransaksiPembayaran::PERLU_DIPERIKSA);

$kukiOutlet = kukiLogin('outlet', '/outlet/login', 'username', 'password', 'sutawinangun', 'outlet123');
periksa('Akun outlet dapat masuk untuk memverifikasi', $kukiOutlet !== '', 'login outlet gagal');

$verifikasiLintas = kirim('/outlet/pesanan-masuk/verifikasi-bayar',
    ['order_id' => 'UJI-BAYAR-CIPTO', 'status' => 'Lunas'], $kukiOutlet, 'POST', [], true);

periksa('Outlet tidak dapat memverifikasi pesanan outlet lain', $verifikasiLintas['kode'] === 422,
    'status '.$verifikasiLintas['kode'].' | '.substr($verifikasiLintas['isi'], 0, 80));
periksa('Pesanan outlet lain tetap tidak tersentuh',
    TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->count() === 0);

$verifikasiRefund = kirim('/outlet/pesanan-masuk/verifikasi-bayar',
    ['order_id' => $nomorPesananA, 'status' => 'Refund'], $kukiOutlet, 'POST', [], true);

periksa('Status di luar Lunas atau Gagal ditolak panel', $verifikasiRefund['kode'] === 422,
    'status '.$verifikasiRefund['kode']);

$verifikasiBenar = kirim('/outlet/pesanan-masuk/verifikasi-bayar',
    ['order_id' => $nomorPesananA, 'status' => 'Lunas'], $kukiOutlet, 'POST', [], true);

$pembayaranA = TransaksiPembayaran::query()->where('order_id', $nomorPesananA)->first();

periksa('Outlet menyatakan uang masuk untuk pesanannya sendiri', $verifikasiBenar['kode'] === 200,
    'status '.$verifikasiBenar['kode'].' | '.substr($verifikasiBenar['isi'], 0, 80));
periksa('Verifikasi mencatat siapa yang memeriksa',
    (string) $pembayaranA->status === TransaksiPembayaran::LUNAS
        && (string) $pembayaranA->verifikasi_oleh === 'outlet:sutawinangun'
        && $pembayaranA->waktu_verifikasi !== null,
    'oleh: '.(string) $pembayaranA->verifikasi_oleh);
periksa('Notifikasi pembayaran lunas ikut tercatat',
    NotifikasiKeluar::query()->where('pesanan', $nomorPesananA)->where('judul', 'like', 'Pembayaran lunas %')->exists());
periksa('Verifikasi pedagang tercatat pada jejak audit',
    LogAktivitas::query()->where('aksi', 'Verifikasi Pembayaran')->where('pelaku', 'outlet:sutawinangun')->exists());

$akunOwnerUji = AkunOwner::query()->updateOrCreate(
    ['username' => 'ujibayar'],
    ['password' => Hash::make('rahasia-uji-123'), 'nama_pemilik' => 'Akun Uji Pembayaran']
);

$kukiOwner = kukiLogin('owner', '/owner/login', 'user', 'pass', 'ujibayar', 'rahasia-uji-123');
periksa('Akun owner sementara dapat masuk', $kukiOwner !== '', 'login owner gagal');

$verifikasiOwner = kirim('/owner/verifikasi-bayar',
    ['order_id' => 'UJI-BAYAR-CIPTO', 'status' => 'Gagal'], $kukiOwner, 'POST', [], true);

periksa('Owner dapat menutup pembayaran macet milik outlet', $verifikasiOwner['kode'] === 200,
    'status '.$verifikasiOwner['kode'].' | '.substr($verifikasiOwner['isi'], 0, 80));
periksa('Peran owner tercatat sebagai penutup, bukan outlet',
    (string) TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->value('verifikasi_oleh') === 'owner:ujibayar',
    'oleh: '.(string) TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->value('verifikasi_oleh'));

// ---------------------------------------------------------------------
// 5. NOTIFIKASI DARI GERBANG PEMBAYARAN
// ---------------------------------------------------------------------
serangan(
    '5. Memalsukan kabar pembayaran dari luar',
    'native tidak menerima notifikasi apa pun; status bayar diubah sendiri oleh pemilik akun di panel tanpa bukti transaksi',
    'setiap muatan webhook wajib membawa tanda tangan SHA-512 yang hanya bisa disusun pemegang kunci webhook dan dibandingkan dengan hash_equals'
);

config(['dfc.midtrans.server_key' => 'kunci-uji-server']);

$tandaSah = static function (string $nomor, string $status, string $nilai): string {
    return hash('sha512', $nomor.$status.$nilai.'kunci-uji-server');
};

$muatanSettlement = [
    'order_id' => 'UJI-BAYAR-CIPTO',
    'transaction_status' => 'settlement',
    'status_code' => '200',
    'transaction_id' => 'TXN-UJI-1',
    'gross_amount' => '25000.00',
    'fraud_status' => 'accept',
];

$webhookTanpaTanda = kirimJson('/webhook/pembayaran', $muatanSettlement);
periksa('Muatan tanpa tanda tangan ditolak', $webhookTanpaTanda['kode'] === 422,
    'status '.$webhookTanpaTanda['kode'].' | galat: '.$webhookTanpaTanda['galat']);
periksa('Perute webhook tetap terbuka bagi pihak ketiga tanpa token CSRF',
    $webhookTanpaTanda['kode'] !== 419, 'status '.$webhookTanpaTanda['kode']);

$webhookPalsu = kirimJson('/webhook/pembayaran', $muatanSettlement + ['signature_key' => str_repeat('a', 128)]);
periksa('Tanda tangan karangan sendiri ditolak', $webhookPalsu['kode'] === 422,
    'status '.$webhookPalsu['kode']);
periksa('Status pembayaran tidak berubah oleh muatan palsu',
    (string) TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->value('status') === TransaksiPembayaran::GAGAL,
    'status: '.(string) TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->value('status'));
periksa('Setiap penolakan webhook meninggalkan jejak audit',
    LogAktivitas::query()->where('aksi', 'Webhook Ditolak')->count() >= 2,
    'jumlah: '.LogAktivitas::query()->where('aksi', 'Webhook Ditolak')->count());

$webhookAsing = kirimJson('/webhook/pembayaran', [
    'order_id' => 'PESANAN-YANG-TIDAK-ADA',
    'transaction_status' => 'settlement',
    'status_code' => '200',
    'transaction_id' => 'TXN-UJI-2',
    'gross_amount' => '99000.00',
] + ['signature_key' => $tandaSah('PESANAN-YANG-TIDAK-ADA', '200', '99000.00')]);

periksa('Nomor pesanan asing ditolak walau tanda tangannya benar', $webhookAsing['kode'] === 422,
    'status '.$webhookAsing['kode'].' | '.substr($webhookAsing['isi'], 0, 80));
periksa('Pembayaran palsu untuk nomor asing tidak tercipta',
    ! TransaksiPembayaran::query()->where('order_id', 'PESANAN-YANG-TIDAK-ADA')->exists());

$webhookSah = kirimJson('/webhook/pembayaran', $muatanSettlement + ['signature_key' => $tandaSah('UJI-BAYAR-CIPTO', '200', '25000.00')]);
$pembayaranB = TransaksiPembayaran::query()->where('order_id', 'UJI-BAYAR-CIPTO')->first();

periksa('Tanda tangan yang sah diterima gerbang', $webhookSah['kode'] === 200,
    'status '.$webhookSah['kode'].' | '.substr($webhookSah['isi'], 0, 80));
periksa('Status settlement diterjemahkan menjadi lunas',
    (string) $pembayaranB->status === TransaksiPembayaran::LUNAS && $pembayaranB->waktu_verifikasi !== null,
    'status: '.(string) $pembayaranB->status);
periksa('Nomor transaksi gerbang disimpan sebagai referensi',
    (string) $pembayaranB->referensi === 'TXN-UJI-1', 'referensi: '.(string) $pembayaranB->referensi);
periksa('Muatan disimpan tanpa kunci tanda tangan dan tanpa keterangan fraud',
    ! array_key_exists('signature_key', (array) json_decode((string) $pembayaranB->muatan, true))
        && ! array_key_exists('fraud_status', (array) json_decode((string) $pembayaranB->muatan, true)),
    'muatan: '.substr((string) $pembayaranB->muatan, 0, 90));
periksa('Kanal pembayaran berubah menjadi midtrans saat gerbang yang menutup',
    (string) $pembayaranB->kanal === 'midtrans', 'kanal: '.(string) $pembayaranB->kanal);

// Outlet fiktif ini sengaja tidak punya nomor WhatsApp: sistem harus diam
// dengan anggun, bukan mengirim ke nomor kosong atau menghentikan alur bayar.
periksa('Notifikasi tidak dipaksa ketika nomor pedagang kosong',
    ! NotifikasiKeluar::query()->where('pesanan', 'UJI-BAYAR-CIPTO')->exists()
        && ! NotifikasiKeluar::query()->where('kode_outlet', 'cipto')->where('judul', 'like', 'Pembayaran lunas %')->exists());

$permintaanTanpaToken = Request::create($alamatKlaim, 'POST', ['phone_key' => $nomorKonsumen]);
$permintaanTanpaToken->setLaravelSession(app('session.store'));

Auth::forgetGuards();
$kodeTanpaToken = $kernel->handle($permintaanTanpaToken)->getStatusCode();

periksa('Pengecualian CSRF hanya untuk perute webhook', $kodeTanpaToken === 419, 'status '.$kodeTanpaToken);
periksa('Daftar pengecualian CSRF hanya berisi perute webhook',
    substr_count((string) file_get_contents(dirname(__DIR__, 2).'/bootstrap/app.php'), "'webhook/pembayaran',") === 1);

config(['dfc.midtrans.server_key' => $kunciServerLama, 'dfc.midtrans.client_key' => $kunciClientLama]);

// ---------------------------------------------------------------------
// 6. REKONSILIASI UANG
// ---------------------------------------------------------------------
serangan(
    '6. Uang dan catatan yang tidak pernah dicocokkan',
    'native tidak punya cara untuk mengetahui pesanan selesai yang uangnya tidak pernah dicatat',
    'perintah pembayaran:rekonsiliasi membandingkan tagihan dengan catatan lunas dan berhenti dengan kode gagal saat ada selisih'
);

$pesananC = buatPesananUji('UJI-BAYAR-REKONSILIASI', 'Uji Rekonsiliasi', 'klayan', 40000, 'Sedang Disiapkan', '0800000000667');
$nomorPesananUji[] = $pesananC->order_id;

$cariTemuan = static function (array $daftar, string $nomor): string {
    foreach ($daftar as $baris) {
        if ($baris['order_id'] === $nomor) {
            return (string) $baris['masalah'];
        }
    }

    return '';
};

$temuan = $layananPembayaran->rekonsiliasi();

periksa('Pesanan aktif tanpa catatan pembayaran tertangkap',
    $cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI') === 'Pesanan aktif tanpa catatan pembayaran',
    'temuan: '.$cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI'));
periksa('Pesanan yang sudah cocok tidak dilaporkan', $cariTemuan($temuan, $nomorPesananA) === '',
    'temuan: '.$cariTemuan($temuan, $nomorPesananA));

$pesananC->update(['status_pesanan' => 'Selesai']);
$temuan = $layananPembayaran->rekonsiliasi();

periksa('Pesanan selesai tanpa uang masuk tertangkap',
    $cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI') === 'Pesanan selesai tetapi belum ada pembayaran lunas',
    'temuan: '.$cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI'));

$layananPembayaran->catat($pesananC, 'manual', 'QRIS')
    ->update(['status' => TransaksiPembayaran::LUNAS, 'jumlah' => 1]);

$temuan = $layananPembayaran->rekonsiliasi();

periksa('Selisih jumlah lunas dengan tagihan tertangkap',
    $cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI') === 'Jumlah lunas berbeda dari tagihan',
    'temuan: '.$cariTemuan($temuan, 'UJI-BAYAR-REKONSILIASI'));

$keluaranPerintah = Artisan::call('pembayaran:rekonsiliasi');
$isiPerintah = Artisan::output();

periksa('Perintah artisan berhenti dengan kode gagal saat ada temuan', $keluaranPerintah !== 0, 'kode '.$keluaranPerintah);
periksa('Perintah artisan menyebutkan jumlah ketidakcocokan',
    str_contains($isiPerintah, 'ketidakcocokan pembayaran'), 'potongan: '.trim(substr($isiPerintah, 0, 60)));

// ---------------------------------------------------------------------
// 7. REKAP HARIAN UNTUK PEDAGANG
// ---------------------------------------------------------------------
serangan(
    '7. Pedagang tidak tahu apa yang terjadi hari ini',
    'native hanya menampilkan tabel penjualan di layar pemilik tanpa salinan ke luar',
    'perintah notifikasi:bot menyusun rekap per outlet lalu menyimpannya sebagai tautan kirim atau mengirimnya lewat gateway'
);

$pesananD = buatPesananUji('UJI-BAYAR-REKAP', 'Uji Rekap', 'sutawinangun', 30000, 'Selesai', '0800000000888', $tanggalLama.' 10:00:00');
$nomorPesananUji[] = $pesananD->order_id;

$keluaranRekapSalah = Artisan::call('notifikasi:bot', ['tanggal' => 'kemarin']);
periksa('Tanggal tak berformat ditolak perintah', $keluaranRekapSalah !== 0, 'kode '.$keluaranRekapSalah);
periksa('Penolakan dijelaskan dengan contoh bentuk tanggal',
    str_contains(Artisan::output(), 'Format tanggal harus Y-m-d'));

$keluaranRekap = Artisan::call('notifikasi:bot', ['tanggal' => $tanggalLama]);
$isiRekap = Artisan::output();

$rekap = NotifikasiKeluar::query()
    ->where('kode_outlet', 'sutawinangun')
    ->where('judul', 'Rekap harian '.$tanggalLama)
    ->first();

periksa('Perintah rekap berjalan tanpa kesalahan', $keluaranRekap === 0, 'kode '.$keluaranRekap);
periksa('Rekap harian dibuat untuk outlet yang punya nomor', $rekap !== null,
    'isi perintah: '.trim(substr($isiRekap, 0, 70)));
periksa('Rekap menghitung jumlah, nilai, dan status pesanan', $rekap !== null
    && str_contains((string) $rekap->isi, 'Total pesanan: 1')
    && str_contains((string) $rekap->isi, 'Total nilai: Rp30.000')
    && str_contains((string) $rekap->isi, 'Selesai: 1'),
    'isi: '.substr((string) ($rekap->isi ?? ''), 0, 90));
periksa('Outlet tanpa nomor tidak dipaksa menerima rekap',
    ! NotifikasiKeluar::query()->where('kode_outlet', 'klayan')->where('judul', 'like', 'Rekap harian %')->exists()
        && ! NotifikasiKeluar::query()->where('kode_outlet', 'cipto')->where('judul', 'like', 'Rekap harian %')->exists());

$keluaranKosong = Artisan::call('notifikasi:bot', ['tanggal' => '2019-02-03']);
periksa('Hari tanpa pesanan dijawab dilewati, bukan error',
    $keluaranKosong === 0 && str_contains(Artisan::output(), 'rekap dilewati'),
    trim(Artisan::output()));

periksa('Rekap harian memakai pesan bergaya percakapan pedagang',
    str_contains((string) ($rekap->isi ?? ''), 'Rekap DFC '.$tanggalLama.' untuk sutawinangun'));

// ---------------------------------------------------------------------
// 8. PEMBERSIHAN DATA UJI
// ---------------------------------------------------------------------
$namaRekapUji = 'Rekap harian '.$tanggalLama;
$nomorUji = array_values(array_filter($nomorPesananUji, fn (string $n): bool => $n !== ''));

TransaksiPesanan::query()->whereIn('order_id', $nomorUji)->delete();
NotifikasiKeluar::query()
    ->whereIn('tujuan', [$nomorPedagang])
    ->orWhereIn('pesanan', $nomorUji)
    ->orWhere('judul', $namaRekapUji)
    ->delete();

$akunOutlet->update(['nomor_wa' => $nomorPedagangLama]);
StokOutlet::query()
    ->where('menu_id', $menuUji->id)
    ->where('kode_outlet', 'sutawinangun')
    ->update(['stok' => $stokAwal]);

config(['dfc.midtrans.client_key' => $kunciClientLama, 'dfc.midtrans.server_key' => $kunciServerLama]);

$sisaPesanan = TransaksiPesanan::query()->whereIn('nama_pemesan', $namaBarang)->count()
    + TransaksiPesanan::query()->whereIn('order_id', $nomorUji)->count();
$sisaPembayaran = TransaksiPembayaran::query()->whereIn('order_id', $nomorUji)->count();
$sisaNotifikasi = NotifikasiKeluar::query()->whereIn('tujuan', [$nomorPedagang])->count()
    + NotifikasiKeluar::query()->whereIn('pesanan', $nomorUji)->count()
    + NotifikasiKeluar::query()->where('judul', $namaRekapUji)->count();

periksa('Pesanan dan pembayaran uji tidak meninggalkan sisa',
    $sisaPesanan === 0 && $sisaPembayaran === 0, 'pesanan '.$sisaPesanan.' | pembayaran '.$sisaPembayaran);
periksa('Notifikasi uji tidak meninggalkan sisa', $sisaNotifikasi === 0, 'sisa '.$sisaNotifikasi);
periksa('Nomor WhatsApp pedagang kembali seperti semula',
    (string) AdminOutlet::query()->where('username', 'sutawinangun')->value('nomor_wa') === $nomorPedagangLama);
periksa('Stok outlet kembali seperti semula',
    (int) StokOutlet::query()->where('menu_id', $menuUji->id)->where('kode_outlet', 'sutawinangun')->value('stok') === $stokAwal);
periksa('Kunci Midtrans tidak tertinggal di konfigurasi sesi uji',
    trim((string) config('dfc.midtrans.server_key')) === $kunciServerLama
        && trim((string) config('dfc.midtrans.client_key')) === $kunciClientLama);

$akunOwnerUji->delete();
periksa('Akun owner sementara dibersihkan', ! AkunOwner::query()->where('username', 'ujibayar')->exists());
periksa('Rantai audit tetap utuh setelah seluruh alur uang berjalan',
    LogAktivitas::periksaRantai()['putusnya'] === 0);

exit(simpulUji());
