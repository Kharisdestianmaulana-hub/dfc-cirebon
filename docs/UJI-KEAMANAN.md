# Uji Keamanan DFC Cirebon — Native versus Laravel

Dokumen ini adalah laporan pengujian keamanan yang menyertai hasil migrasi
project semester 2 (PHP Native) ke semester 3 (Laravel). Isinya bukan daftar
teori, melainkan hasil eksekusi nyata: setiap serangan dijalankan terhadap
aplikasi yang sebenarnya, dan setiap klaim tentang versi native ditunjuk
baris kodenya langsung.

Naskah uji: [`tests/skrip/uji-keamanan.php`](../tests/skrip/uji-keamanan.php)
Artefak keluaran: [`docs/bukti/uji-keamanan-2026-11-01.txt`](bukti/uji-keamanan-2026-11-01.txt)

---

## 1. Cara menjalankan

```bash
# 1. Pastikan MariaDB berjalan dan basis data dfc_db sudah dimigrasi
php artisan migrate --seed

# 2. Jalankan peladen pengembangan
php artisan serve

# 3. Jalankan uji keamanan (109 pemeriksaan)
php tests/skrip/uji-keamanan.php

# 4. Jalankan uji PHPUnit (69 uji, tidak menyentuh basis data demo)
php artisan test

# 5. Periksa keutuhan jejak audit
php artisan audit:periksa
```

Skrip uji berjalan di dalam kerangka aplikasi (memakai HTTP Kernel yang sama
dengan peladen), jadi status jawaban, isi basis data, dan pesan galat yang
diperiksanya adalah hasil sungguhan, bukan tiruan. Setelah selesai, skrip
selalu menghapus seluruh data uji yang dibuatnya — pemeriksaan terakhir pada
bagian 11 membuktikan tidak ada sisa.

Urutan jalan antar suite sebaiknya tidak paralel. Limiter `dfc-login`
dibatasi per alamat dan per akun, sehingga dua suite yang menembak akun yang
sama pada menit yang sama akan saling menghabiskan kuota.

## 2. Ringkasan hasil

| Suite | Pemeriksaan | Hasil |
| --- | --- | --- |
| `uji-keamanan.php` | 109 | 109 lolos, 0 bermasalah |
| `uji-pembayaran.php` | 75 | 75 lolos, 0 bermasalah |
| `uji-sandi.php` | 35 | 35 lolos, 0 bermasalah |
| `uji-laporan.php` | 24 | 24 lolos, 0 bermasalah |
| `uji_login.php` | 47 | 47 lolos, 0 bermasalah |
| `uji_paritas.php` | 33 | 33 lolos, 0 bermasalah |
| `uji_fungsional.php` | 26 | 26 lolos, 0 bermasalah |
| `uji_chat.php` | 22 | 22 lolos, 0 bermasalah |
| `uji-unggah-gambar.php` | 16 | 16 lolos, 0 bermasalah |
| `uji-hak-akses-mitra.php` | 7 | 7 lolos, 0 bermasalah |
| `uji_asap.php` | 11 | 11 lolos, 0 bermasalah |
| `uji_asap_auth.php` | 8 | 8 lolos, 0 bermasalah |
| `pemeriksa-cakupan.php` | 37 | 37 halaman normal, 0 bermasalah |
| `php artisan test` | 69 | 69 uji lolos, 435 pemeriksaan, 0 gagal |
| `audit:periksa` | — | Rantai utuh: 87 baris bawaan seeder, ditambah seluruh catatan yang lahir saat pengujian |

Baris `php artisan test` adalah uji PHPUnit di `tests/Unit` dan
`tests/Feature`. Bedanya dengan tiga belas skrip di atas: skrip menembak
aplikasi yang sedang berjalan, PHPUnit menggembok aturan di dalam kode supaya
tidak melonggar saat fitur lain ditambah. Keduanya menutup materi yang
sama: sidik rantai audit, penormalan nomor HP, whitelist perender chat,
kebijakan kata sandi, kepala HTTP dan CSRF, kepemilikan pesanan di halaman
lacak, harga yang dihitung ulang di peladen, serta tanda tangan webhook.

Empat suite paling atas adalah yang menjaga materi keamanan bagian 3.
`uji-pembayaran.php` membuktikan tanda tangan webhook dan rekonsiliasi,
`uji-sandi.php` membuktikan perubahan kata sandi keempat panel, dan
`uji-laporan.php` membuktikan ekspor CSV menahan injeksi formula.

