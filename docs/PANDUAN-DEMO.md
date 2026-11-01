# Panduan Demonstrasi Keamanan dan Fitur

Dokumen ini adalah naskah presentasi. Isinya disusun untuk dibacakan sambil
berpindah layar, dengan urutan yang sengaja dibangun seperti sebuah
investigasi: **buktikan dulu celahnya ada, baru tunjukan penutupnya.**

Audiensnya adalah penguji yang menilai dari sisi forensik digital, jadi setiap
bagian selalu diakhiri dengan bukti yang bisa diperiksa, bukan sekadar klaim.

## Persiapan

Sebelum tampil, jalankan keempat hal ini dan biarkan tetap terbuka.

```bash
# 1. Basis data bersih berisi data asli
php artisan migrate:fresh --seed

# 2. Aplikasi berjalan
php artisan serve

# 3. Dua sesi MariaDB atau phpMyAdmin, untuk memperlihatkan isi tabel
#    sebelum dan sesudah percobaan

# 4. Satu terminal kosong untuk curl
```

Sediakan juga tiga jendela peramban: satu untuk konsumen (tanpa login), satu
untuk panel outlet, dan satu untuk panel owner. Gunakan jendela penyamaran
agar kuki tiap peran tidak bercampur.

| Yang dibuka | Alamat | Keterangan |
|-------------|--------|-----------|
| Halaman pelacakan | `http://127.0.0.1:8000/tracking/riwayat` | Sisi konsumen |
| Panel outlet | `http://127.0.0.1:8000/outlet/login` | Masuk sebagai `sutawinangun` |
| Panel owner | `http://127.0.0.1:8000/owner/login` | Akun dan sandi ada pada `.env` setempat |

Kata sandi demonstrasi sengaja dibuat mudah diingat dan tercantum pada
`laravel/README.md` bagian 5. Kata sandi owner tidak ditulis di dokumentasi
mana pun, termasuk di naskah ini.

## Aturan Bermain

Bila ada satu bagian saja yang gagal di depan penguji, jangan melanjutkan ke
bagian berikutnya dengan alasan lisan. Lebih baik akui, catat, dan perlihatkan
bahwa kegagalan itu justru ketahuan oleh skrip uji. Kejujuran seperti inilah
yang membedakan laporan forensik dari klaim pemasaran, dan itu sudah menjadi
sikap dokumen [`UJI-KEAMANAN.md`](UJI-KEAMANAN.md).

---

## Bagian 1: Pembuka Dua Menit

Sampaikan tiga hal ini sebelum menyentuh keyboard.

1. Proyek ini adalah migrasi, bukan tulis ulang. Semua yang ada di semester 2
   sudah dipindahkan, dan pemindahannya terbukti lewat 33 pemeriksaan paritas
   dan 37 halaman yang dirender ulang memakai sesi tiap peran.
2. Sebagian celah **sudah** ditangani dengan benar di native, dan itu diakui.
   Yang dikejar di sini adalah celah yang memang belum tertutup.
3. Setiap perbaikan dilengkapi skrip uji yang menyerang aplikasinya sendiri
   dan tetap menghapus jejaknya sesudah selesai.

Lalu buka [`PERUBAHAN-DARI-NATIVE.md`](PERUBAHAN-DARI-NATIVE.md) dan tunjukkan
tabel Ringkasan Angka. Biarkan angka 394 pemeriksaan itu berbicara lebih dulu.

---

## Bagian 2: Enam Serangan yang Ditahan

Setiap serangan di bawah ini dijalankan sungguhan, di depan penguji. Muatan
yang sama sudah ada pada naskah uji, jadi demonstrasi ini adalah pengulangan
manual dari apa yang sudah terbukti otomatis.

### 2.1 Memalsukan Total Bayar dari Peramban

**Cerita:** konsumen membeli beberapa potong ayam, lalu berniat membayar Rp 1.

1. Belanja normal sampai halaman checkout.
2. Buka DevTools → Network, atau gunakan curl dengan menyalin body permintaan.
3. Ubah isi `cart_data`: harga menjadi `1`, atau ganti `nama` menu.
4. Kirim.

