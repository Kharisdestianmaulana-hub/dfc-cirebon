# Perubahan dari PHP Native ke Laravel

Dokumen ini menjawab dua pertanyaan yang berbeda, dan memisahkan keduanya
dengan sengaja.

1. **Apakah semua isi versi native sudah pindah?** Jawabannya ada pada
   Bagian A, dan sifatnya verifikasi: satu baris untuk setiap halaman native.
2. **Apa saja yang bertambah?** Jawabannya ada pada Bagian B (keamanan) dan
   Bagian C (fitur baru), dan sifatnya pengembangan.

Setiap klaim di bawah ini menyebut berkas aslinya. Cara membuktikan sendiri
dijelaskan pada Bagian F, dan naskah untuk memperagakannya di depan penguji
ada pada [`PANDUAN-DEMO.md`](PANDUAN-DEMO.md). Laporan pengujian keamanannya
sendiri dipisahkan ke [`UJI-KEAMANAN.md`](UJI-KEAMANAN.md).

---

## Daftar Isi

- [A. Isi Native yang Pindah Utuh](#a-isi-native-yang-pindah-utuh)
- [B. Keamanan: Celah Native dan Penutupnya](#b-keamanan-celah-native-dan-penutupnya)
- [C. Fitur yang Tidak Ada di Native](#c-fitur-yang-tidak-ada-di-native)
- [D. Perubahan Skema Basis Data](#d-perubahan-skema-basis-data)
- [E. Yang Sengaja Tidak Diubah](#e-yang-sengaja-tidak-diubah)
- [F. Cara Membuktikan Sendiri](#f-cara-membuktikan-sendiri)

---

## Ringkasan Angka

| Ukuran | Versi Native | Versi Laravel |
|--------|--------------|---------------|
| Berkas PHP | 100 | 117 pada `app`, `config`, `routes`, `database`, `tests` |
| Titik masuk | 9 controller di `app/controllers` ditambah folder `outlet/` dan `mitra/` yang berdiri sendiri | 13 controller dalam satu kerangka |
| Alamat (route) | Berkas fisik per halaman | 88 route bernama |
| Tabel basis data | 20 tabel, tanpa batasan kunci tamu | 27 tabel (20 aplikasi, 7 teknis) dengan batasan dan indeks |
| Tampilan | 100 berkas bercampur logika | 48 berkas Blade terpisah per wilayah |
| Autentikasi | Penanda sesi ditulis langsung di tiap berkas | 4 guard Eloquent terpisah |
| Penjagaan akses | Pemeriksaan `if` di dalam controller | 4 middleware wilayah + 1 middleware penanda keamanan |
| Pembatasan laju | Tidak ada | 4 limiter bernama |
| Log audit | Tabel tanpa penjaga keutuhan | Rantai sidik jari SHA-256 yang dapat diperiksa |
| Pengujian | Tidak ada skrip | 13 skrip, 394 pemeriksaan otomatis |

---

## A. Isi Native yang Pindah Utuh

Verifikasi dilakukan dua arah: setiap halaman native ditagih padanannya di
sini, dan setiap route Laravel dibuktikan tampil pada
`tests/skrip/uji_paritas.php` (33 pemeriksaan) serta
`tests/skrip/pemeriksa-cakupan.php` (37 halaman dirender memakai sesi peran
masing-masing).

### A.1 Wilayah Publik

| Halaman Native | Berkas Asal | Padanan Laravel |
|----------------|-------------|-----------------|
| Beranda | `native/app/controllers/Home.php` | `HomeController` + `resources/views/publik/home.blade.php` |
| Daftar menu | `native/app/controllers/Menu.php` | `MenuController` + `publik/menu.blade.php` |
| Lokasi dan peta | `native/app/controllers/Lokasi.php` | `LokasiController` + `publik/lokasi.blade.php` |
| Profil perusahaan | `native/app/controllers/Profil.php` | `ProfilController` + `publik/profil.blade.php` |
| Kemitraan dan formulir pengajuan | `native/app/controllers/Kemitraan.php` | `KemitraanController` + `publik/kemitraan.blade.php` |
| Katalog pemesanan | `native/app/controllers/Pesanan.php` | `PesananController@index` + `publik/pesanan/index.blade.php` |
| Formulir pemesan | `native/app/controllers/Pesanan.php` | `PesananController@checkout` + `publik/pesanan/checkout.blade.php` |
| Penyimpanan pesanan | `native/app/controllers/Pesanan.php` | `PesananController@prosesCheckout` |
| Halaman QRIS | `native/app/controllers/Pesanan.php` | `PesananController@qris` + `publik/pesanan/qris.blade.php` |
| Struk | `native/app/controllers/Pesanan.php` | `PesananController@struk` + `publik/pesanan/struk.blade.php` |
| Pelacakan riwayat | `native/app/controllers/Tracking.php` | `TrackingController@riwayat` + `publik/tracking/riwayat.blade.php` |
| Rincian pesanan | `native/app/controllers/Tracking.php` | `TrackingController@detail` + `publik/tracking/detail.blade.php` |

### A.2 Panel Gudang

| Fungsi Native | Berkas Asal | Padanan Laravel |
|---------------|-------------|-----------------|
| Masuk dan keluar | `native/app/controllers/Gudang.php` | `GudangController@login`, `@prosesLogin`, guard `gudang` |
| Kondisi stok | `native/app/controllers/Gudang.php` | `GudangController@index` + `gudang/index.blade.php` |
| Perubahan stok | `native/app/controllers/Gudang.php` | `GudangController@update` |
| Riwayat stok | `native/app/controllers/Gudang.php` | `GudangController@riwayat` + `gudang/riwayat.blade.php` |

### A.3 Panel Outlet

| Fungsi Native | Berkas Asal | Padanan Laravel |
|---------------|-------------|-----------------|
| Masuk, keluar | `native/outlet/admin-login.php`, `logout.php` | `OutletController` + guard `outlet` |
| Dasbor | `native/outlet/index.php` | `OutletController@index` + `outlet/index.blade.php` |
| Catatan penjualan | `native/outlet/` | `OutletController@penjualan` |
| Stok menu | `native/outlet/admin-stok.php` | `OutletController@stok` |
| Status buka tutup | `native/outlet/` | `OutletController@status` |
| Pesanan masuk | `native/outlet/pesanan-masuk.php` | `OutletController@pesananMasuk` + `outlet/pesanan_masuk.blade.php` |
| Laporan harian | `native/outlet/laporan.php` | `OutletController@laporan`, `@simpanLaporan` |
| Pengajuan stok | `native/outlet/` | `OutletController@requestStok` |
| Riwayat pengajuan | `native/outlet/get-history-request.php` | `OutletController@riwayatRequest` + `outlet/riwayat_request.blade.php` |

### A.4 Portal Mitra

| Fungsi Native | Berkas Asal | Padanan Laravel |
|---------------|-------------|-----------------|
| Masuk, keluar | `native/mitra/login.php`, `logout.php` | `MitraController` + guard `mitra` |
| Pantau stok gudang | `native/mitra/index.php` | `MitraController@index` + `mitra/index.blade.php` |
| Titik akhir data stok | `native/mitra/cek-stok.php` | `MitraController@cekStok` |

### A.5 Panel Owner

| Fungsi Native | Berkas Asal | Padanan Laravel |
|---------------|-------------|-----------------|
| Masuk dan keluar | `native/app/models/Owner_model.php` | `OwnerController` + guard `owner` |
| Dasbor | `native/app/controllers/Owner.php` | `OwnerController@dashboard` |
| Kelola menu dan gambarnya | `native/app/controllers/Owner.php` | `OwnerController@menuIndex`, `@menuForm`, `@menuSimpan`, `@menuHapus` |
| Kelola lokasi dan QRIS | `native/app/controllers/Owner.php` | `OwnerController@lokasiIndex`, `@lokasiForm`, `@lokasiSimpan`, `@lokasiHapus` |
| Akun karyawan outlet | `native/app/controllers/Owner.php` | `OwnerController@outletKaryawan` |
| Stok gudang pusat | `native/app/controllers/Owner.php` | `OwnerController@stokGudang` |
| Pengaturan kredensial gudang | `native/app/controllers/Owner.php` | `OwnerController@aturGudang` |
| Persetujuan permintaan stok | `native/app/controllers/Owner.php` | `OwnerController@requestStok`, `@approveRequestStok`, `@tolakRequestStok` |
| Laporan gabungan | `native/app/controllers/Owner.php` | `OwnerController@laporanFull` |
| Riwayat penjualan | `native/app/controllers/Owner.php` | `OwnerController@riwayatPenjualan` |
| Log aktivitas | `native/outlet/models/ActivityLog.php` | `OwnerController@logAktivitas` |
| Profil perusahaan | `native/app/controllers/Profil.php` | `OwnerController@profil`, `@simpanProfil` |
| Pengajuan kemitraan | `native/app/controllers/Kemitraan.php` | `OwnerController@kemitraan`, `@setujui`, `@tolak`, `@hapus` |
| Akun mitra | `native/mitra/` | `OwnerController@akunMitra`, `@tambahAkunMitra`, `@hapusAkunMitra` |

### A.6 Fitur Native yang Matinya Baru Disadari Saat Migrasi

Sebagian kolom dan tabel sudah ada di basis data native tetapi tidak pernah
dibaca siapa pun. Pada versi Laravel, semuanya diaktifkan.

| Aset Warisan | Kondisi di Native | Kondisi di Laravel |
|--------------|-------------------|--------------------|
| Tabel `chat_pesanan` | Ada di skema, tidak ada layar pemakainya | Dua arah: konsumen mengirim lewat `/tracking/chat`, outlet membalas lewat `/outlet/pesanan-masuk/chat` |
| Kolom `qris_image` pada `lokasi` | Diisi manual lewat basis data | Diunggah owner dan dipakai halaman QRIS konsumen |
| Kolom `is_read` pada `chat_pesanan` | Tidak pernah dibaca | Menjadi lencana jumlah pesan belum terbaca dan penanda naik-turun status |
| Tabel `penjualan_harian` | Ditulis, hampir tidak dibaca | Menjadi dasar rekap, grafik, dan ekspor CSV |

### A.7 Cacat Porting yang Baru Terlihat Saat Verifikasi Akhir

Ketiga cacat di bawah ini tidak muncul di laporan galat mana pun sehingga
hanya bisa tertangkap oleh pemeriksaan visual halaman demi halaman. Seluruhnya
sudah diperbaiki dan datanya ikut diperiksa ulang sampai ke berkas di cakram.

| Cacat | Gejala di Layar | Penyebab dan Perbaikan |
|-------|-----------------|------------------------|
| Jalur gambar stok outlet salah | Semua kartu menu di `/outlet` tampil sebagai kotak kosong | `resources/views/outlet/index.blade.php` merakit URL sendiri dan lupa segmen `owner/`; kini memakai accessor `Menu::url_gambar` yang sama dengan halaman publik |
| Penanda langsung di portal mitra menggantung | Tulisan "Menghubungkan..." bertahan sepuluh detik penuh | `updateStok()` hanya dipanggil lewat `setInterval`; kini ditarik sekali saat halaman dibuka, lalu diulang tiap siklus |
| Formulir ganti sandi menumpang di kartu stok | Panel sandi tercetak di dalam kartu tabel gudang dan memotong garis bawah tabel | `@include('partials.ganti-sandi')` dipindah keluar dari elemen `card` pada `resources/views/gudang/index.blade.php` |

Pemeriksaan lanjutannya bersifat menyeluruh, bukan hanya pada tiga gejala di
atas: setiap jalur `asset()` yang ditulis apa adanya di berkas Blade dan setiap
nilai `menu.gambar` serta `lokasi.qris_image` di basis data dicocokkan dengan
berkas sungguhan di folder `public/`. Hasilnya tidak ada lagi referensi gambar
yang menggantung.

---

## B. Keamanan: Celah Native dan Penutupnya

Tabel berikut memuat celah yang **terbukti dari baris kode native**, bukan
dugaan. Kolom terakhir menunjukkan di mana penutupnya bisa diperiksa.
Keseluruhan temuan, hasil eksekusi, dan batas pengujian dijelaskan terpisah
pada [`UJI-KEAMANAN.md`](UJI-KEAMANAN.md).

| Kelas Serangan | Bukti pada Native | Penutup pada Laravel |
|----------------|------------------|---------------------|
| Injeksi SQL | **Bukan celah.** `native/outlet/models/Auth.php:10` dan `native/app/models/Pesanan_model.php:74` sudah memakai placeholder bernama | Eloquent dan binding parameter di seluruh lapisan; percobaan injeksi dijawab dan dicatat |
| CSRF | Tidak ada satu pun berkas native memuat `_token` | `VerifyCsrfToken` penuh; tanpanya dijawab 419 |
| Pembajakan pesanan outlet lain | `native/outlet/models/Order.php:21` memperbarui status hanya bermodal `order_id`, tanpa syarat pemilik | Pencocokan `kode_outlet` persis; pesanan tetangga dijawab 404 |
| Pembajakan pesanan konsumen lain | `native/app/controllers/Tracking.php:36` membaca `phone_key` tetapi hanya meneruskannya ke tampilan, tidak pernah dibandingkan | `TransaksiPesanan::cocokDenganNomor()` menormalkan nomor lalu memakai `hash_equals` |
| Pemalsuan harga dari peramban | `native/app/controllers/Pesanan.php:55` memakai `$_POST['total_final']` apa adanya | Total disusun ulang dari tabel menu; nilai kiriman peramban diabaikan |
| Nomor pesanan mudah ditebak | `native/app/controllers/Pesanan.php:60` memakai `substr(uniqid(), -4)` | `DFC-<ddmmyy>-<10 karakter acak>` |
| Webshell lewat unggahan | `native/app/controllers/Owner.php:746` menyaring ekstensi dari nama kiriman peramban | Aturan `image` + `mimes` + `max`, ekstensi dari isi berkas, penamaan ulang acak, `.htaccess` `-ExecCGI` |
| Penembakan kata sandi | Tidak ada pembatas laju di seluruh native | Limiter `dfc-login` lima per menit per alamat dan akun |
| Kredensial teks biasa di dalam kode | `native/app/models/Owner_model.php:11` membandingkan nama akun dan kata sandi owner dengan teks biasa yang ditulis langsung memakai `===` | Akun owner dipindah ke tabel `akun_owner` dengan bcrypt; nama dan kata sandi dibaca dari `.env` dan tidak pernah masuk dokumentasi |
| Enumerasi akun | Pesan login membedakan akun tidak dikenal dan sandi salah | Kedua jawaban dibuat identik |
| Data pribadi ikut tersebar | Ekspor basis data warisan native memuat nama dan nomor HP pelanggan asli; berkas `.sql` itu tidak ikut diunggah, tetapi seeder hasil olahannya pernah memuatnya juga | `DataAsliSeeder.php` menyamar nama pelanggan menjadi `Tamu 01` dan seterusnya, mengganti nomor HP dengan nomor fiktif, serta mengarahkan tautan bukti bayar ke gambar contoh milik sendiri (rinci pada README bagian 5.3) |
| Log audit mudah diubah diam-diam | `native/outlet/models/ActivityLog.php:9` menulis tanpa penjaga keutuhan | `sidik_jari` SHA-256 dan `tautan_sebelumnya` per baris; `php artisan audit:periksa` melaporkan baris yang putus |
| Tanpa kepala keamanan HTTP | Tidak ada pemanggilan `header()` keamanan; satu-satunya CSP adalah `<meta>` di `native/outlet/views/outlet.php:7` | `TambahPenandaKeamanan` pada seluruh respons, `no-store` khusus wilayah privat, `X-Powered-By` dihapus sampai tingkat peladen |
| Injeksi formula ekspor CSV | Native tidak menghasilkan CSV, jadi tidak ada pembanding | `OwnerController::selCsv()` memberi awalan petik pada sel yang diawali `=`, `+`, `-`, `@`, atau tab |
| XSS pada isi chat | Fitur chat belum ada di native | `ChatPesanan::getPesanAmanAttribute()` meng-escape lebih dulu lalu menghidupkan kembali hanya baris baru, huruf tebal, dan gambar `http(s)` |

### B.1 Perlindungan yang Menghancurkan Fitur Kalau Tidak Hati-Hati

Dua penutupan berikut perlu dicatat karena cara kerjanya tidak intuitif, dan
justru itu yang membuatnya layak didemokan.

**Perender whitelist chat.** Halaman chat harus bisa menampilkan gambar bukti
pembayaran, jadi ia tidak bisa memakai `{{ }}` biasa. Solusi naif — membuang
semua tag — akan menghapus gambar yang sah. `getPesanAmanAttribute()` karena
itu meng-escape seluruh isi lebih dahulu, lalu menghidupkan kembali tiga
bentuk saja. Tag `<img>` disusun ulang dari nol sehingga atribut seperti
`onclick` tidak ikut pulih, dan `src` hanya diterima bila diawali `http` atau
`https` sehingga `javascript:` tidak pernah menjadi tag hidup.

**Pengecualian CSRF pada webhook.** Gerbang pembayaran tidak mungkin memegang
token sesi aplikasi ini, jadi satu rute dikecualikan dari CSRF. Pengecualian
itu tidak berarti tidak ada penjaga: pembuktinya dipindah ke tanda tangan
HMAC-SHA512 pada `LayananPembayaran::terimaWebhook()`, dan muatan yang
tanda tangannya tidak cocok ditolak lalu dicatat ke jejak audit.

---

## C. Fitur yang Tidak Ada di Native

Kesepuluh butir berikut sama sekali tidak terdapat pada versi semester 2.
Idenya berasal dari kebutuhan operasional usaha waralaba, bukan dari
pemindahan kode.

### C.1 Pembayaran Dua Kanal

- **Manual.** Halaman QRIS menampilkan kode QRIS outlet yang benar-benar
  dipesani, diambil dari kolom `lokasi.qris_image`. Bila outlet belum
  memasang kodenya, halaman menampilkan peringatan yang menganjurkan bayar di
  kasir alih-alih memindai gambar asing. Konsumen menekan **Saya Sudah Bayar**
  untuk mengirim klaim; karyawan outlet atau owner yang menyetujuinya.
- **Gerbang.** Bila `MIDTRANS_SERVER_KEY` diisi, pesanan dibuat melalui
  Midtrans Snap dan statusnya ditentukan oleh webhook bertanda tangan.
  Bila kunci kosong, kanal manual yang bekerja, sehingga aplikasi tetap dapat
  didemokan tanpa akun dagang.
- Setiap usaha pembayaran tercatat pada `transaksi_pembayaran` berikut muatan
  notifikasi apa adanya, supaya sengketa dapat diperiksa ulang.

### C.2 Rekonsiliasi Uang

`php artisan pembayaran:rekonsiliasi` membandingkan status internal dengan
catatan gerbang dan menemukan pembayaran yang tidak pernah selesai. Perintah
ini berjalan terjadwal setiap 07:00 sehingga pemilik diberi tahu sebelum
membuka tutup toko.

### C.3 Pemberitahuan ke Pedagang

Pesanan baru dan rekap penjualan harian dikirim ke nomor WhatsApp outlet.
Mode `none` menyimpan pesan ke `notifikasi_keluar` beserta tautan
deep-link yang siap dibuka; mode `wa` benar-benar mengirim melalui gerbang
yang diatur lewat `.env`. Karena itu alurnya dapat didemokan tanpa mengirim
pesan sungguhan ke nomor asli.

### C.4 Pemantauan Langsung

`/outlet/pesanan-masuk` dan halaman pelacakan tidak lagi memuat ulang halaman
secara penuh. Keduanya memeriksa titik akhir ringan setiap
`DFC_REALTIME_DETIK` detik (bawaan 10) dan memunculkan tombol merah di kanan
bawah bila ada pesanan atau pesan yang belum terbaca. Panel outlet juga tidak
lagi menimpa isi halaman setiap tiga detik seperti kebiasaan lama.

### C.5 Analitik Penjualan Owner

`/owner/riwayat-penjualan` naik tingkat dari tabel angka menjadi halaman
analitik: pil rentang cepat (hari, minggu, bulan) atau rentang tanggal
tersendiri yang tervalidasi, empat kartu ringkasan, grafik penjualan per hari,
peta jam sibuk 24 jam, rincian per status dan per outlet, serta paginasi.
Rentang yang terbalik dibetulkan diam-diam, dan tanggal asing ditolak tanpa
membocorkan isi basis data.

### C.6 Ekspor CSV

Satu tombol pada halaman analitik menghasilkan berkas CSV ber-BOM UTF-8
sehingga Excel Indonesia membacanya benar. Setiap sel disaring dari injeksi
formula, dan setiap unduhan dicatat ke log audit lengkap dengan periode dan
jumlah pesanan yang diambil.

### C.7 Ganti Kata Sandi di Keempat Panel

Versi native tidak memiliki jalur ganti sandi sama sekali; satu-satunya akun
owner bahkan dikubur di dalam kode. Versi Laravel menambahkan panel
**Ganti Kata Sandi** di keempat wilayah dengan:

- pembuktian kata sandi lama memakai `Hash::check`;
- penolakan sandi baru yang sama dengan lama atau tidak memenuhi standar;
- konfirmasi ulang;
- pembatas laju `dfc-sandi` lima percobaan per menit **per akun**, sehingga
  mengunci satu akun tidak ikut mengunci seluruh panel;
- penutupan seluruh sesi akun sesudah berhasil, lewat `invalidate` dan
  `regenerateToken`.

### C.8 Nomor WhatsApp Outlet

Kolom `nomor_wa` pada `admin` kini dapat diatur owner dari panel karyawan
outlet, dengan validasi bentuk nomor, dan dipakai tautan pesan cepat konsumen.

### C.9 Halaman Galat Berbahasa Indonesia

Empat halaman galat (`404`, `419`, `429`, `500`) berbagi satu kerangka.
Versi native menyerahkan keadaan ini ke pesan kesalahan peladen.

### C.10 Rangkaian Alat Penguji

Tiga belas skrip di `tests/skrip` menjalankan 394 pemeriksaan terhadap basis
data berisi data asli, masing-masing membersihkan datanya sendiri dan menutup
diri dengan membuktikan rantai audit masih utuh. Versi native tidak membawa
skrip uji sama sekali.

---

## D. Perubahan Skema Basis Data

Perubahan rinci beserta tabel lengkapnya ada pada `docs/ERD.md` bagian 5.
Yang paling penting untuk diketahui:

| Perubahan | Alasan |
|-----------|--------|
| Kolom dinamis `stok_<username>` dipecah menjadi tabel `stok_outlet` | Menambah outlet tidak lagi mengubah struktur tabel, dan query tidak lagi menyusun nama kolom dari teks |
| Kolom `detail_pesanan` disimpan sebagai JSON | Rincian pesanan tidak lagi membutuhkan tabel terpisah yang sulit ditelusuri |
| Tiga tabel baru: `akun_owner`, `transaksi_pembayaran`, `notifikasi_keluar` | Memisahkan akun pemilik, jejak pembayaran, dan kotak keluar pemberitahuan dari tabel pesanan |
| Kunci tamu dan batasan unik dipasang | Keutuhan data tidak lagi bergantung pada kedisiplinan pemrogram |
| `password` pada `akun_owner` diperbesar menjadi `VARCHAR(255)` | Muat penuh hash bcrypt; native menyimpan hash pendek atau teks biasa |
| Kolom `ip_masuk_terakhir` `VARCHAR(45)` | Cukup untuk IPv6, sehingga catatan masuk tetap berguna |
| `LogAktivitas` menambah `sidik_jari`, `tautan_sebelumnya`, `peran` | Rantai riwayat dapat dibuktikan keutuhannya, syarat yang tidak dimiliki native |

---

## E. Yang Sengaja Tidak Diubah

Beberapa keputusan dipertahankan supaya perbedaan antara kedua versi tetap
dapat dibandingkan, dan supaya klaim dokumen ini jujur.

1. **Nama tabel dan kolom tidak diubah menjadi lebih cantik.** `admin` untuk
   karyawan outlet, `no_hp`, dan `waktu_pesan` tetap seperti warisannya,
   sehingga basis data hasil ekspor native masih dapat dipakai ulang tanpa
   penyesuaian.
2. **Pustaka antarmuka memakai CDN, sama seperti native.** Bootstrap 5,
   Font Awesome, Chart.js, Leaflet, SweetAlert2, dan Phosphor dimuat dari
   jaringan sehingga tidak ada perubahan tampilan yang mengaburkan hasil
   migrasi. Konsekuensinya CSP belum dapat ditegakkan penuh; kepala dipasang
   dalam mode laporan lebih dahulu.
3. **Tata letak dan warna tiap wilayah tidak didesain ulang.** Perbaikan
   difokuskan pada keamanan dan fungsi, sehingga perbedaan yang terlihat saat
   demonstrasi berasal dari penambahan fitur, bukan dari ganti kulit.
4. **Injeksi SQL diakui bukan celah native.** Prepared statement sudah dipakai
   sejak semester 2, dan laporan ini tidak mengklaim memperbaikinya.
5. **Data demo memakai kata sandi yang mudah diingat.** Ini pilihan untuk
   keperluan kuliah dan demonstrasi, dan wajib diganti sebelum aplikasi
   dipakai sungguhan. Karena itu pula fitur ganti kata sandi ditambahkan.

---

## F. Cara Membuktikan Sendiri

Setiap klaim di dokumen ini dapat diperiksa tanpa memercayai teksnya.

| Klaim | Perintah atau berkas pembukti |
|-------|-------------------------------|
| Semua halaman native sudah punya padanan | `php tests/skrip/uji_paritas.php` lalu `php tests/skrip/pemeriksa-cakupan.php` |
| CSRF benar-benar ditegakkan | `curl -i -X POST http://127.0.0.1:8000/kemitraan/kirim -d "nama=Uji"` menghasilkan 419 |
| Pesan chat tidak dapat menjalankan skrip | Bagian 2 `php tests/skrip/uji-keamanan.php` |
| Ekspor CSV menahan injeksi formula | Bagian 2 `php tests/skrip/uji-laporan.php` |
| Ganti sandi mengunci sesi lama dan membatasi laju | Bagian 4 dan 6 `php tests/skrip/uji-sandi.php` |
| Webhook menolak tanda tangan palsu | Bagian 3 dan 4 `php tests/skrip/uji-pembayaran.php` |
| Rantai audit masih utuh sesudah semua penyerangan | `php artisan audit:periksa` |
| Kredensial owner tidak ada di dokumentasi | `grep -rn` nama akun dan kata sandi pemilik pada berkas `*.md`, `*.php`, `*.cjs`, `*.drawio` |
| Data pelanggan di seeder sudah disamarkan | `grep -n "nama_pemesan" database/seeders/DataAsliSeeder.php` hanya menampilkan `Tamu NN`, dan `grep -rn "dfc-cirebon.my.id" .` tidak menemukan satu pun alamat peladen lama |
| Celah native memang ada | Buka baris yang disebut pada tabel Bagian B di folder `native/` |
