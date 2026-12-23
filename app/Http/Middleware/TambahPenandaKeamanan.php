<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware tambah-penanda-keamanan.
 *
 * Sistem native tidak mengirim penanda HTTP apa pun, sehingga peramban
 * dibiarkan menebak sendiri cara memuat halaman. Middleware ini menutup
 * penebakan tersebut: konten tidak boleh ditanam di bingkai pihak lain,
 * tipe berkas tidak boleh diubah peramban, dan halaman panel tidak boleh
 * disimpan di lintasan peramban bersama.
 */
class TambahPenandaKeamanan
{
    /**
     * Awal URI yang wajib dianggap privat.
     *
     * @var list<string>
     */
    private const WILAYAH_PRIVAT = ['owner', 'outlet', 'gudang', 'mitra'];

    /**
     * Menangani permintaan masuk.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);

        // Versi PHP tidak perlu ikut diumumkan ke dunia luar. Kepala ini
        // dipasang oleh peladen PHP itu sendiri saat permintaan dibuka, jadi
        // menghapusnya dari objek jawaban saja tidak cukup; daftar kepala
        // milik peladen ikut dibersihkan sebelum jawaban dikirim.
        $respons->headers->remove('X-Powered-By');

        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        $respons->headers->set('X-Content-Type-Options', 'nosniff');
        $respons->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respons->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respons->headers->set(
            'Permissions-Policy',
            'geolocation=(), camera=(), microphone=(), payment=(), usb=()'
        );

        // Content Security Policy masih bermode laporan. Peralihan dari native
        // masih menyisakan skrip dan gaya yang ditulis langsung di dalam
        // templat, sehingga penegakan penuh akan mematikan halaman. Mode
        // laporan mengumpulkan pelanggarannya tanpa mengganggu pengguna.
        $respons->headers->set('Content-Security-Policy-Report-Only', implode(' ', [
            "default-src 'self';",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://unpkg.com https://www.googletagmanager.com https://app.sandbox.midtrans.com https://app.midtrans.com;",
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com;",
            "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com;",
            "img-src 'self' data: blob: https://tile.openstreetmap.org https://upload.wikimedia.org https://via.placeholder.com;",
            "connect-src 'self' https://cdn.jsdelivr.net https://unpkg.com https://app.sandbox.midtrans.com https://app.midtrans.com https://api.sandbox.midtrans.com https://api.midtrans.com;",
            "frame-src 'self' https://app.sandbox.midtrans.com https://app.midtrans.com;",
            "frame-ancestors 'self';",
            "base-uri 'self';",
            "form-action 'self';",
        ]));

        if ($this->wilayahPrivat($request)) {
            $respons->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $respons->headers->set('Pragma', 'no-cache');
            $respons->headers->set('Expires', 'Wed, 11 Jan 1984 05:00:00 GMT');
        }

        return $respons;
    }

    /**
     * Apakah permintaan menuju wilayah yang berisi data bisnis sensitif.
     */
    private function wilayahPrivat(Request $request): bool
    {
        return in_array($request->segment(1), self::WILAYAH_PRIVAT, true);
    }
}
