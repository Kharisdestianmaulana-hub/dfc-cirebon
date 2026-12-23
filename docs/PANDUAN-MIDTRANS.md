# Panduan Konfigurasi dan Pengujian Midtrans

Panduan ini menjelaskan cara mengaktifkan, mengonfigurasi, dan menguji gerbang
pembayaran **Midtrans Snap** pada aplikasi DFC Cirebon menggunakan Laravel
HTTP Client (`Illuminate\Support\Facades\Http`) tanpa package eksternal baru.

> **Keamanan:** Jangan pernah menuliskan atau meng-commit `MIDTRANS_SERVER_KEY`
> maupun file `.env` ke GitHub.

---

## 1. Mendapatkan Sandbox Server Key & Client Key

1. Daftar atau masuk ke [Midtrans Dashboard](https://dashboard.sandbox.midtrans.com/).
2. Pastikan mode di pojok kiri atas berada pada **Sandbox**.
3. Buka menu **Settings → Access Keys**.
4. Salin dua nilai berikut:
   - **Client Key** (dipakai Snap JS di browser).
   - **Server Key** (rahasia, hanya dipakai backend dan verifikasi webhook).

---

## 2. Mengisi File `.env`

Salin `.env.example` menjadi `.env` (jika belum ada), lalu isi bagian berikut:

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxxxxxx
MIDTRANS_IS_SANDBOX=true
```

Untuk **Production**, ganti kunci dengan kunci dari dashboard Production dan ubah:

```env
MIDTRANS_IS_SANDBOX=false
```

> Variabel `MIDTRANS_WEBHOOK_KEY` tidak lagi diwajibkan karena spesifikasi
> resmi Midtrans menghitung tanda tangan webhook memakai `MIDTRANS_SERVER_KEY`.

Setelah mengubah `.env`, bersihkan cache konfigurasi bila perlu:

```bash
php artisan config:clear
```

---

## 3. Mengatur Notification URL (Webhook)

Di dashboard Midtrans:

1. Buka **Settings → Configuration**.
2. Pada kolom **Payment Notification URL**, isi alamat publik server Anda:
   ```text
   https://domain-anda.com/webhook/pembayaran
   ```
3. Untuk pengujian lokal di komputer sendiri, gunakan tunnel seperti ngrok atau
   Cloudflare Tunnel, lalu isi URL tunnel + `/webhook/pembayaran`.

---

## 4. Menjalankan Aplikasi

```bash
composer install
php artisan migrate
php artisan serve
```

> Pastikan database MariaDB/MySQL `dfc_db` sudah berjalan sebelum menjalankan
> `php artisan migrate`.

Setelah `MIDTRANS_SERVER_KEY` dan `MIDTRANS_CLIENT_KEY` terisi:
- Pilihan **Bayar Online (Midtrans)** otomatis muncul pada halaman checkout.
- Pilihan **Tunai (Cash)** dan **QRIS** manual tetap tersedia dan berjalan
  seperti semula.
- Konsumen yang menutup popup pembayaran dapat menekan **Bayar Sekarang**
  kembali dari halaman pelacakan pesanan tanpa membuat transaksi ganda di
  Midtrans (Snap Token disimpan pada `transaksi_pembayaran`).

---

## 5. Pengujian Pembayaran di Sandbox

1. Pilih menu di `/pesanan`, lanjut ke `/pesanan/checkout`.
2. Pilih metode **Bayar Online (Midtrans)** lalu tekan **PESAN SEKARANG**.
3. Di halaman pembayaran Midtrans (`/pesanan/midtrans/{orderId}`), tekan
   **Bayar Sekarang** untuk membuka popup Snap.
4. Gunakan simulator resmi Midtrans Sandbox:
   https://simulator.sandbox.midtrans.com/
   untuk mensimulasikan pembayaran QRIS, Virtual Account (BCA/BRI/Mandiri/BNI),
   GoPay, ShopeePay, atau Kartu Kredit sesuai metode yang aktif pada akun Anda.

---

## 6. Pengujian Webhook & Rumus Signature Resmi

Rumus tanda tangan resmi Midtrans yang diverifikasi oleh
`LayananPembayaran::terimaWebhook()`:

```text
SHA512(order_id + status_code + gross_amount + MIDTRANS_SERVER_KEY)
```

Pemeriksaan otomatis yang tersedia:

```bash
php artisan test --filter=WebhookPembayaranTest
php artisan audit:periksa
```

Pengujian mencakup:
- Penolakan webhook tanpa tanda tangan atau tanda tangan palsu.
- Penolakan webhook bila `gross_amount` tidak sesuai tagihan pesanan.
- Pemetaan status `settlement`, `capture` (beserta `fraud_status`: `accept`,
  `challenge`, `deny`), `pending`, `expire`, `cancel`, `deny`, `refund`.
- Idempotency: notifikasi duplikat diabaikan dan status `Lunas` tidak diturunkan
  kembali oleh notifikasi lama yang datang terlambat.
