# Panduan untuk agen dan pengembang

Proyek ini adalah hasil migrasi sistem manajemen DFC Cirebon dari PHP native
(semester 2) ke Laravel 13 (semester 3). Seluruh kode, komentar, dan
dokumentasi ditulis dalam bahasa Indonesia.

## Menjalankan aplikasi

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Basis data MariaDB/MySQL `dfc_db` harus sudah ada, dan `.env` perlu diisi
paling sedikit `DB_USERNAME`, `DB_PASSWORD`, serta `DFC_OWNER_USERNAME`.
Perintah `php artisan migrate --force` tidak dipakai pada lingkungan ini.

## Aturan penulisan kode

1. Nama variabel, fungsi, metode, kelas, kolom, route, dan berkas memakai
   bahasa Indonesia penuh (`$dataValid`, `cocokDenganNomor()`,
   `TambahPenandaKeamanan.php`).
2. Komentar seperlunya: hanya menjelaskan alasan yang tidak terlihat dari
   kodenya sendiri, bukan mengulang apa yang baris itu lakukan.
3. Pesan galat dan pesan validasi yang sampai ke pengguna wajib berbahasa
   Indonesia.
4. Query selalu lewat Eloquent atau pengikatan parameter. Tidak ada SQL yang
   dirakit dari teks kiriman pengguna.
5. Nilai uang, harga, dan total tidak pernah dipercaya dari peramban; disusun
   ulang dari tabel menu pada sisi peladen.
6. Setiap aksi tulis pada wilayah panel memerlukan token CSRF dan pemeriksaan
   kepemilikan data, bukan hanya pemeriksaan sudah login.
7. Gaya mekanis dijaga `vendor/bin/pint` dengan preset Laravel; `pint --test`
   wajib bersih sebelum perubahan dikirim. Berkas `pint.json` mengecualikan
   `tests/skrip` karena kedua belas skrip itu menaruh blok `use` sesudah kode
   boot kerangka. Aturan pemendek nama impor milik Pint akan memindahkan kelas
   ke blok tersebut, sementara PHP hanya memberlakukan alias `use` mulai baris
   ia ditulis, sehingga `$app->make(Kernel::class)` berubah menjadi pencarian
   kelas `Kernel` yang tidak pernah ada.

## Hal yang tidak boleh rusak

- Rantai sidik `log_aktivitas`: setiap baris menyimpan `sidik_jari` dan
  `tautan_sebelumnya`. Setelah perubahan apa pun, `php artisan audit:periksa`
  harus tetap melaporkan rantai utuh.
- Kepala keamanan HTTP pada seluruh respons, termasuk penghapusan
  `X-Powered-By` sampai tingkat peladen.
- Isi chat dirender lewat whitelist `ChatPesanan::getPesanAmanAttribute()`,
  bukan dicetak mentah maupun di-escape ganda.
- Data contoh pada `database/seeders/DataAsliSeeder.php` sudah disamarkan
  identitas pelanggannya. Jangan pernah menyalin nama atau nomor HP asli ke
  berkas apa pun yang ikut diunggah.

## Pengujian

Skrip pengujian berjalan terhadap basis data sungguhan, bukan tiruan, dan
selalu membersihkan muatnya sendiri.

```bash
for f in tests/skrip/uji_paritas.php tests/skrip/uji_login.php \
         tests/skrip/uji_fungsional.php tests/skrip/uji_chat.php \
         tests/skrip/uji-keamanan.php tests/skrip/uji-pembayaran.php \
         tests/skrip/uji-laporan.php tests/skrip/uji-sandi.php \
         tests/skrip/uji-unggah-gambar.php tests/skrip/uji-hak-akses-mitra.php; do
    php "$f" | tail -3
done

php tests/skrip/pemeriksa-cakupan.php
php artisan test
```

Jalankan satu per satu, bukan serentak: pembatas laju dihitung per alamat dan
per akun, jadi dua suite yang menembak akun yang sama akan saling
menghabiskan kuota. Bila perlu, `php artisan cache:clear` mengosongkan catatan
launya.

## Dokumentasi

| Berkas | Isi |
|--------|-----|
| `README.md` | Pemasangan, akun bawaan, struktur, peta route, perintah, pengujian |
| `docs/PERUBAHAN-DARI-NATIVE.md` | Daftar fitur pindah dan fitur baru beserta bukti baris kode native |
| `docs/UJI-KEAMANAN.md` | Hasil pengujian keamanan dan batas-batasnya |
| `docs/PANDUAN-DEMO.md` | Naskah demonstrasi serangan dan pembuktiannya |
| `docs/SRS.md` dan `docs/ERD.md` | Spesifikasi kebutuhan dan rancangan basis data |
