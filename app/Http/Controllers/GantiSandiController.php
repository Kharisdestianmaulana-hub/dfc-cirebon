<?php

namespace App\Http\Controllers;

use App\Services\LayananSandi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Controller GantiSandi.
 *
 * Satu layar untuk empat panel. Nama guard tidak pernah dibaca dari isi
 * permintaan: tiap rute punya metodenya sendiri, sehingga permintaan palsu
 * tidak bisa menyamar sebagai owner saat peminta aslinya hanya karyawan
 * outlet.
 */
class GantiSandiController extends Controller
{
    public function __construct(private readonly LayananSandi $sandi) {}

    public function owner(Request $request)
    {
        return $this->proses($request, 'owner');
    }

    public function outlet(Request $request)
    {
        return $this->proses($request, 'outlet');
    }

    public function gudang(Request $request)
    {
        return $this->proses($request, 'gudang');
    }

    public function mitra(Request $request)
    {
        return $this->proses($request, 'mitra');
    }

    /**
     * Periksa sandi lama, pasang sandi baru, lalu tutup sesi.
     *
     * Setelah kunci diganti, semua sesi lama dianggap tidak dikenal lagi.
     * Pengunjung diarahkan masuk ulang memakai kunci barunya.
     */
    private function proses(Request $request, string $penjaga)
    {
        $data = $request->validate([
            'sandi_lama' => ['required', 'string', 'max:200'],
            'sandi_baru' => ['required', 'string', 'max:200'],
            'sandi_ulangi' => ['nullable', 'string', 'max:200'],
        ]);

        $this->sandi->ganti($penjaga, $data['sandi_lama'], $data['sandi_baru'], $data['sandi_ulangi'] ?? null);

        Auth::guard($penjaga)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($penjaga.'.login')
            ->with('sukses', 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.');
    }
}
