<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware jaga-owner.
 * Memastikan hanya owner yang sudah login dapat membuka panel owner.
 * Penjagaan memakai guard owner sehingga identitas pelaku audit berasal dari
 * akun yang terautentikasi, bukan dari nilai sesi yang bisa ditulis sendiri.
 */
class JagaOwner
{
    /**
     * Menangani permintaan masuk.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('owner')->check()) {
            return redirect()->route('owner.login');
        }

        return $next($request);
    }
}