**Yang harus terjadi:** pesanan tersimpan dengan total dari tabel menu, bukan
Rp 1. Buka `transaksi_pesanan` di basis data dan tunjukkan baris
`total_bayar`-nya.

**Kunci pembuktian:** tunjukkan `native/app/controllers/Pesanan.php:55` yang
memakai `$_POST['total_final']` apa adanya, lalu bandingkan dengan
`PesananController@prosesCheckout` yang menyusun ulang harga dari tabel `menu`.

**Bonus, bila waktu cukup:** kirim keranjang berisi menu yang sudah dihapus,
jumlah 0, jumlah negatif, jumlah 999999, keranjang kosong, dan nama outlet yang
tidak terdaftar. Semuanya ditolak.

### 2.2 Membajak Pesanan Outlet Tetangga

**Cerita:** karyawan satu outlet mencoba mengubah status pesanan milik outlet
lain.

1. Masuk sebagai `sutawinangun` dan catat satu `order_id` milik outlet lain
   dari tabel `transaksi_pesanan`.
2. Kirim `POST /outlet/pesanan-masuk/status` dengan `order_id` itu.
3. Perbarui daftar pesanan outlet lain tersebut.

**Yang harus terjadi:** dijawab 404 dan status pesanan tetangga tidak berubah.

**Kunci pembuktian:** `native/outlet/models/Order.php:21` memperbarui status
hanya bermodal `order_id`, tanpa syarat pemilik. Versi Laravel mencocokkan
`kode_outlet` lebih dahulu, dan memakai pencocokan persis, bukan `LIKE` seperti
`native/outlet/models/Order.php:8`.

### 2.3 Membuka Pesanan Milik Orang Lain Lewat Pelacakan

**Cerita:** seseorang tahu nomor pesanan orang lain dan ingin membaca namanya,
nomor hp-nya, dan isi pesanannya.

```bash
curl -i "http://127.0.0.1:8000/tracking/detail?id=<nomor_pesanan_asli>"
curl -i "http://127.0.0.1:8000/pesanan/struk/<nomor_pesanan_asli>"
```

**Yang harus terjadi:** ditolak. Baru setelah `?phone_key=<nomor hp pemesan>`
yang cocok disertakan, halaman terbuka.

**Kunci pembuktian:** `native/app/controllers/Tracking.php:36` memang membaca
`phone_key`, tetapi nilai itu hanya diteruskan ke tampilan dan tidak pernah
dibandingkan dengan nomor pemesan. Penutupnya ada pada
`TransaksiPesanan::cocokDenganNomor()` yang menormalkan nomor lalu memakai
`hash_equals`, sehingga tebakannya tidak bisa memakai perbedaan waktu tanggap.

**Sampaikan juga:** native memberi nomor pesanan dari `substr(uniqid(), -4)`
sehingga ruang tebakan kecil; versi Laravel memakai
`DFC-<ddmmyy>-<10 karakter acak>`.

### 2.4 Menyamar Webshell Sebagai Gambar

Siapkan enam berkas di folder sementara, lalu unggah satu per satu pada form
tambah menu di panel owner.

| Berkas | Isi | Yang harus terjadi |
| --- | --- | --- |
| `cangkang.php` | skrip PHP sederhana | ditolak, bukan gambar |
| `gambar.png.php` | skrip PHP dengan nama berantai | ditolak |
| `cangkang.php8` | skrip PHP dengan akhiran angka | ditolak |
| `menyamar.png` | nama gambar, isinya skrip | ditolak, isi diperiksa |
| `shell.php` | gambar PNG asli | ditolak, nama bukan gambar |
| `shell.png` | gambar PNG asli | diterima, lalu disimpan dengan nama acak |

**Yang harus ditunjukkan setelah itu:** isi folder
`public/assets/img/owner`. Nama berkas yang diterima sudah berubah menjadi
rangkaian acak, sehingga tidak ada nama berantai yang tertinggal. Tutup dengan
membuka `public/assets/img/.htaccess` yang mematikan eksekusi skrip di folder
gambar.

**Kunci pembuktian:** `native/app/controllers/Owner.php:746` menyaring
ekstensi dari nama kiriman peramban saja; isi dan ukuran berkas tidak diperiksa.