## 3. Peta pertahanan

| Kelas serangan | Celah pada native (terbukti dari kode) | Pertahanan pada Laravel | Lokasi kode |
| --- | --- | --- | --- |
| Injeksi SQL | **Bukan celah.** `native/outlet/models/Auth.php:10` dan `native/app/models/Pesanan_model.php:74` sudah memakai placeholder bernama | Eloquent hanya memakai binding parameter, tidak pernah merakit SQL dari teks | seluruh model |
| XSS tersimpan | Fitur chat belum ada di native, jadi tidak ada pembanding | Keluaran Blade `{{ }}` meng-escape otomatis; khusus isi chat dipakai perender whitelist yang menyetel ulang tag dari nol | `ChatPesanan::getPesanAmanAttribute()`, `resources/views/publik/tracking/detail.blade.php`, `resources/views/outlet/pesanan_masuk.blade.php` |
| CSRF | Tidak ada satu pun berkas native yang memuat `_token` (dibuktikan pemindaian seluruh `native/{app,outlet}`) | `VerifyCsrfToken` aktif penuh; tanpa token atau token palsu dijawab 419 | kerangka + `resources/views/**/form` |
| IDOR pesanan outlet | `native/outlet/controller/OrderController.php` mengubah status hanya bermodal `order_id` kiriman; `native/outlet/models/Order.php:8` menyaring dengan `LIKE '%...%'` | Pencocokan `kode_outlet` memakai nilai persis dan pesanan tetangga dijawab 404 | `OutletController.php:111,288,348,382,417` |
| IDOR konsumen | `native/app/controllers/Tracking.php:36` membaca `phone_key` lalu hanya meneruskannya ke tampilan; tidak pernah dibandingkan dengan nomor pemesan | Kunci kepemilikan berisi nomor HP divisarisasi dan dibandingkan memakai `hash_equals` | `TransaksiPesanan::cocokDenganNomor()` di `app/Models/TransaksiPesanan.php:89-109` |
| Pemalsuan harga | `native/app/controllers/Pesanan.php:55` memakai `$_POST['total_final']` apa adanya sebagai total bayar | Harga dan total disusun ulang dari tabel menu; kolom total kiriman peramban tidak lagi dibaca | `PesananController.php:157-178` |
| Nomor pesanan mudah ditebak | `native/app/controllers/Pesanan.php:60` memakai `substr(uniqid(), -4)` | `DFC-<dmy>-<10 karakter acak>` | `PesananController::buatOrderId()` |
| Webshell lewat unggahan | `native/app/controllers/Owner.php:746` menyaring ekstensi dari **nama kiriman peramban**; isi dan ukuran berkas tidak diperiksa | Aturan `image` + `mimes` + `max`, ekstensi diambil dari isi berkas (`guessExtension`), hanya jpg/jpeg/png/webp, nama berkas disusun ulang menjadi 16 karakter acak, folder gambar memakai `.htaccess` `-ExecCGI` | `OwnerController::simpanGambarPublik()`, `public/assets/img/.htaccess` |
| Penembakan kata sandi | Tidak ada pembatas laju di seluruh native; `native/outlet/controller/AuthController.php` hanya mencatat login yang berhasil | Limiter `dfc-login` 5 kali per menit per alamat dan akun, halaman 429 berbahasa Indonesia, peristiwa `Failed` selalu ditulis ke jejak audit | `AppServiceProvider.php:64`, `AppServiceProvider.php:41` |
| Enumerasi akun & sandi teks biasa | `native/app/models/Owner_model.php:11` membandingkan username dan kata sandi dengan teks biasa yang ditulis langsung di dalam kode memakai `===` (kata sandi owner login dikubur di sana) | Jawaban akun asing dan sandi keliru dibuat identik; tidak ada kredensial di berkas konfigurasi; seluruh sandi bcrypt dengan aturan minimal 8 karakter berisi huruf dan angka | `app/Support/AturanSandi.php:29`, `config/dfc.php` |
| Pemalsuan log audit | `native/outlet/models/ActivityLog.php:9` hanya menulis waktu, pelaku, aksi, dan detail tanpa penjaga keutuhan | Tiap baris menyimpan `sidik_jari` SHA-256 atas isinya ditambah `tautan_sebelumnya` milik baris sebelumnya; perintah pemeriksaan mengembalikan daftar baris yang putus | `app/Models/LogAktivitas.php:67-176`, `app/Console/Commands/PeriksaJejakAudit.php` |
| Kepala jawaban | Tidak ada pemanggilan `header()` keamanan pada berkas PHP native mana pun; satu-satunya CSP adalah `<meta>` di `native/outlet/views/outlet.php:7` | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP mode laporan, `no-store` khusus wilayah privat, dan versi PHP dihapus sampai tingkat peladen | `app/Http/Middleware/TambahPenandaKeamanan.php` |
| Injeksi formula pada ekspor | Native tidak menghasilkan berkas CSV, jadi tidak ada pembanding | Setiap sel yang diawali `=`, `+`, `-`, `@`, atau tab diberi awalan petik satu; baris baru dalam sel dihapus lebih dulu supaya satu baris tidak menyamar menjadi dua | `OwnerController::selCsv()` pada `app/Http/Controllers/OwnerController.php` |
| Penggantian kata sandi | Tidak ada jalur ganti sandi sama sekali; akun owner dikubur sebagai teks biasa di kode | Panel ganti sandi di keempat wilayah, standar kekuatan sandi, penutupan sesi sesudahnya, dan limiter `dfc-sandi` lima percobaan per menit per akun | `app/Services/LayananSandi.php`, `app/Http/Controllers/GantiSandiController.php`, `AppServiceProvider` |
| Penyematan skrip pada pesan chat | Fitur chat baru di Laravel, jadi tidak ada pembanding native | Pesan di-escape lebih dulu lalu hanya baris baru, huruf tebal, dan gambar `http(s)` yang dihidupkan kembali; tag dibangun ulang sehingga atribit `onclick` ikut hilang | `ChatPesanan::getPesanAmanAttribute()` pada `app/Models/ChatPesanan.php` |

