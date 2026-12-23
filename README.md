<div align="center">

<img src="docs/screenshot/logo-dfc.jpg" alt="Logo Dexpress Fried Chicken" width="180">

# DFC Cirebon - Sistem Manajemen Restoran

Aplikasi manajemen restoran Dexpress Fried Chicken (DFC) Cirebon.
Seluruh sistem telah dimigrasikan dari PHP native ke kerangka kerja Laravel 13
dengan pemrograman berorientasi objek penuh.

![Laravel](https://img.shields.io/badge/Laravel-13.35.0-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4.12-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-10.4-003545?logo=mariadb&logoColor=white)
![Lisensi](https://img.shields.io/badge/Lisensi-DFC%20Cirebon%20x%20UCIC-blue)

</div>

---

## Daftar Isi

1. [Ringkasan Proyek](#1-ringkasan-proyek)
2. [Teknologi yang Dipakai](#2-teknologi-yang-dipakai)
3. [Persyaratan Sistem](#3-persyaratan-sistem)
4. [Langkah Pemasangan](#4-langkah-pemasangan)
5. [Akun Bawaan](#5-akun-bawaan)
6. [Struktur Proyek](#6-struktur-proyek)
7. [Peta Route dan Fitur](#7-peta-route-dan-fitur)
8. [Perintah Artisan yang Sering Dipakai](#8-perintah-artisan-yang-sering-dipakai)
9. [Pengujian](#9-pengujian)
10. [Dokumentasi](#10-dokumentasi)
11. [Tangkapan Layar Aplikasi](#11-tangkapan-layar-aplikasi)
12. [Catatan Migrasi dari Native](#12-catatan-migrasi-dari-native)
13. [Lisensi](#13-lisensi)

---

## 1. Ringkasan Proyek

Aplikasi ini melayani lima kelompok pengguna dengan wilayah akses
yang terpisah satu sama lain.

| Wilayah | Pengguna | Jumlah Route | Cara Masuk |
|---------|----------|--------------|-----------|
| Publik | Pelanggan, pengunjung umum | 19 | Tanpa login |
| Gudang | Admin gudang pusat | 7 | Guard `gudang` |
| Outlet | Karyawan outlet | 17 | Guard `outlet` |
| Mitra | Mitra kerja sama | 6 | Guard `mitra` |
| Owner | Pemilik usaha | 39 | Guard `owner` |

Seluruh wilayah di atas memakai guard autentikasi Eloquent yang berdiri
sendiri, sehingga sesi milik satu peran tidak pernah dapat membuka wilayah
peran lain. Total terdapat 88 route aplikasi ditambah 2 route penyimpanan
bawaan Laravel, sehingga `php artisan route:list` menampilkan 91 baris.

### 1.1 Kemampuan yang Tumbuh di Luar Versi Native

Seluruh fitur versi native sudah dipindahkan lebih dahulu, baru kemudian
ditambahi kemampuan berikut. Rinciannya ada pada
`docs/PERUBAHAN-DARI-NATIVE.md`.

1. **Dua kanal pembayaran.** QRIS milik tiap outlet yang sebenarnya, dengan
   tombol pengakuan konsumen dan verifikasi karyawan; ditambah kanal Midtrans
   yang otomatis aktif bila kunci API diisi. Webhook-nya divalidasi melalui
   tanda tangan HMAC-SHA512.
2. **Rekonsiliasi uang.** Perbandingan status pembayaran internal dengan
   catatan gerbang, berjalan terjadwal setiap pagi dan dapat dijalankan manual
   melalui `php artisan pembayaran:rekonsiliasi`.
3. **Pemberitahuan ke pedagang.** Pesanan baru dan rekap penjualan harian
   dikirim melalui kanal WhatsApp yang dapat disetel mode sungguhan atau mode
   catatan saja.
4. **Pemantauan langsung.** Panel outlet dan halaman pelacakan tidak lagi
   memuat ulang halaman secara penuh; keduanya memeriksa data terbaru tiap
   beberapa detik dan memunculkan tombol merah di kanan bawah bila ada pesanan
   atau pesan yang belum terbaca.
5. **Analitik penjualan owner.** Rentang tanggal tervalidasi, kartu ringkasan,
   grafik batang penjualan per hari, peta jam sibuk 24 jam, rincian per status
   dan per outlet, paginasi, serta ekspor CSV.
6. **Ganti kata sandi di keempat panel**, dengan standar kekuatan sandi,
   pembatasan laju per akun, dan penutupan seluruh sesi lama.
7. **Jejak audit berantai** yang dapat dibuktikan keutuhannya, termasuk
   pencatatan setiap unduhan laporan.
8. **Nomor WhatsApp pedagang** pada akun outlet, dipakai tautan pesan cepat
   konsumen.

---

## 2. Teknologi yang Dipakai

### 2.1 Kerangka Kerja dan Bahasa

| Komponen | Versi | Kegunaan |
|----------|-------|----------|
| Laravel | 13.35.0 | Kerangka kerja utama |
| PHP | 8.4.12 | Bahasa pemrograman |
| Composer | 2.9.3 | Pengelola dependensi |
| MariaDB | 10.4 / 13.x | Basis data utama (`dfc_db`) |

### 2.2 Pustaka Antarmuka

Seluruh pustaka antarmuka dimuat melalui CDN agar tidak menambah
beban pemasangan dan tetap sama seperti versi native.

| Pustaka | Kegunaan |
|---------|----------|
| Bootstrap 5 | Tata letak dan komponen antarmuka |
| Font Awesome 6 | Ikon antarmuka |
| Phosphor Icons | Ikon tambahan |
| Chart.js | Grafik penjualan dan laporan |
| SweetAlert2 | Dialog konfirmasi dan notifikasi |
| Leaflet | Peta lokasi outlet |
| Google Fonts Poppins | Tipografi |

### 2.3 Fitur Laravel yang Dimanfaatkan

1. Eloquent ORM untuk seluruh operasi basis data.
2. Blade templating untuk seluruh tampilan.
3. Empat guard autentikasi terpisah untuk tiap peran.
4. Middleware kustom untuk penjagaan wilayah akses.
5. Migrasi dan seeder untuk pembentukan serta pengisian basis data.
6. Validasi permintaan bawaan beserta pesan berbahasa Indonesia.
7. Token CSRF untuk perlindungan setiap permintaan pengubah data.
8. `RateLimiter` untuk membatasi percobaan login, penggantian kata sandi,
   pengajuan kemitraan, dan halaman publik yang menulis data.
9. `Hash::make` (bcrypt) dan `Hash::check` untuk seluruh kata sandi.
10. `DB::transaction` beserta `lockForUpdate` untuk mencegah saldo stok
    dan status pembayaran rusak akibat permintaan bersamaan.
11. Penjadwalan tugas (`Schedule`) untuk rekonsiliasi pembayaran, rekap
    harian pedagang, dan pemeriksaan keutuhan log audit.
12. Kelas `App\Services` untuk memisahkan logika pembayaran, notifikasi,
    stok, dan perubahan kata sandi dari controller.

---

## 3. Persyaratan Sistem

Sebelum memasang aplikasi, pastikan perangkat telah memenuhi syarat berikut.

1. PHP versi 8.2 atau lebih baru beserta ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, dan `ctype`.
2. Composer versi 2.x.
3. Peladen basis data MySQL atau MariaDB. Aplikasi ini dikembangkan dan
   diuji di atas **MariaDB**, sehingga kolom `enum`, `AUTO_INCREMENT`,
   dan fungsi `HOUR()` yang dipakai pada laporan berjalan sebagaimana
   mestinya.
4. Node.js hanya diperlukan apabila hendak mengubah aset melalui Vite; aplikasi dapat berjalan tanpa Node.js.

### 3.1 Ekstensi PHP yang Tidak Wajib

Pengolahan gambar pada aplikasi ini sengaja **tidak** memanggil ekstensi
`gd` maupun `imagick`, dan pengemasan berkas tidak memakai `zip`.
Verifikasi unggahan gambar mengandalkan ekstensi bersama `fileinfo`
melalui aturan `image` dan `mimes:jpg,jpeg,png,webp`, sedangkan tampilan
gambar menyerahkannya ke peramban. Karena itu aplikasi dapat dipasang pada
PHP bawaan XAMPP/Laragon yang biasanya tidak membawa ketiga ekstensi
tersebut. Jika lingkungan memasang `gd`, tidak ada kode yang perlu diubah.

---

## 4. Langkah Pemasangan

### 4.1 Masuk ke Direktori Proyek

Berkas Composer berada di dalam folder `laravel`, bukan di akar repositori.

```bash
cd laravel
```

### 4.2 Pasang Dependensi

```bash
composer install
```

### 4.3 Siapkan Berkas Lingkungan

Salin berkas contoh lalu sesuaikan nilainya.

```bash
cp .env.example .env
php artisan key:generate
```

### 4.4 Atur Koneksi Basis Data dan Pengaturan Aplikasi

Buka berkas `.env` lalu sesuaikan bagian berikut.

```env
APP_NAME="DFC Cirebon"
APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dfc_db
DB_USERNAME=root
DB_PASSWORD=
```

Berkas `.env` juga menyimpan pengaturan khusus aplikasi yang dibaca
melalui `config/dfc.php`. Nilai bawaannya sudah aman untuk pengembangan.

| Variabel | Bawaan | Kegunaan |
|----------|--------|----------|
| `DFC_OWNER_USERNAME` | kosong | Nama akun owner yang dibuat pengisi data awal |
| `DFC_OWNER_PASSWORD` | kosong | Kata sandi awal owner; bila kosong, pengisi data mencetak kata sandi acak sekali tampil |
| `DFC_WA_ADMIN` | kosong | Nomor WhatsApp admin untuk tautan pesan cepat konsumen |
| `DFC_REALTIME_DETIK` | `10` | Selang detik polling halaman realtime |
| `MIDTRANS_SERVER_KEY` | kosong | Kunci Midtrans; kosong berarti kanal pembayaran manual dipakai |
| `MIDTRANS_CLIENT_KEY` | kosong | Kunci Midtrans sisi peramban |
| `MIDTRANS_WEBHOOK_KEY` | kosong | Kunci verifikasi tanda tangan notifikasi Midtrans |
| `MIDTRANS_IS_SANDBOX` | `true` | Memakai lingkungan uji Midtrans |
| `DFC_NOTIF_MODE` | `none` | Kanal pemberitahuan pedagang: `none` mencatat saja, `wa` mengirim sungguhan |
| `DFC_NOTIF_WA_URL` | kosong | Alamat gerbang WhatsApp yang dipakai mengirim |
| `DFC_NOTIF_WA_TOKEN` | kosong | Token gerbang WhatsApp |

### 4.5 Buat Basis Data

Buat basis data kosong bernama `dfc_db` melalui phpMyAdmin atau
melalui baris perintah.

```bash
mysql -u root -e "CREATE DATABASE dfc_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 4.6 Jalankan Migrasi dan Pengisian Data Awal

Perintah berikut akan membentuk seluruh tabel sekaligus mengisi data
asli DFC Cirebon sehingga aplikasi langsung berisi data sesungguhnya.

```bash
php artisan migrate --seed
```

Apabila basis data sudah pernah diisi dan hendak dibangun ulang dari awal,
tambahkan penanda `fresh`.

```bash
php artisan migrate:fresh --seed
```

### 4.7 Tautkan Penyimpanan Publik

Diperlukan apabila hendak memakai penyimpanan Laravel untuk berkas unggahan.

```bash
php artisan storage:link
```

### 4.8 Jalankan Aplikasi

```bash
php artisan serve
```

Aplikasi dapat dibuka pada alamat `http://127.0.0.1:8000`.

---

## 5. Akun Bawaan

Pengisi data awal membuat akun demo dengan kata sandi yang mudah diingat.
Kata sandi disimpan ter-hash (bcrypt) di basis data dan tidak pernah ditulis
ke dalam repository. Nilai di bawah ini hanya berlaku untuk data demo hasil
`php artisan db:seed`; untuk akun owner, pengisi data mencetak satu kata sandi
acak sekali di layar saat akun pertama dibuat.

### 5.1 Akun Inti

| Wilayah | Alamat Login | Nama Pengguna | Kata Sandi |
|---------|--------------|---------------|-----------|
| Gudang | /gudang/login | `Gudang` | `GudangDemo2026` |
| Mitra | /mitra/login | `kharis` | `kharis123` |
| Mitra | /mitra/login | `fajar` | `fajar123` |
| Owner | /owner/login | diambil dari `DFC_OWNER_USERNAME` | dicetak saat pengisian data awal, atau diambil dari `DFC_OWNER_PASSWORD` bila diisi |

Nama akun owner tidak ditulis di dokumentasi ini. Pengaturannya ada pada
variabel lingkungan `DFC_OWNER_USERNAME` dan `DFC_OWNER_PASSWORD` di berkas
`.env`, yang tidak ikut diunggah ke repository. Setelah masuk, kata sandi
owner dapat diganti lewat **Profil → Ganti Kata Sandi**.

### 5.2 Akun Outlet

Seluruh akun outlet demo memakai kata sandi yang sama, yaitu `outlet123`.

| Nama Pengguna | Nama Pengguna | Nama Pengguna | Nama Pengguna |
|---------------|---------------|---------------|---------------|
| `sutawinangun` | `cipto` | `klayan` | `sunyaragi` |
| `pemuda` | `palimanan` | `jambe` | `gegesik` |
| `kaplongan` | `tenajar` | `pamengkang` | `damar` |
| `kharis` | | | |

### 5.3 Privasi Data Contoh

Riwayat pesanan pada `DataAsliSeeder.php` aslinya diambil dari basis data
produksi. Sebelum ikut ke repository, identitas pelanggannya disamarkan:

| Kolom | Sebelum | Sesudah |
|-------|---------|---------|
| `transaksi_pesanan.nama_pemesan` | nama pelanggan asli | `Tamu 01`, `Tamu 02`, dst. (varian huruf besar-kecil dan spasi aslinya dipertahankan) |
| `transaksi_pesanan.no_hp`, `pengajuan_mitra.whatsapp`, `lokasi.telepon` | nomor asli | nomor fiktif berpola `0812xxxxxxNN` |
| `chat_pesanan.pesan` | memuat nama pemesan dan tautan berkas bukti bayar di peladen lama | nama ikut disamarkan, tautan diarahkan ke gambar contoh milik sendiri |
| `pengajuan_mitra.nama` | nama calon mitra asli | `Calon Mitra 01`, dst. |

Jumlah baris, harga, status, outlet, dan waktunya tidak diubah sama sekali,
sehingga laporan, grafik, dan ekspor CSV tetap menggambarkan bentuk data
asli. Skrip `tests/skrip/bangkitkan-seeder.php` melakukan penyamaran ini saat
membangkitkan seeder, jadi data pribadi tidak mungkin ikut lagi ketika
seeder disusun ulang di kemudian hari.

---

## 6. Struktur Proyek

```
laravel/
├── app/
│   ├── Console/Commands/
│   │   ├── KirimRekapHarian.php           notifikasi:bot, rekap harian pedagang
│   │   ├── LengkapiCatatanPembayaran.php  pembayaran:lengkapi, rapikan catatan lama
│   │   ├── PeriksaJejakAudit.php          audit:periksa, uji keutuhan log audit
│   │   └── PeriksaRekonsiliasiPembayaran.php  pembayaran:rekonsiliasi, cek selisih dana
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── HomeController.php         Beranda
│   │   │   ├── MenuController.php         Daftar menu
│   │   │   ├── LokasiController.php       Lokasi dan peta
│   │   │   ├── ProfilController.php       Profil perusahaan
│   │   │   ├── KemitraanController.php    Kemitraan
│   │   │   ├── PesananController.php      Pemesanan, QRIS, dan struk
│   │   │   ├── PembayaranController.php   Konfirmasi bayar dan webhook Midtrans
│   │   │   ├── TrackingController.php     Pelacakan pesanan dan chat
│   │   │   ├── GantiSandiController.php   Perubahan kata sandi empat panel
│   │   │   ├── GudangController.php       Panel gudang
│   │   │   ├── OutletController.php       Panel outlet dan chat
│   │   │   ├── MitraController.php        Portal mitra
│   │   │   └── OwnerController.php        Panel owner, analitik, dan ekspor
│   │   └── Middleware/
│   │       ├── JagaAdminGudang.php        Penjaga wilayah gudang
│   │       ├── JagaAdminOutlet.php        Penjaga wilayah outlet
│   │       ├── JagaMitra.php              Penjaga wilayah mitra
│   │       ├── JagaOwner.php              Penjaga wilayah owner
│   │       └── TambahPenandaKeamanan.php  Header keamanan untuk semua respons
│   ├── Models/                            20 model Eloquent
│   ├── Services/
│   │   ├── LayananPembayaran.php          Verifikasi Midtrans dan rekonsiliasi
│   │   ├── LayananNotifikasi.php          Pengiriman notifikasi ke pedagang
│   │   ├── LayananSandi.php               Aturan ganti kata sandi empat guard
│   │   └── LayananStok.php                Perpindahan stok gudang dan outlet
│   └── Support/
│       ├── AturanSandi.php                Standar kekuatan kata sandi
│       ├── BantuanTanggal.php             Pemformat tanggal Indonesia
│       └── JejakIntegritas.php            Sidik jari rantai log audit
├── bootstrap/app.php                       Penjaga wilayah, throttle, pengecualian CSRF webhook
├── config/
│   ├── auth.php                           4 guard dan 4 provider
│   └── dfc.php                            Kunci pembayaran, notifikasi, dan selang realtime
├── database/
│   ├── migrations/                        32 berkas migrasi
│   ├── schema_reference_native.sql        Rujukan skema warisan native
│   └── seeders/
│       ├── DatabaseSeeder.php             Pengatur urutan pengisian data
│       ├── DataAsliSeeder.php             Data asli DFC Cirebon
│       └── AkunOwnerSeeder.php            Pembuat akun owner dari .env
├── docs/
│   ├── SRS.md                             Spesifikasi kebutuhan
│   ├── ERD.md                             Rancangan basis data
│   ├── UJI-KEAMANAN.md                    Laporan pengujian keamanan
│   ├── PERUBAHAN-DARI-NATIVE.md           Daftar perubahan native ke Laravel
│   ├── PANDUAN-DEMO.md                    Naskah demonstrasi per fitur
│   ├── diagram/                           Berkas diagram draw.io
│   ├── screenshot/                        Tangkapan layar, logo, dan skrip pengambil
│   └── bukti/                             Tangkapan bukti hasil uji
├── public/                                Titik masuk aplikasi dan berkas yang dapat diakses umum
├── resources/views/
│   ├── layouts/                           5 layout induk
│   ├── publik/                            11 tampilan
│   ├── gudang/                            3 tampilan
│   ├── outlet/                            5 tampilan
│   ├── mitra/                             2 tampilan
│   ├── owner/                             16 tampilan
│   ├── partials/                          Bagian yang dipakai berulang (ganti sandi)
│   └── errors/                            4 halaman galat (404, 419, 429, 500) dan kerangkanya
├── routes/
│   ├── web.php                            88 route aplikasi
│   └── console.php                        Jadwal rekonsiliasi, rekap, dan audit
├── tests/
│   ├── Feature/  Unit/                    9 kelas uji PHPUnit, 69 uji
│   └── skrip/                             13 skrip uji fungsional dan keamanan
├── .env.example                           Contoh konfigurasi lingkungan, tanpa rahasia
├── AGENTS.md                              Aturan kontribusi: gaya kode dan cara menguji
├── LICENSE                                Naskah lisensi tertutup proyek
├── artisan                                Titik masuk perintah artisan
├── composer.json                          Daftar dependensi PHP
├── pint.json                              Konfigurasi gaya penulisan Pint
└── phpunit.xml                            Konfigurasi PHPUnit
```

---

## 7. Peta Route dan Fitur

Seluruh alamat di bawah ini dijaga oleh middleware wilayah masing-masing.
Permintaan POST, PUT, dan DELETE selain `webhook.pembayaran` menuntut token
CSRF yang sah; permintaan tanpa token balasan yang benar ditolak dengan
halaman 419.

### 7.1 Wilayah Publik (19 route)

| Alamat | Metode | Nama Route | Fitur |
|--------|--------|-----------|-------|
| / | GET | beranda | Beranda dan produk unggulan |
| /menu | GET | menu.index | Daftar menu beserta harga |
| /lokasi | GET | lokasi.index | Lokasi outlet dalam peta |
| /profil | GET | profil.index | Sejarah, visi, dan misi |
| /kemitraan | GET | kemitraan.index | Informasi kerja sama mitra |
| /kemitraan/kirim | POST | kemitraan.kirim | Mengirim formulir kemitraan |
| /pesanan | GET | pesanan.index | Katalog pemesanan |
| /pesanan/checkout | GET | pesanan.checkout | Formulir data pemesan |
| /pesanan/proses-checkout | POST | pesanan.proses_checkout | Menyimpan pesanan |
| /pesanan/qris/{orderId} | GET | pesanan.qris | Halaman pembayaran QRIS outlet |
| /pesanan/struk/{orderId} | GET | pesanan.struk | Struk yang dapat dicetak |
| /pesanan/konfirmasi-bayar/{orderId} | POST | pesanan.konfirmasi_bayar | Konsumen mengaku sudah bayar manual |
| /pesanan/status-outlet | GET | pesanan.status_outlet | Status buka/tutup toko |
| /tracking | GET | tracking.index | Halaman pelacakan |
| /tracking/riwayat | GET+POST | tracking.riwayat | Pelacakan berdasarkan nomor dan kunci |
| /tracking/detail | GET | tracking.detail | Rincian satu pesanan |
| /tracking/chat | POST | tracking.chat | Kirim pesan ke outlet |
| /tracking/status-baru | GET | tracking.status_baru | Titik akhir pelacakan realtime |
| /webhook/pembayaran | POST | webhook.pembayaran | Notifikasi Midtrans bertanda tangan |

### 7.2 Wilayah Gudang (7 route)

| Alamat | Metode | Nama Route | Fitur |
|--------|--------|-----------|-------|
| /gudang/login | GET | gudang.login | Halaman masuk |
| /gudang/login | POST | gudang.login.proses | Proses masuk |
| /gudang/logout | POST | gudang.logout | Keluar |
| /gudang | GET | gudang.index | Kondisi stok gudang |
| /gudang/update | POST | gudang.update | Memperbarui stok |
| /gudang/riwayat | GET | gudang.riwayat | Riwayat perubahan stok |
| /gudang/ganti-sandi | POST | gudang.ganti_sandi | Mengganti kata sandi akun |

### 7.3 Wilayah Outlet (17 route)

| Alamat | Metode | Nama Route | Fitur |
|--------|--------|-----------|-------|
| /outlet/login | GET | outlet.login | Halaman masuk |
| /outlet/login | POST | outlet.login.proses | Proses masuk |
| /outlet/logout | POST | outlet.logout | Keluar |
| /outlet | GET | outlet.index | Dasbor outlet |
| /outlet/penjualan | POST | outlet.penjualan | Mencatat penjualan |
| /outlet/stok | POST | outlet.stok | Memperbarui stok menu |
| /outlet/status | POST | outlet.status | Mengubah status toko |
| /outlet/pesanan-masuk | GET | outlet.pesanan_masuk | Pesanan dari pelanggan |
| /outlet/pesanan-masuk/baru | GET | outlet.pesanan_masuk.baru | Titik akhir realtime pesanan baru |
| /outlet/pesanan-masuk/chat | POST | outlet.pesanan_masuk.chat | Membalas pesan konsumen |
| /outlet/pesanan-masuk/status | POST | outlet.pesanan_masuk.status | Menaikkan status pesanan |
| /outlet/pesanan-masuk/verifikasi-bayar | POST | outlet.pesanan_masuk.verifikasi_bayar | Menyetujui pembayaran manual |
| /outlet/laporan | GET | outlet.laporan | Laporan keuangan |
| /outlet/laporan | POST | outlet.laporan.simpan | Menyimpan catatan laporan |
| /outlet/request-stok | POST | outlet.request_stok | Mengajukan penambahan stok |
| /outlet/riwayat-request | GET | outlet.riwayat_request | Riwayat permintaan stok |
| /outlet/ganti-sandi | POST | outlet.ganti_sandi | Mengganti kata sandi akun |

### 7.4 Wilayah Mitra (6 route)

| Alamat | Metode | Nama Route | Fitur |
|--------|--------|-----------|-------|
| /mitra/login | GET | mitra.login | Halaman masuk |
| /mitra/login | POST | mitra.login.proses | Proses masuk |
| /mitra/logout | POST | mitra.logout | Keluar |
| /mitra | GET | mitra.index | Portal pemantauan stok |
| /mitra/cek-stok | GET | mitra.cek_stok | Titik akhir data stok |
| /mitra/ganti-sandi | POST | mitra.ganti_sandi | Mengganti kata sandi akun |

### 7.5 Wilayah Owner (39 route)

| Alamat | Metode | Nama Route | Fitur |
|--------|--------|-----------|-------|
| /owner/login | GET | owner.login | Halaman masuk |
| /owner/login | POST | owner.login.proses | Proses masuk |
| /owner/logout | POST | owner.logout | Keluar |
| /owner, /owner/dashboard | GET | owner.dashboard | Ringkasan usaha |
| /owner/ganti-sandi | POST | owner.ganti_sandi | Mengganti kata sandi owner |
| /owner/verifikasi-bayar | POST | owner.verifikasi_bayar | Verifikasi pembayaran lintas outlet |
| /owner/menu | GET | owner.menu.index | Kelola menu |
| /owner/menu/form/{id?} | GET | owner.menu.form | Tambah dan ubah menu |
| /owner/menu/simpan | POST | owner.menu.simpan | Menyimpan menu beserta gambar |
| /owner/menu/hapus/{id} | POST | owner.menu.hapus | Menghapus menu |
| /owner/lokasi | GET | owner.lokasi.index | Kelola lokasi |
| /owner/lokasi/form/{id?} | GET | owner.lokasi.form | Tambah dan ubah lokasi |
| /owner/lokasi/simpan | POST | owner.lokasi.simpan | Menyimpan lokasi beserta QRIS |
| /owner/lokasi/hapus/{id} | POST | owner.lokasi.hapus | Menghapus lokasi |
| /owner/outlet-karyawan | GET | owner.outlet_karyawan | Daftar akun karyawan outlet |
| /owner/outlet-karyawan/update | POST | owner.outlet_karyawan.update | Memperbarui akun karyawan |
| /owner/outlet-karyawan/aktifkan | POST | owner.outlet_karyawan.aktifkan | Menyalakan dan mematikan akun |
| /owner/stok-gudang | GET | owner.stok_gudang | Stok gudang pusat |
| /owner/stok-gudang/tambah | POST | owner.stok_gudang.tambah | Menambah item stok |
| /owner/stok-gudang/edit | POST | owner.stok_gudang.edit | Memperbarui item stok |
| /owner/stok-gudang/hapus/{id} | POST | owner.stok_gudang.hapus | Menghapus item stok |
| /owner/atur-gudang | GET | owner.atur_gudang | Pengaturan kredensial gudang |
| /owner/atur-gudang | POST | owner.atur_gudang.simpan | Menyimpan kredensial gudang |
| /owner/request-stok | GET | owner.request_stok | Daftar permintaan stok |
| /owner/request-stok/approve | POST | owner.request_stok.approve | Menyetujui dan memindahkan stok |
| /owner/request-stok/tolak | POST | owner.request_stok.tolak | Menolak permintaan |
| /owner/laporan-full | GET | owner.laporan_full | Laporan gabungan seluruh outlet |
| /owner/riwayat-penjualan | GET | owner.riwayat_penjualan | Analitik penjualan, grafik, peta jam sibuk |
| /owner/riwayat-penjualan?unduh=csv | GET | owner.riwayat_penjualan | Ekspor CSV aman dari injeksi formula |
| /owner/log-aktivitas | GET | owner.log_aktivitas | Log aktivitas beserta keutuhan rantai |
| /owner/profil | GET | owner.profil | Profil perusahaan |
| /owner/profil | POST | owner.profil.simpan | Memperbarui profil perusahaan |
| /owner/kemitraan | GET | owner.kemitraan | Daftar pengajuan kemitraan |
| /owner/kemitraan/setujui/{id} | POST | owner.kemitraan.setujui | Menyetujui pengajuan |
| /owner/kemitraan/tolak/{id} | POST | owner.kemitraan.tolak | Menolak pengajuan |
| /owner/kemitraan/hapus/{id} | POST | owner.kemitraan.hapus | Menghapus pengajuan |
| /owner/akun-mitra | GET | owner.akun_mitra | Daftar akun mitra |
| /owner/akun-mitra/tambah | POST | owner.akun_mitra.tambah | Membuat akun mitra |
| /owner/akun-mitra/hapus/{id} | POST | owner.akun_mitra.hapus | Menghapus akun mitra |

---

## 8. Perintah Artisan yang Sering Dipakai

### 8.1 Perintah Umum

```bash
# Melihat seluruh route yang terdaftar
php artisan route:list

# Melihat route dalam format JSON
php artisan route:list --json

# Menjalankan migrasi
php artisan migrate

# Membangun ulang basis data beserta data awal
php artisan migrate:fresh --seed

# Menjalankan pengisi data saja
php artisan db:seed

# Membersihkan seluruh cache aplikasi
php artisan optimize:clear

# Membangun ulang cache konfigurasi dan route
php artisan optimize

# Melihat jadwal tugas yang terdaftar
php artisan schedule:list

# Masuk ke mode interaktif
php artisan tinker
```

### 8.2 Perintah Khusus Aplikasi

| Perintah | Kegunaan |
|----------|----------|
| `php artisan pembayaran:lengkapi` | Melengkapi kolom pembayaran pesanan lama agar ikut terhitung pada rekap; tambahkan `--hanya-lihat` untuk menghitung saja tanpa menulis |
| `php artisan pembayaran:rekonsiliasi` | Membandingkan status pembayaran internal dengan catatan gerbang; menjadwalkannya setiap 07:00 |
| `php artisan notifikasi:bot {tanggal?}` | Mengirim rekap penjualan harian ke pedagang; bentuk tanggal `Y-m-d`, default hari ini |
| `php artisan audit:periksa` | Memeriksa keutuhan rantai log audit dan melaporkan baris yang putus |

Ketiga tugas terjadwal berjalan otomatis bila penj jadwal aktif:

```bash
# Lingkungan pengembangan
php artisan schedule:work

# Peladen sungguhan, dipasang sekali melalui crontab
* * * * * php artisan schedule:run >> /dev/null 2>&1
```

---

## 9. Pengujian

Seluruh skrip pengujian berada pada folder `tests/skrip`. Tidak ada yang
memakai basis data palsu: setiap skrip dijalankan terhadap basis data
`dfc_db` yang berisi data asli, sehingga yang diuji adalah kondisi
sungguhan. Masing-masing skrip membuat akun atau pesanannya sendiri dengan
nama berawalan khas, lalu menghapusnya kembali pada akhir pelaksanaan.

Prasyarat: peladen MySQL/MariaDB aktif dan basis data sudah dimigrasi
beserta diisi data awal.

```bash
php artisan migrate:fresh --seed
```

### 9.1 Daftar Skrip dan Hasil yang Diharapkan

| Perintah | Yang Diuji | Lolos |
|----------|-----------|-------|
| `php tests/skrip/uji_paritas.php` | Seluruh route GET pada lima wilayah tampil tanpa kesalahan | 33 |
| `php tests/skrip/uji_login.php` | Masuk dan keluar keempat guard, penolakan kata sandi salah, penjagaan lintas wilayah | 47 |
| `php tests/skrip/uji_fungsional.php` | Alur tulis inti: membuat dan menghapus menu, permintaan stok, pemesanan | 26 |
| `php tests/skrip/uji_chat.php` | Percakapan dua arah konsumen-outlet, pesan kosong, penolakan lintas outlet | 22 |
| `php tests/skrip/uji-keamanan.php` | Injeksi SQL, XSS, CSRF, pembatasan laju, kebocoran informasi, penyaringan unggahan, perender aman pesan chat | 109 |
| `php tests/skrip/uji-pembayaran.php` | QRIS manual, verifikasi pembayaran, tanda tangan webhook Midtrans, rekonsiliasi, notifikasi pedagang | 75 |
| `php tests/skrip/uji-laporan.php` | Rentang tanggal analitik owner, grafik, ekspor CSV dan penahan injeksi formula, jejak audit unduhan | 24 |
| `php tests/skrip/uji-sandi.php` | Ganti kata sandi keempat panel: validasi, penolakan lintas guard, penutupan sesi, pembatasan laju per akun | 35 |
| `php tests/skrip/uji-unggah-gambar.php` | Penolakan berkas bukan gambar, berkas melebihi batas, dan ekstensi ganda | 16 |
| `php tests/skrip/uji-hak-akses-mitra.php` | Mitra hanya dapat membaca stok yang menjadi haknya | 7 |
| `php tests/skrip/uji_asap.php` | Uji asap: sebelas halaman publik dan halaman masuk dapat dirender | 11 |
| `php tests/skrip/uji_asap_auth.php` | Uji asap terautentikasi: dasbor tiap peran benar-benar terbuka | 8 |
| `php tests/skrip/pemeriksa-cakupan.php` | Merender 37 halaman GET memakai sesi tiap peran dan melaporkan yang mati | 37 halaman, 0 bermasalah |

Sepuluh skrip pertama di atas menghasilkan **394 pemeriksaan dengan 0
permasalahan**. Setiap skrip juga menutup bagiannya dengan membuktikan rantai
log audit masih utuh, sehingga tidak ada uji yang meninggalkan jejak palsu.

### 9.2 Menjalankan Seluruhnya Sekali Jalan

```bash
for f in tests/skrip/uji_paritas.php tests/skrip/uji_login.php \
         tests/skrip/uji_fungsional.php tests/skrip/uji_chat.php \
         tests/skrip/uji-keamanan.php tests/skrip/uji-pembayaran.php \
         tests/skrip/uji-laporan.php tests/skrip/uji-sandi.php \
         tests/skrip/uji-unggah-gambar.php tests/skrip/uji-hak-akses-mitra.php; do
    echo "===== $f ====="
    php "$f" | tail -3
done
```

Skrip pengaman laju memakai basis data cache, jadi jalankan satu per satu,
bukan serentak. Bila menjalankan ulang skrip uji sandi atau uji keamanan dalam
satu menit yang sama, tunggu sampai catatan lajunya kedaluwarsa atau kosongkan
lebih dulu melalui `php artisan cache:clear`.

### 9.3 Uji PHPUnit

```bash
php artisan test
```

Hasilnya **69 uji, 435 pemeriksaan, 0 gagal** pada MariaDB maupun sqlite.
Skrip di bagian 9.1 menguji aplikasi yang sedang berjalan, sedangkan PHPUnit
menggembok aturan di dalam kode agar tidak longgar tanpa sengaja saat fitur
lain diubah. Uji PHPUnit memakai basis data sqlite in-memory, jadi ia tidak
pernah menyentuh data demo Anda.

| Berkas uji | Yang digembok |
|------------|---------------|
| `tests/Unit/JejakIntegritasTest.php` | Sidik SHA-256 rantai audit: pasti untuk isi yang sama, berubah untuk satu karakter yang berbeda |
| `tests/Unit/AturanSandiTest.php` | Satu kebijakan kata sandi untuk keempat panel, termasuk pesan berbahasa Indonesia dan kata sandi acakan yang selalu sah |
| `tests/Unit/ChatPesananSaringTest.php` | Penyaring isi chat warisan native: skrip mati, hanya `<br>`, `<strong>`, dan gambar `http(s)` yang dihidupkan |
| `tests/Unit/TransaksiPesananNomorTest.php` | Pengenal pemilik pesanan: toleran gaya penulisan nomor (`0`, `62`, `+62`, spasi), tetap menolak nomor lain |
| `tests/Feature/AuditRantaiTest.php` | Rantai utuh setelah tiga catatan; mendeteksi baris diedit, baris dihapus, dan baris palsu disisip |
| `tests/Feature/KeamananHttpTest.php` | Kepala keamanan HTTP pada semua halaman, `no-store` di wilayah panel, penolakan tanpa token CSRF, laju login, dan 404/403 yang tidak membocorkan isi |
| `tests/Feature/LacakPesananTest.php` | Halaman lacak tanpa login: riwayat, detail, pemantauan langsung, dan chat hanya terbuka bagi pemegang nomor yang benar |
| `tests/Feature/CheckoutHargaTerverifikasiTest.php` | Nilai uang tidak pernah dipercaya dari peramban: harga, metode bayar, menu, dan stok diperiksa ulang di peladen |
| `tests/Feature/WebhookPembayaranTest.php` | Tanda tangan HMAC webhook: muatan tanpa tanda tangan, tanda tangan carangan, dan ketiadaan kunci semuanya ditolak |

Dua berkas contoh bawaan kerangka (`ExampleTest`) sengaja dihapus dan diganti
sembilan berkas di atas, karena pemeriksaan "true adalah true" tidak menjaga
apa pun.

### 9.4 Pemeriksaan Sintaks dan Gaya Kode

```bash
# Periksa seluruh berkas PHP aplikasi
find app routes config database tests -name "*.php" -exec php -l {} \;

# Periksa seluruh berkas Blade
find resources/views -name "*.blade.php" -exec php -l {} \;

# Periksa gaya penulisan tanpa mengubah berkas
vendor/bin/pint --test

# Terapkan perbaikan gaya
vendor/bin/pint
```

Pint memakai preset Laravel dan konfigurasinya ada di `pint.json`. Folder
`tests/skrip` sengaja dikecualikan: kedua belas skrip di dalamnya menaruh blok
`use` sesudah kode boot kerangka, dan aturan pemendek nama impor akan memindah
kelas ke blok itu. Karena PHP hanya memberlakukan alias `use` mulai baris ia
ditulis, `$app->make(Kernel::class)` akan berubah menjadi pencarian kelas
`Kernel` yang tidak pernah ada dan seluruh suite langsung mati.

### 9.5 Alat Bantu Lainnya

`php tests/skrip/bangkitkan-seeder.php` menyusun ulang isi
`database/seeders/DataAsliSeeder.php` dari basis data yang sedang dipakai.
Perintah ini dipakai saat data asli perlu diselaraskan kembali. Berkas
hasilnya hanya memuat hash bcrypt, bukan kata sandi teks biasa, dan sama
sekali tidak menyentuh tabel akun owner karena akun itu dibuat terpisah
oleh `AkunOwnerSeeder` berdasarkan isi `.env`.

Nama dan nomor pelanggan disamarkan otomatis pada saat pembacaan basis data
(lihat bagian 5.3), dan nomor yang belum pernah dilihat akan memperoleh
samaran baru, jadi seeder hasil regenerasi tidak pernah membawa identitas
asli. Rantai sidik log audit juga dirangkai ulang oleh seeder, sehingga
`php artisan migrate:fresh --seed` disusul `php artisan audit:periksa`
langsung melaporkan rantai utuh tanpa langkah tambahan.

---

## 10. Dokumentasi

| Dokumen | Berkas | Isi |
|---------|--------|-----|
| Utama | `README.md` | Berkas ini: pemasangan, akun, struktur, route, perintah, pengujian |
| Perubahan dari native | docs/PERUBAHAN-DARI-NATIVE.md | Daftar fitur yang pindah dan yang bertambah, lengkap dengan alamat berkas |
| Panduan demonstrasi | docs/PANDUAN-DEMO.md | Naskah demonstrasi keamanan, dipakai saat mempresentasikan hasil migrasi |
| Laporan uji keamanan | docs/UJI-KEAMANAN.md | Temuan pada versi native, cara menutupnya, dan hasil pengujian |
| SRS | docs/SRS.md | Spesifikasi kebutuhan lengkap |
| ERD | docs/ERD.md | Rancangan basis data terperinci |
| ERD Diagram | docs/diagram/erd-dfc-cirebon.drawio | Diagram hubungan antar tabel |
| Use Case | docs/diagram/usecase-dfc-cirebon.drawio | Interaksi aktor dengan sistem |
| Arsitektur | docs/diagram/arsitektur-laravel.drawio | Susunan lapisan aplikasi |
| Flowchart Pesanan | docs/diagram/flowchart-alur-pesanan.drawio | Alur pemesanan pelanggan |
| Flowchart Stok | docs/diagram/flowchart-request-stok.drawio | Alur permintaan stok |
| Tangkapan Layar | docs/screenshot/README.md | Daftar tangkapan layar aplikasi |

Seluruh berkas diagram dapat dibuka melalui `https://app.diagrams.net`
dengan memilih menu File lalu Open From dan Device.

Tangkapan layar aplikasi tersimpan pada folder `docs/screenshot` dalam format
PNG. Seluruhnya diambil langsung dari aplikasi yang berjalan dengan data asli.
Cara mengambil ulang dijelaskan pada `docs/screenshot/README.md`.

---

## 11. Tangkapan Layar Aplikasi

Seluruh gambar berikut diambil dari aplikasi yang benar-benar berjalan
(`php artisan serve`) dengan basis data `dfc_db` yang sudah berisi data asli
DFC Cirebon. Tidak ada data contoh yang dibuat-buat.

<div align="center">
<img src="docs/screenshot/logo-dfc.jpg" alt="Logo Dexpress Fried Chicken" width="140">
</div>

### 11.1 Halaman Publik

| Beranda | Menu |
| --- | --- |
| ![Beranda](docs/screenshot/01-beranda.png) | ![Menu](docs/screenshot/02-menu.png) |

| Lokasi Outlet | Profil Perusahaan |
| --- | --- |
| ![Lokasi](docs/screenshot/03-lokasi.png) | ![Profil](docs/screenshot/04-profil.png) |

| Kemitraan | Pemesanan |
| --- | --- |
| ![Kemitraan](docs/screenshot/05-kemitraan.png) | ![Pesanan](docs/screenshot/06-pesanan.png) |

| Riwayat Pelacakan | Detail Satu Pesanan |
| --- | --- |
| ![Tracking](docs/screenshot/07-tracking-riwayat.png) | ![Detail Lacak](docs/screenshot/16-tracking-detail.png) |

### 11.2 Halaman Masuk

| Login Gudang | Login Outlet |
| --- | --- |
| ![Login Gudang](docs/screenshot/08-login-gudang.png) | ![Login Outlet](docs/screenshot/09-login-outlet.png) |

| Login Mitra | Login Owner |
| --- | --- |
| ![Login Mitra](docs/screenshot/10-login-mitra.png) | ![Login Owner](docs/screenshot/11-login-owner.png) |

### 11.3 Panel Setelah Masuk

| Panel Gudang Pusat | Panel Outlet |
| --- | --- |
| ![Panel Gudang](docs/screenshot/12-panel-gudang.png) | ![Panel Outlet](docs/screenshot/13-panel-outlet.png) |

| Portal Mitra | Dasbor Owner |
| --- | --- |
| ![Panel Mitra](docs/screenshot/14-panel-mitra.png) | ![Panel Owner](docs/screenshot/15-panel-owner.png) |

---

## 12. Catatan Migrasi dari Native

Aplikasi PHP native tidak dihapus. Di lingkungan kerja kelompok, seluruhnya
disimpan di folder `native/` pada monorepo privat, sejajar dengan folder
`laravel/`, dan tidak ikut dipublikasikan pada repository ini. Keberadaannya
dipertahankan sebagai bahan perbandingan dan rujukan untuk memastikan tidak ada
fitur yang tertinggal.

Perbandingan menyeluruh antara kedua versi, termasuk cara membuktikan setiap
klaim, dijelaskan pada `docs/PERUBAHAN-DARI-NATIVE.md`. Naskah untuk
mendemonstrasikannya di depan penguji ada pada `docs/PANDUAN-DEMO.md`.

### 12.1 Perubahan Struktur Basis Data

| Aspek | Versi Native | Versi Laravel |
|-------|--------------|---------------|
| Struktur stok | Kolom dinamis stok_username | Tabel terpisah stok_outlet |
| Penambahan outlet | Mengubah struktur tabel | Menambah baris data |
| Query stok | Menyusun nama kolom secara dinamis | Penyaringan biasa |
| Keutuhan data | Tidak terjamin | Dijamin batasan unik dan kunci tamu |
| Kolom tak terpakai | Banyak kolom ditulis tapi tidak pernah dibaca | Dibuat berfungsi melalui migrasi |

Rincian lengkap perubahan ini dibahas pada bagian 5 dokumen `docs/ERD.md`.

### 12.2 Perubahan Struktur Kode

| Aspek | Versi Native | Versi Laravel |
|-------|--------------|---------------|
| Pola arsitektur | MVC manual | MVC Laravel |
| Akses basis data | Kelas pembungkus PDO | Eloquent ORM |
| Templat tampilan | include berkas PHP | Blade templating |
| Autentikasi | Sesi langsung | Guard Laravel |
| Penjagaan akses | Pemeriksaan di dalam controller | Middleware |
| Validasi | Pemeriksaan manual | Validasi permintaan bawaan |
| Perlindungan CSRF | Tidak ada | Token CSRF pada setiap form |
| Logika bersama | Tersalin di tiap berkas | Kelas `App\Services` dan `App\Support` |

### 12.3 Penguatan Keamanan yang Tidak Ada di Native

Ringkasnya, versi Laravel menambahkan pengaman berikut. Rincian teknis
beserta alamat berkasnya ada pada `docs/PERUBAHAN-DARI-NATIVE.md`.

1. Injeksi SQL tidak lagi mungkin karena seluruh query memakai Eloquent dan
   pengikatan parameter; usaha percobaan ditolak dan dicatat ke jejak audit.
2. Pesan chat yang tersimpan di basis data tidak lagi dicetak mentah. Perender
   whitelist hanya meloloskan baris baru, huruf tebal, dan gambar bukti
   pembayaran `http(s)`, sehingga skrip yang diselundupkan konsumen tidak bisa
   berjalan di panel pedagang.
3. Token CSRF pada seluruh form pengubah data. Satu-satunya pengecualian
   adalah webhook pembayaran, yang pembuktiannya dipindah ke tanda tangan
   HMAC-SHA512.
4. Pembatasan laju pada login, penggantian kata sandi, pengajuan kemitraan,
   dan halaman publik yang menulis data.
5. Kepala keamanan HTTP pada seluruh respons, disertai penanda privat untuk
   empat wilayah panel agar tidak tersimpan di lintasan peramban.
6. Rantai log audit berhitung sidik jari, sehingga riwayat yang diubah dapat
   terdeteksi.
7. Pembuktian kepemilikan pesanan melalui normalisasi nomor dan perbandingan
   waktu konstan, agar status pesanan milik orang lain tidak bocor.
8. Standar kekuatan kata sandi dan fitur ganti kata sandi di keempat panel,
   disertai penutupan seluruh sesi lama.
9. Ekspor CSV yang menahan injeksi formula serta unggahan gambar yang
   menyaring tipe isi dan ekstensi ganda.
10. Transaksi basis data beserta penguncian baris pada perpindahan stok dan
    perubahan status pembayaran.
11. Penyamaran identitas pelanggan pada data contoh, termasuk berkas bukti
    bayar yang tidak lagi menunjuk ke peladen produksi (bagian 5.3).

### 12.4 Pemetaan Berkas Native ke Laravel

Setiap berkas native memiliki padanan pada versi Laravel.
Verifikasi lengkap telah dilakukan dan tercatat pada dokumen SRS
bagian 8 yang memuat matriks ketertelusuran kebutuhan terhadap
controller dan tampilan.

---

## 13. Lisensi

**Lisensi perangkat lunak ini tertutup dan bukan sumber terbuka.** Kepemilikan
ada pada kelompok penyusun bersama DFC Cirebon sebagai pemilik sistem usaha
dan Universitas Catur Insan Cendekia sebagai institusi yang menaungi
penyusunan tugas akhir ini.

| Pihak | Peran |
|-------|-------|
| Kelompok penyusun (lima mahasiswa) | Pemegang hak cipta atas seluruh kode, rancangan, dan dokumentasi |
| DFC Cirebon (Dexpress Fried Chicken) | Pemilik sistem usaha dan pihak yang berwenang memakai aplikasi secara operasional |
| Universitas Catur Insan Cendekia | Institusi penyelenggara akademik tempat karya ini disusun |

Ketentuan lengkap mengenai hak penggunaan, pembatasan, atribusi, dan
komponen pihak ketiga tercantum pada berkas `LICENSE` yang disertakan
bersama dokumentasi ini. Pada lingkungan kerja kelompok, naskah yang sama
juga berlaku untuk folder `native/` di akar monorepo.

Ringkasan ketentuan:

1. Kode disimpan di ruang publik hanya untuk keperluan penilaian akademik dan
   portofolio kelompok. Keberadaan tersebut tidak mengubah status lisensi
   menjadi sumber terbuka.
2. Memakai, menyalin, memodifikasi, atau menggandakan sebagian maupun seluruh
   isi untuk keperluan lain wajib mendapat izin tertulis dari kelompok
   penyusun.
3. Dilarang menjual, mematenkan, atau mengalihkan karya ini untuk keuntungan
   komersial tanpa izin tertulis.
4. Setiap penggunaan yang diizinkan wajib mencantumkan atribusi kepada
   kelompok penyusun, DFC Cirebon, dan Universitas Catur Insan Cendekia.
5. Pustaka pihak ketiga tetap tunduk pada lisensinya masing-masing, sebagaimana
   dirinci pada penutup berkas `LICENSE`.

### 13.1 Penyusun

| No | Nama | Peran | NIM |
|----|------|-------|-----|
| 1 | Muhammad Arif Triyana | Ketua Kelompok | 20251020011 |
| 2 | Nanda Putra Hartono | Wakil Ketua | 20251020014 |
| 3 | Kharis Destian Maulana | Anggota | 20251020018 |
| 4 | Andra Oktariza Ramadhan | Anggota | 20251020015 |
| 5 | Radhitya Hafif | Anggota | 202510020004 |

| Keterangan | Isi |
|-----------|-----|
| Program Studi | Teknik Informatika |
| Semester | 3 (tiga) |
| Mata Kuliah | Pemrograman Berorientasi Objek |
| Institusi | Universitas Catur Insan Cendekia |
| Tahun | 2026 |

---

## 14. Publikasi ke GitHub

Repository publik hanya memuat hasil migrasi ke Laravel. Versi PHP native
bukan bagian dari tugas semester ini dan masih memakai konfigurasi lingkungan
internal kelompok, jadi folder `native/` tidak ikut diunggah.

Cara menerbitkan ulang dari monorepo: susun komit yang pohonnya adalah isi
folder `laravel/` diletakkan di akar, dengan induk komit terakhir di remote,
sehingga push berjalan *fast-forward* dan riwayat penyusun lain tidak tertimpa.

```bash
# 1. Ambil kondisi remote tanpa mengubah apa pun.
git fetch origin main:refs/tmp/remote-main

# 2. Gerbang rahasia. Ketiga baris ini harus kosong hasilnya.
git ls-tree -r --name-only HEAD:laravel | grep -E "^\.env$|\.sqlite$"
git grep -nE "base64:[A-Za-z0-9+/=]{20,}" HEAD:laravel
git grep -nE "^(APP_KEY|DB_PASSWORD|DFC_OWNER_USERNAME|DFC_OWNER_PASSWORD|DFC_NOTIF_WA_TOKEN)=\S" \
    HEAD:laravel -- .env.example

# 3. Susun komit rilis dari pohon folder laravel/ di atas ujung remote.
POKOK=$(git rev-parse HEAD:laravel)
RILIS=$(git commit-tree "$POKOK" -p "$(git rev-parse refs/tmp/remote-main)" \
        -m "Isi pembaruan versi Laravel")

# 4. Unggah. Branch lokal `main` di monorepo tidak tersentuh.
git push origin "$RILIS:refs/heads/main"
git update-ref -d refs/tmp/remote-main
```

Tiga baris pada langkah 2 hanya membuktikan bahwa tidak ada berkas lingkungan
yang ikut terbawa. Satu pemeriksaan lain memang tidak bisa otomatis: bandingkan
kata sandi demo pada Bagian 5 dengan sistem lama, karena nilai yang dulu dipakai
sebagai contoh demo pernah menjadi kata sandi produksi sungguhan.

Jangan memakai `--force`. Kalau remote sudah bergerak, ulangi langkah 1 supaya
induk komitnya mengikuti.

hafif