### 2.5 Menembak Kata Sandi dan Membedakan Akun

Dua adegan pendek yang selalu berhasil memancing pertanyaan.

**Adegan pertama — penembakan.** Masuk ke panel outlet dengan kata sandi salah
enam kali berturut-turut.

```text
lima pertama : ditolak seperti biasa
keenam       : halaman 429 berbahasa Indonesia
```

Buka `log_aktivitas` dan tunjukkan bahwa setiap kegagalan tercatat lengkap
dengan peran, alamat IP, dan pengguna agen. Native tidak membatasi laju apa
pun dan tidak mencatat kegagalan sama sekali.

**Adegan kedua — enumerasi.** Masuk dengan (a) username benar dan sandi salah,
lalu (b) username yang tidak pernah ada. Tunjukkan jawaban, arah lompatan, dan
pesannya persis sama, sehingga halaman login tidak bisa dipakai sebagai daftar
akun.

**Adegan penutup — sandi teks biasa.** Buka
`native/app/models/Owner_model.php` baris 11 dan katakan bahwa kredensial
owner semester 2 ditulis apa adanya di dalam kode. Tanpa perlu membacakan
kata sandinya, baris `===` itu sudah cukup menjadi bukti. Lalu tunjukkan bahwa
pada versi Laravel tabel `akun_owner` hanya berisi bcrypt, dan nama akun dibaca
dari `.env` yang tidak ikut diunggah.

### 2.6 Mengubah Log Audit Diam-diam

Ini adegan paling kuat untuk audiens forensik, dan sebaiknya dijalankan
terakhir.

```bash
# 1. Tunjukkan rantai sedang utuh
php artisan audit:periksa

# 2. Ubah satu baris di tengah rantai, lewat tinker
php artisan tinker --execute="
\$baris = App\Models\LogAktivitas::query()->orderBy('id')->skip(3)->first();
\$asli = \$baris->detail;
\$baris->detail = 'Diubah penyerang';
\$baris->save();
echo 'sidik lama: ' . \$baris->sidik_jari . "\n";
"

# 3. Periksa lagi
php artisan audit:periksa
```

**Yang harus terjadi:** pemeriksaan melaporkan baris yang putus beserta nomor
barisnya, meski yang diubah hanya satu kata di satu baris dari ratusan baris.

**Sampaikan:** inilah bedanya catatan biasa dan bukti. `native/outlet/models/ActivityLog.php:9`
hanya menulis waktu, pelaku, aksi, dan detail tanpa penjaga keutuhan, sehingga
perubahan diam-diam tidak dapat dibuktikan.

**Jangan lupa pulihkan:**

```bash
php artisan tinker --execute="
App\Models\LogAktivitas::query()->orderBy('id')->skip(3)->first()->update(['detail' => \$asli]);
"
php artisan audit:periksa
```

---

## Bagian 3: Fitur yang Tidak Pernah Ada di Native

Setelah serangan, pindah ke sisi usaha. Urutan ini dipilih supaya penguji tidak
mengira fitur barunya sekadar hiasan.

### 3.1 Pembayaran

1. Buat pesanan baru sebagai konsumen dan sampai ke halaman QRIS.
2. Tunjukkan bahwa gambar QRIS yang muncul adalah milik **outlet yang benar-benar
   dipesani**, lalu ubah ke outlet lain dan bandingkan gambarnya.
3. Bila outlet belum memasang kode QRIS-nya, tunjukkan peringatan yang
   menganjurkan bayar di kasir — dan jelaskan mengapa menampilkan gambar asing
   lebih berbahaya daripada tidak menampilkan apa pun.
4. Tekan **Saya Sudah Bayar**. Buka panel outlet, tunjukkan klaim itu datang
   bersama nomor pesanan, lalu setujui atau tolak.
5. Buka `transaksi_pembayaran` dan tunjukkan muatan notifikasi disimpan apa
   adanya untuk keperluan sengketa.
6. Sebutkan bahwa kanal Midtrans aktif begitu kunci diisi, dan bahwa webhook-nya
   menolak muatan bertanda tangan salah — bagian 3 dan 4 `uji-pembayaran.php`
   membuktikannya 75 kali.

### 3.2 Rekonsiliasi dan Notifikasi

