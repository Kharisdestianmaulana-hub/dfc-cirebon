<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\Support\Collection;

/**
 * Controller Menu (halaman publik).
 * Menampilkan daftar seluruh menu jual DFC beserta harga, dikelompokkan
 * berdasarkan kategori agar konsumen lebih cepat mencari.
 */
class MenuController extends Controller
{
    /**
     * Menampilkan daftar seluruh menu.
     */
    public function index()
    {
        $menu = Menu::query()->orderByDesc('id')->get();

        return view('publik.menu', [
            'judul' => 'Daftar Menu - DFC Cirebon',
            'menu' => $menu,
            'menuTerkelompok' => $this->kelompokkanBerdasarkanKategori($menu),
        ]);
    }

    /**
     * Menyusun menu per kategori.
     *
     * Kategori lama yang nilainya tidak lagi ada pada pilihan owner tetap
     * ditampilkan pada kelompok terakhir supaya tidak ada menu yang hilang
     * dari halaman publik hanya karena perubahan daftar kategori.
     */
    private function kelompokkanBerdasarkanKategori(Collection $menu): Collection
    {
        $kelompok = collect(Menu::KATEGORI)->map(fn (string $kategori) => [
            'kategori' => $kategori,
            'menu' => $menu->filter(fn (Menu $item) => strtolower((string) $item->kategori) === $kategori)->values(),
        ]);

        $takBerkategori = $menu->reject(
            fn (Menu $item) => in_array(strtolower((string) $item->kategori), Menu::KATEGORI, true)
        )->values();

        if ($takBerkategori->isNotEmpty()) {
            $kelompok->push(['kategori' => 'menu lain', 'menu' => $takBerkategori]);
        }

        return $kelompok->filter(fn (array $grup) => $grup['menu']->isNotEmpty())->values();
    }
}