---

## 4. Demonstrasi manual

Bagian ini dipakai saat presentasi. Posisi yang diambil adalah posisi
penyerang: muatan yang sama dicobakan ke versi native (lewat baris kode) dan
ke versi Laravel (lewat permintaan sungguhan).

### 4.1 Injeksi SQL pada login

Isi kolom kata sandi form login owner dengan salah satu muatan berikut.

```text
sandi' OR '1'='1
admin' OR 1=1 -- -
1' UNION SELECT username, password FROM admin -- -
x'; DROP TABLE transaksi_pesanan; -- -
```

Hasil yang benar: tetap ditolak, tidak ada baris baru yang muncul, dan tabel
`transaksi_pesanan` masih utuh. Muatan dibaca sebagai teks pembanding kata
sandi, bukan sebagai perintah. Native sudah aman pada titik ini — jujur
saja, itu bukan celah yang ditemukan.

### 4.2 XSS tersimpan lewat chat

Tulis pada kolom chat halaman pelacakan:

```html
<script>alert(1)</script>
<img src=x onerror=alert(1)>
'><svg/onload=alert(1)>
```

Hasil yang benar: tidak ada dialog yang muncul, ketiga tulisan tampil persis
sebagai teks, dan di basis data pun tersimpan sebagai teks. Periksa sumber
halaman (Ctrl+U) menunjukkan tag sudah diubah menjadi `&lt;script&gt;`.

### 4.3 Permintaan tanpa token CSRF

```bash
curl -i -X POST http://127.0.0.1:8000/kemitraan/kirim \
  -d "nama=Penyerang&telepon=080000000000&alamat=Jalan Uji"
```

Hasil yang benar: `419 Unknown status` dan tidak ada baris kemitraan baru.
Native tidak punya pertahanan ini sama sekali, sehingga formulirnya bisa
dikirim dari situs lain.

### 4.4 Membajak pesanan outlet tetangga dan pesanan konsumen lain

```bash
# Tanpa kunci kepemilikan, nomor pesanan saja tidak cukup
curl -i "http://127.0.0.1:8000/tracking/detail?id=DFC-011126-ABCDEF0123"
curl -i "http://127.0.0.1:8000/pesanan/struk/DFC-011126-ABCDEF0123"
```