```bash
php artisan pembayaran:rekonsiliasi
php artisan notifikasi:bot 2026-11-01
php artisan schedule:list
```

Buka `notifikasi_keluar` dan tunjukkan bahwa pesan tersimpan lengkap dengan
tautan deep-link WhatsApp. Jelaskan bahwa mode `none` dipilih supaya demo tidak
mengirim pesan sungguhan ke nomor pedagang mana pun.

### 3.3 Pemantauan Langsung

1. Buka panel outlet dan biarkan jendela itu terlihat.
2. Dari jendela konsumen, buat satu pesanan baru.
3. Dalam beberapa detik, tombol merah muncul di kanan bawah panel outlet tanpa
   halaman pernah memuat ulang.

Tekan kontrasnya: native memakai muat ulang penuh, dan panel lama bahkan
menimpa isi halaman setiap tiga detik.

### 3.4 Analitik dan Ekspor

1. Buka `/owner/riwayat-penjualan` dan mainkan pil rentang cepat.
2. Tunjukkan grafik penjualan per hari, peta jam sibuk, dan rincian per outlet.
3. Coba kirim tanggal yang tidak masuk akal, dan tunjukkan aplikasinya menolak
   tanpa membocorkan isi basis data.
4. Tekan **Unduh CSV**, buka hasilnya di Excel, dan ceritakan perlakuan
   formula.

### 3.5 Ganti Kata Sandi

1. Masuk ke panel outlet dan buka bagian **Ganti Kata Sandi**.
2. Salah masukan sandi lama — ditolak, dan hash di basis data tetap sama.
3. Coba sandi baru yang pendek, tanpa angka, atau sama dengan yang lama —
   ketiganya ditolak.
4. Ganti dengan benar, dan tunjukkan sesi langsung tertutup serta peramban
   terpental ke halaman login.
5. Masuk lagi dengan sandi baru, dan tunjukkan sandi lama sudah tidak berlaku.

Bila ditanya mengapa pembatasnya tidak menumpuk dengan limiter login,
jawab: `dfc-sandi` memakai kunci alamat dan identitas akun, jadi mengunci satu
akun tidak ikut mengunci outlet lain yang sedang bekerja.

---

## Bagian 4: Penutup

Tutup dengan empat angka ini, dan buktikan semuanya dengan satu perintah.

| Angka | Artinya |
|-------|---------|
| 394 | Pemeriksaan otomatis pada sepuluh suite utama |
| 109 | Di antaranya khusus menyerang sisi keamanan |
| 0 | Permasalahan yang tersisa |
| 87 | Baris log audit yang sidiknya cocok tepat setelah `migrate:fresh --seed` |

```bash
php artisan audit:periksa
```

Angka 87 adalah jumlah baris bawaan seeder. Setiap pemakaian dan setiap skrip
uji menambah baris baru di ujung rantai, jadi bilangan yang muncul di layar
boleh lebih besar asalkan tetap dilaporkan **utuh**.

Lalu sebutkan tiga hal yang **belum** selesai, karena menyembunyikannya justru
akan mengurangi nilai laporan di mata penguji forensik.

1. **CSP masih mode laporan.** Warisan native masih menulis skrip dan gaya
   inline di dalam templat, sehingga penegakan penuh akan mematikan halaman.
   Kepalanya sudah dipasang; penegakan menunggu templatnya bersih.
2. **Status pembatalan dan pengembalian dana belum memulihkan stok.** Kanal
   pembayaran sudah siap, tetapi alur stok untuk pesanan dibatalkan belum
   dirampungkan.
3. **Pembatas laju dipilih lima percobaan per menit** untuk kebutuhan demo.
   Angkanya ada di satu tempat pada `AppServiceProvider` dan dapat dinaikkan
   untuk produksi tanpa menyentuh controller.

Akhiri dengan alamat berkas yang paling sering ditanya:

- Laporan keamanan lengkap: `docs/UJI-KEAMANAN.md`
- Daftar perubahan dan buktinya: `docs/PERUBAHAN-DARI-NATIVE.md`
- Naskah yang baru saja diperagakan: berkas ini
- Semua alat buktinya: `tests/skrip/`
