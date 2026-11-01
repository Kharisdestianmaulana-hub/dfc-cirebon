<?php

namespace App\Providers;

use App\Models\LogAktivitas;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->daftarkanPembatasLaju();
        $this->rekamPercobaanMasukGagal();
    }

    /**
     * Setiap penolakan login dicatat ke jejak audit, termasuk guard mana yang
     * ditolak dan dari alamat IP mana. Pencatatan ini tidak perlu ditulis ulang
     * di empat controller karena seluruh guard memancarkan peristiwa yang sama.
     */
    private function rekamPercobaanMasukGagal(): void
    {
        Event::listen(function (Failed $peristiwa): void {
            $namaAkun = trim((string) ($peristiwa->credentials['user']
                ?? $peristiwa->credentials['username'] ?? '-'));

            LogAktivitas::catat(
                $namaAkun === '' ? '-' : $namaAkun,
                'Percobaan Masuk Gagal',
                'Guard '.$peristiwa->guard.' menolak kredensial yang dikirim.',
                in_array($peristiwa->guard, LogAktivitas::PERAN_GUARD, true) ? $peristiwa->guard : null,
            );
        });
    }

    /**
     * Kunci laju permintaan yang dipakai ulang lewat nama, sehingga aturan
     * pembatasan tidak tersebar di setiap controller.
     *
     * Login dibatasi per kombinasi alamat IP dan nama akun. Kunci gabungan
     * penting karena penebakan bisa diarahkan ke satu akun dari banyak alamat
     * maupun ke banyak akun dari satu alamat; keduanya harus tetap terbatas.
     */
    private function daftarkanPembatasLaju(): void
    {
        RateLimiter::for('dfc-login', function (Request $request): Limit {
            $namaAkun = Str::lower(trim((string) $request->input('user'))
                .trim((string) $request->input('username')));

            return Limit::perMinute(5)
                ->by($request->ip().'|'.$namaAkun)
                ->response(fn (Request $request) => response()->view('errors.429', [], 429));
        });

        // Penggantian kata sandi menuntut kata sandi lama yang benar, jadi
        // layar ini juga jadi sasaran tebak-tebakan. Kunci pembatasnya diambil
        // dari akun yang sedang masuk, bukan dari isi permintaan: satu penyerang
        // tidak boleh kehabisan jatah seluruh panel hanya karena ia mengirim
        // banyak permintaan sekaligus.
        RateLimiter::for('dfc-sandi', function (Request $request): Limit {
            $penjaga = Str::before((string) $request->route()?->getName(), '.');
            $siapa = array_key_exists($penjaga, (array) config('auth.guards', []))
                ? $penjaga.':'.(Auth::guard($penjaga)->id() ?? 'tamu')
                : 'tak-dikenal';

            return Limit::perMinute(5)
                ->by($request->ip().'|'.$siapa)
                ->response(fn (Request $request) => response()->view('errors.429', [], 429));
        });

        // Permintaan publik tanpa login: pelacakan pesanan dan percakapan
        // chatbot. Cukup longgar untuk konsumen nyata, cukup ketat untuk
        // menghentikan pengambilan data masal.
        RateLimiter::for('dfc-publik', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        // Pengajuan kemitraan menulis satu baris per kirim, jadi volumenya
        // sengaja dibatasi lebih ketat daripada halaman biasa.
        RateLimiter::for('dfc-kemitraan', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
    }
}