Hasil yang benar: 403/404. Setelah `?phone_key=<nomor HP pemesan>` yang cocok
disertakan, halaman terbuka. Di sisi native, `Tracking.php:36` memang
membaca `phone_key`, tetapi nilai itu hanya diteruskan ke tampilan tanpa
pernah dibandingkan, sehingga siapa pun yang tahu nomor pesanan dapat membaca
nama, alamat, dan isi pesanan orang lain.

Untuk sisi outlet: masuk sebagai satu outlet lalu kirim `order_id` milik
outlet lain ke `POST /outlet/pesanan-masuk/status`. Jawabannya 404 dan status
pesanan tetangga tidak berubah. Native menerima itu tanpa pemeriksaan apa pun.

### 4.5 Memalsukan harga dari peramban

Belanja normal sampai halaman checkout, buka DevTools → Network, ubah isi
`cart_data` (misal `harga` menjadi `1` dan `nama` menu diganti) lalu kirim.

Hasil yang benar: pesanan tetap tersimpan dengan total dari tabel menu, bukan
Rp 1. Muatan liar lain ikut ditolak: menu yang sudah tidak dijual, jumlah 0,
jumlah negatif, jumlah 999999, keranjang bukan JSON, keranjang kosong, dan
nama outlet yang tidak terdaftar. Native menyimpan `$_POST['total_final']`
apa adanya, sehingga total Rp 1 akan benar-benar tertagih.

### 4.6 Menyamar webshell sebagai gambar

Pada form tambah menu di panel owner, unggah berkas-berkas berikut.

| Berkas yang diunggah | Isi | Hasil yang benar |
| --- | --- | --- |
| `cangkang.php` | `<?php print "masuk"; ?>` | ditolak, bukan gambar |
| `gambar.png.php` | `<?php print "masuk"; ?>` | ditolak |
| `cangkang.php8` | `<?= "masuk" ?>` | ditolak |
| `menyamar.png` | `<?php print "masuk"; ?>` | ditolak (isi bukan gambar) |
| `shell.php` | PNG asli 1 piksel | ditolak (nama bukan gambar) |
| `shell.php.png` | PNG asli 1 piksel | diterima, tetapi tersimpan sebagai `xxxxxxxxxxxxxxxx.png` |

Berkas yang diterima dinamai ulang secara acak sehingga tidak pernah ada nama
berantai `.php.` yang tertinggal di folder publik, dan
`public/assets/img/.htaccess` mematikan eksekusi skrip di folder itu. Native
hanya memeriksa ekstensi dari nama yang dikirim peramban.

### 4.7 Penembakan kata sandi

Coba login outlet dengan kata sandi salah enam kali berturut-turut dalam satu
menit.

Hasil yang benar: lima pertama dilayani seperti biasa, keenam dan seterusnya
menjawab 429 dengan halaman berbahasa Indonesia. Setiap penolakan — termasuk
yang berhasil diblokir — muncul di `log_aktivitas` dengan peran, alamat IP,
dan pengguna agen. Native tidak membatasi laju dan tidak mencatat kegagalan.

### 4.8 Membedakan akun ada dan tidak ada

Masuk dengan (a) username yang benar dan kata sandi salah, lalu (b) username
yang tidak pernah ada.

Hasil yang benar: keduanya menghasilkan status, arah lompatan, dan pesan yang
persis sama, sehingga penyerang tidak bisa memakai halaman login sebagai daftar
akun. Native justru menaruh akun owner sebagai teks biasa di dalam kode.

### 4.9 Mengubah isi log audit

```bash
php artisan tinker --execute="
\$baris = App\Models\LogAktivitas::query()->orderBy('id')->skip(3)->first();
\$asli = \$baris->detail;
\$baris->detail = 'Diubah penyerang';
\$baris->save();
"
php artisan audit:periksa
```

Hasil yang benar: `audit:periksa` melaporkan baris yang sidiknya tidak cocok
beserta nomor barisnya. Kembalikan `detail` ke nilai asli dan rantai menjadi
utuh lagi. Tabel `log_aktivitas` native tidak punya penjaga keutuhan, sehingga
perubahan diam-diam tidak bisa dibuktikan — padahal justru itu yang dibutuhkan
dalam forensik digital.

```bash
# Pemulihan
php artisan tinker --execute="
App\Models\LogAktivitas::query()->orderBy('id')->skip(3)->first()->update(['detail' => 'isi asli seperti sebelumnya']);
"
```

### 4.10 Kepala jawaban

