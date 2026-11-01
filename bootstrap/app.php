<?php

use App\Http\Middleware\JagaAdminGudang;
use App\Http\Middleware\JagaAdminOutlet;
use App\Http\Middleware\JagaMitra;
use App\Http\Middleware\JagaOwner;
use App\Http\Middleware\TambahPenandaKeamanan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Daftar alias middleware kustom untuk penjagaan tiap area.
        $middleware->alias([
            'jaga.outlet' => JagaAdminOutlet::class,
            'jaga.gudang' => JagaAdminGudang::class,
            'jaga.mitra' => JagaMitra::class,
            'jaga.owner' => JagaOwner::class,
        ]);

        // Penanda keamanan HTTP dipasang pada seluruh respons, termasuk
        // respons galat. Tidak ada pengecualian CSRF untuk rute panel atau
        // rute konsumen: skrip pengujian mengirim token CSRF asli supaya
        // perlindungan tetap terbukti jalan.
        //
        // Satu-satunya pengecualian adalah webhook gerbang pembayaran. Pihak
        // ketiga tidak mungkin memegang token sesi aplikasi ini, jadi
        // pembenihannya dipindah ke tanda tangan HMAC-SHA512 pada
        // LayananPembayaran::terimaWebhook. Muatan tanpa tanda tangan yang
        // cocok ditolak dan dicatat ke jejak audit.
        $middleware->validateCsrfTokens(except: [
            'webhook/pembayaran',
        ]);

        $middleware->append(TambahPenandaKeamanan::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
