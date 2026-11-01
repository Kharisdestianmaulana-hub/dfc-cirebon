<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Jadwal rutin
|--------------------------------------------------------------------------|
| Jalankan satu kali: php artisan schedule:work (pengembangan) atau
| * * * * * php artisan schedule:run (peladen sungguhan).
*/

// Rekap penjualan dikirim ke pedagang setelah jam tutup toko.
Schedule::command('notifikasi:bot')->dailyAt('21:00')->withoutOverlapping();

// Pagi hari pemilik diberi tahu bila ada uang yang tidak cocok dengan catatan.
Schedule::command('pembayaran:rekonsiliasi')->dailyAt('07:00')->withoutOverlapping();

// Keutuhan rantai log audit diperiksa harian agar perubahan lama tetap terbaca.
Schedule::command('audit:periksa')->weekly()->sundays()->at('07:15')->withoutOverlapping();
