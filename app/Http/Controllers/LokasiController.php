<?php

namespace App\Http\Controllers;

use App\Models\Lokasi;

/**
 * Controller Lokasi (halaman publik).
 * Menampilkan peta sebaran outlet dan daftar lokasi DFC.
 */
class LokasiController extends Controller
{
    /**
     * Menampilkan halaman peta lokasi.
     */
    public function index()
    {
        // Ambil seluruh lokasi dengan urutan kategori: Pusat, Outlet, Mitra.
        $lokasi = Lokasi::query()->urutKategori()->get();

        // Seluruh lokasi masuk daftar. Yang belum punya koordinat tetap dapat
        // ditampilkan karena tautan arahnya memakai teks pencarian peta.
        $dataLokasi = $lokasi->map(fn (Lokasi $item) => [
            'category' => $item->kategori,
            'name' => $item->nama,
            'address' => $item->alamat,
            'lat' => $this->koordinat($item->latitude),
            'lng' => $this->koordinat($item->longitude),
            'route' => $item->tautan_arah ?? '',
        ])->values()->all();

        return view('publik.lokasi', [
            'judul' => 'Lokasi - DFC Cirebon',
            'lokasi' => $lokasi,
            'dataLokasi' => $dataLokasi,
        ]);
    }

    /**
     * Mengubah teks koordinat menjadi angka, atau null bila belum diisi.
     */
    private function koordinat(?string $nilai): ?float
    {
        return $nilai === null || $nilai === '' ? null : (float) $nilai;
    }
}
