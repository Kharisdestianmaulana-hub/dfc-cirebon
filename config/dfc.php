<?php

// =====================================================================
// Konfigurasi khusus aplikasi DFC Cirebon.
// Memusatkan nilai yang pada sistem native tersebar sebagai konstanta.
// =====================================================================

return [

    // -----------------------------------------------------------------
    // Nomor WhatsApp admin pusat untuk tautan pesan cepat konsumen
    // dan halaman pelacakan pesanan. Nomor ini memang ditampilkan ke
    // publik, tetapi dipindah ke .env agar satu berkas konfigurasi bisa
    // dipakai untuk beberapa lingkungan tanpa mengubah kode.
    // -----------------------------------------------------------------
    'wa_admin' => env('DFC_WA_ADMIN', ''),

    // -----------------------------------------------------------------
    // Batas stok dianggap kritis, dipakai pada badge dashboard owner.
    // -----------------------------------------------------------------
    'batas_stok_kritis' => 10,

    // -----------------------------------------------------------------
    // Ukuran maksimal unggahan gambar menu dalam kilobyte.
    // -----------------------------------------------------------------
    'maks_gambar_kb' => 4096,

    // -----------------------------------------------------------------
    // Gerbang pembayaran Midtrans. Dibiarkan kosong berarti kanal manual
    // (QRIS outlet plus verifikasi karyawan) yang dipakai. Kunci hanya
    // dibaca dari .env dan tidak pernah ditulis ke berkas repository.
    // -----------------------------------------------------------------
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'verification_key' => env('MIDTRANS_WEBHOOK_KEY', ''),
        'sandbox' => filter_var(env('MIDTRANS_IS_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
    ],

    // -----------------------------------------------------------------
    // Kanal pemberitahuan pesanan baru ke pedagang. mode=none hanya
    // menulis ke tabel notifikasi_keluar sehingga alurnya tetap bisa
    // didemokan tanpa mengirim pesan sungguhan.
    // -----------------------------------------------------------------
    'notifikasi' => [
        'mode' => env('DFC_NOTIF_MODE', 'none'),
        'wa_gateway' => [
            'url' => env('DFC_NOTIF_WA_URL', ''),
            'token' => env('DFC_NOTIF_WA_TOKEN', ''),
        ],
    ],

    // -----------------------------------------------------------------
    // Selang waktu pengambilan data terbaru pada panel yang menampilkan
    // pesanan berjalan. Nilai ini dibaca halaman realtime.
    // -----------------------------------------------------------------
    'jeda_realtime_detik' => (int) env('DFC_REALTIME_DETIK', 10),
];