```bash
curl -sI http://127.0.0.1:8000/
curl -sI http://127.0.0.1:8000/owner/login
```

Hasil yang benar: `X-Content-Type-Options: nosniff`, `X-Frame-Options:
SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, dan
`Content-Security-Policy-Report-Only` muncul; `X-Powered-By` tidak muncul baik
pada halaman publik, halaman panel, maupun berkas statis. Area privat (owner,
outlet, gudang, mitra) juga dijawab `Cache-Control: no-store` sedangkan
halaman publik tidak.

### 4.11 Menyembunyikan skrip di dalam pesan chat

Pada halaman pelacakan, kirim pesan berisi gambar bukti pembayaran yang
atributnya sengaja dirusak:

```html
<img src='https://contoh.id/bayar.jpg' onclick="alert('ditangkap')">
<script>alert(2)</script>
**tebal** yang sebenarnya <b>tebal</b>
```

Hasil yang benar: dialog tidak muncul sama sekali. Yang tertinggal hanyalah
`<br>`, `<strong>`, dan tag `<img>` yang dibangun ulang tanpa atribut lain,
sehingga `onclick` hilang meski gambar aslinya tetap tampil. Isi `script`
tetap terbaca sebagai teks. Uji perilakunya ada pada bagian 2
`uji-keamanan.php`, bukan sekadar pembacaan kode.

Perhatikan bahwa tampilan chat memakai `{!! ... !!}`, jadi keamanannya
bertumpu pada satu tempat saja: `ChatPesanan::getPesanAmanAttribute()`.
Menambah tempat cetak mentah akan langsung ketahuan oleh uji tersebut.

### 4.12 Menyusupkan formula lewat ekspor CSV

Buat pesanan atas nama konsumen bernama:

```text
=cmd|'/c calc'!
```

lalu buka **Riwayat Penjualan → Unduh CSV** sebagai owner, lalu simpan hasilnya
di Microsoft Excel.

Hasil yang benar: sel tampil sebagai teks, bukan menjalankan kalkulator. Di
dalam berkas mentah baris itu terbaca `"'=cmd|'/c calc'!"`, yaitu diberi
awal petik satu. Uji pada `uji-laporan.php` juga memastikan `CRLF` di tengah
nama tidak mampu menciptakan baris palsu.

### 4.13 Membombardir halaman ganti kata sandi

Masuk sebagai owner lalu kirim formulir ganti sandi dengan kata sandi lama
yang salah tujuh kali dalam satu menit.

```bash
# permintaan mentah tanpa token CSRF juga ditolak
curl -i -X POST http://127.0.0.1:8000/owner/ganti-sandi -d "sandi_lama=asal"
```

Hasil yang benar: lima permintaan pertama dijawab penolakan validasi seperti
biasa, kemudian 429. Kata sandi akun tetap tidak berubah, dan akun lain pada
panel yang sama tetap dapat membuka panelnya — pembatasnya per akun, bukan
per alamat saja. Permintaan tanpa token dijawab 419. Bila penggantian berhasil,
seluruh sesi akun itu ditutup, jadi kuki lama tidak lagi membuka `/owner`;
ini yang dibuktikan bagian 4 `uji-sandi.php`.

---

## 5. Temuan yang muncul selama pengujian dan sudah ditutup

Beberapa perbaikan berikut bukan bagian rencana awal, melainkan hasil langsung
dari menjalankan skrip uji.

1. **`X-Powered-By` masih keluar padahal sudah dihapus dari objek jawaban.**
   Pengujian dalam kerangka menjawab hijau, tetapi pemeriksaan lewat HTTP
   sungguhan (`curl -sI`) memperlihatkan `X-Powered-By: PHP/8.4.12`. Penyebab:
   kepala itu dipasang peladen PHP saat permintaan dibuka, bukan oleh
   framework, sehingga `$respons->headers->remove()` tidak menyentuhnya.
   Sekarang `TambahPenandaKeamanan` juga memanggil `header_remove()`, dan
   skrip uji memeriksanya dua kali: di dalam kerangka dan pada peladen
   sungguhan.
2. **Pesan galat unggahan masih berbahasa Inggris.** Aturan `image`, `mimes`,
   dan `max` memakai pesan bawaan kerangka. Ditambahkan `OwnerController::pesanGambar()`
   supaya pesan foto menu dan QRIS konsisten berbahasa Indonesia.
3. **Nama berkas unggahan tidak selalu diganti.** Nama kiriman peramban dengan
   akhiran gambar tetap dapat mengandung rantai (`shell.php.png`). Penamaan
   sekarang selalu `<16 karakter acak>.<ekstensi dari isi>` sehingga bagian
   `.php.` hilang.
4. **Muatan uji bagian 6 sempat ditolak karena kolom lain**, bukan karena
   pemeriksaan berkas, sehingga kesimpulannya menyesatkan. Muatan uji
   dilengkapi `kategori` dan `pemilik_menu` yang sah agar penolakan benar-benar
   berasal dari unggahan.
5. **Sisa data uji dari percobaan yang terputus** membuat hitungan bagian 2
   salah. Sekarang skrip membersihkan muatannya sendiri sebelum perulangan berjalan.

---

## 6. Batas pengujian dan catatan jujur

- **Native tidak jelek di semua titik.** Injeksi SQL sudah ditangani
  prepared statement sejak versi native, dan itu diakui apa adanya di bagian 1
  laporan ini. Yang benar-benar hilang di native adalah CSRF, pembatas laju,
  pemeriksaan kepemilikan, integritas audit, dan penanganan unggahan berbasis isi.
- **Fitur chat tidak punya pembanding native** karena fiturnya memang baru di
  Laravel. Bagiannya diuji apa adanya tanpa klaim "memperbaiki native".
- **CSP masih mode `Report-Only`.** Warisan native masih menuliskan skrip dan
  gaya inline di templat, sehingga penegakan penuh akan mematikan halaman.
  Kepala ditegakkan setelah seluruh templat bersih; selama itu pelanggarannya
  dikumpulkan lewat laporan.
- **Pembatas laju dipilih lima percobaan per menit** untuk kebutuhan demo.
  Angka ini ada di satu tempat (`AppServiceProvider`) dan dapat dinaikkan
  untuk produksi tanpa menyentuh controller.
- **Kredensial asli tidak ditulis di dokumen ini.** native memang menyimpan
  akun owner sebagai teks biasa di `app/models/Owner_model.php`, dan itu
  dibuktikan lewat pola perbandingan, bukan dengan menyalin kata sandinya.
- **Identitas pelanggan pada data contoh sudah disamarkan.** Seeder yang dipakai
  untuk pengujian ini berasal dari basis data produksi, maka nama pemesan
  diubah menjadi `Tamu 01` dan seterusnya, nomor HP menjadi nomor fiktif, dan
  tautan berkas bukti bayar di percakapan tidak lagi menunjuk ke peladen
  produksi. Jumlah baris, harga, status, dan waktunya utuh, jadi hasil
  pengujian tidak berubah. Rinciannya ada pada README bagian 5.3.
- **Rantai audit dapat dibuktikan dari nol.** Seeder merangkai sidik barisnya
  sendiri, sehingga `php artisan migrate:fresh --seed` disusul
  `php artisan audit:periksa` langsung melaporkan rantai utuh pada basis data
  baru, tanpa perlu memakai sistem lebih dahulu.
- **Lingkupnya aplikasi lokal.** Pengujian berjalan pada `php artisan serve`
  di lingkungan pengembangan. Penempatan di Apache/nginx tetap memerlukan
  pemeriksaan ulang kepala jawaban dan aturan folder, karena `.htaccess` hanya
  berlaku di Apache.
- **Bukan pengganti penetration test bersertifikat.** Skrip ini menutup kelas
  serangan OWASP yang relevan dengan fitur aplikasi, bukan seluruh permukaan
  serangan (jaringan, sistem operasi, ketergantungan pihak ketiga).

## 7. Lampiran

- Keluaran lengkap tertanggal: [`docs/bukti/uji-keamanan-2026-11-01.txt`](bukti/uji-keamanan-2026-11-01.txt)
- Naskah uji: [`tests/skrip/uji-keamanan.php`](../tests/skrip/uji-keamanan.php)
- Perantara kepala keamanan: [`app/Http/Middleware/TambahPenandaKeamanan.php`](../app/Http/Middleware/TambahPenandaKeamanan.php)
- Rantai audit: [`app/Models/LogAktivitas.php`](../app/Models/LogAktivitas.php) dan [`app/Console/Commands/PeriksaJejakAudit.php`](../app/Console/Commands/PeriksaJejakAudit.php)

