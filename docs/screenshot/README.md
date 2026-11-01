# Dokumentasi Tangkapan Layar

<div align="center">
<img src="logo-dfc.jpg" alt="Logo Dexpress Fried Chicken" width="150">
</div>

Folder ini memuat tangkapan layar resmi aplikasi **DFC Cirebon** versi Laravel
beserta logo perusahaan.

Seluruh tangkapan layar diambil dari aplikasi yang benar-benar berjalan
(`php artisan serve` pada `http://127.0.0.1:8000`) dengan basis data MySQL
`dfc_db` yang sudah diisi **data asli DFC Cirebon** melalui `DataAsliSeeder`.
Tidak ada data contoh yang dibuat-buat.

## Berkas Logo

| Berkas | Keterangan |
| --- | --- |
| `logo-dfc.jpg` | Logo Dexpress Fried Chicken (ayam dengan spanduk CHICKEN) |

## Halaman Publik dan Halaman Login

| Berkas | Halaman | Keterangan |
| --- | --- | --- |
| `01-beranda.png` | Beranda | Halaman utama aplikasi |
| `02-menu.png` | Menu | Daftar menu makanan dan minuman |
| `03-lokasi.png` | Lokasi | Peta dan daftar outlet |
| `04-profil.png` | Profil | Profil perusahaan DFC Cirebon |
| `05-kemitraan.png` | Kemitraan | Informasi kerja sama mitra |
| `06-pesanan.png` | Pesanan | Formulir pemesanan konsumen |
| `08-login-gudang.png` | Login Gudang | Halaman masuk admin gudang pusat |
| `09-login-outlet.png` | Login Outlet | Halaman masuk admin outlet |
| `10-login-mitra.png` | Login Mitra | Halaman masuk akun mitra |
| `11-login-owner.png` | Login Owner | Halaman masuk pemilik |

## Halaman Pelacakan Pesanan

Kedua halaman ini ikut diambil oleh skrip DevTools Protocol, bukan oleh skrip
perintah, karena isinya baru muncul setelah pramuat halaman publik selesai.

| Berkas | Halaman | Keterangan |
| --- | --- | --- |
| `07-tracking-riwayat.png` | Riwayat pesanan | Daftar pesanan milik satu nomor pengenal |
| `16-tracking-detail.png` | Detail pesanan | Galur status, tombol chat, dan percakapan dengan outlet |

Nomor `081200000001` dan kode `DFC-240726-E958` keduanya diambil dari data
asli yang sudah disamarkan `DataAsliSeeder`, sehingga potret riwayat dan
potret detail bercerita tentang pesanan yang sama.

## Halaman Panel Setelah Login

| Berkas | Panel | Akun Uji | Keterangan |
| --- | --- | --- | --- |
| `12-panel-gudang.png` | Panel Gudang | `Gudang` | Manajemen stok barang pusat |
| `13-panel-outlet.png` | Panel Outlet | `sutawinangun` | Panel kendali outlet, stok menu, dan ganti sandi |
| `14-panel-mitra.png` | Panel Mitra | `kharis` | Pemantauan stok gudang pusat untuk mitra |
| `15-panel-owner.png` | Panel Owner | dari `DFC_OWNER_USERNAME` | Dasbor ringkasan bisnis pemilik |

## Cara Mengambil Ulang Tangkapan Layar

### Halaman publik dan halaman login

```bash
bash docs/screenshot/ambil-screenshot.sh
```

Skrip menuliskan hasilnya langsung ke folder ini, jadi tidak perlu menyalin
berkas secara manual.

### Halaman panel setelah login

Skrip ini menjalankan alur login sungguhan lewat Chrome DevTools Protocol,
sehingga halaman panel dapat dibuka tanpa campur tangan manual. Skrip yang
sama juga mengambil dua halaman pelacakan pada daftar di atas.

Kata sandi tidak ditulis di dalam berkas skrip. Kredensial panel owner
diirimkan lewat variabel lingkungan saat skrip dipanggil:

```bash
DFC_OWNER_USERNAME=nama_akun_owner DFC_OWNER_PASSWORD=kata_sandi \
  node docs/screenshot/ambil-panel-login.cjs
```

Kata sandi outlet, gudang, dan mitra sudah menjadi bawaan skrip karena
ketiganya memang nilai pengujian. Jika variabel lingkungan owner tidak
diisi, skrip tidak berhenti; ia hanya melewati `15-panel-owner.png`
dan mencetak alasan pelewatannya.

Prasyarat:

1. Server Laravel berjalan pada `http://127.0.0.1:8000`.
2. Basis data `dfc_db` sudah dimigrasi dan diisi data asli.
3. Google Chrome terpasang pada `C:\Program Files\Google\Chrome\Application\chrome.exe`.
4. Komputer terhubung ke internet. Ikon antarmuka dimuat dari CDN pihak ketiga
   (Phosphor, Font Awesome, Bootstrap), jadi tanpa internet sebagian tombol
   tertangkap sebagai lingkaran kosong sementara aplikasinya sendiri tetap
   berjalan normal.

## Catatan Keamanan

Akun pada tabel di atas memakai kata sandi hasil pengaturan ulang untuk
keperluan pengembangan dan pengujian, bukan kata sandi produksi. Kredensial
wajib diganti sebelum aplikasi dipakai di lingkungan sungguhan. Daftar lengkap
akun dan kata sandinya tercantum pada bagian 5 berkas `laravel/README.md`.
Nama akun dan kata sandi owner sengaja tidak dicetak di dokumentasi mana pun
karena keduanya dibaca dari variabel lingkungan `DFC_OWNER_USERNAME` dan
`DFC_OWNER_PASSWORD` pada berkas `.env`, yang tidak ikut diunggah.
