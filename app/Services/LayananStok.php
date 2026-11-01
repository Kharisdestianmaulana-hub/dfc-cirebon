<?php

namespace App\Services;

use App\Models\Lokasi;
use App\Models\Menu;
use App\Models\StokOutlet;

/**
 * LayananStok.
 *
 * Menjaga agar tabel stok_outlet selalu memiliki baris untuk setiap pasangan
 * menu dan outlet aktif. Tanpa baris tersebut, outlet maupun halaman pesanan
 * publik tidak menemukan angka stok untuk menu baru.
 */
class LayananStok
{
    /**
     * Buat baris stok kosong untuk setiap outlet aktif pada satu menu.
     */
    public function siapkanStokUntukMenu(int $menuId): void
    {
        foreach ($this->kodeOutletAktif() as $kodeOutlet) {
            StokOutlet::query()->firstOrCreate(
                ['menu_id' => $menuId, 'kode_outlet' => $kodeOutlet],
                ['stok' => 0],
            );
        }
    }

    /**
     * Buat baris stok kosong untuk setiap menu pada satu outlet.
     */
    public function siapkanStokUntukOutlet(string $kodeOutlet): void
    {
        foreach (Menu::query()->pluck('id') as $menuId) {
            StokOutlet::query()->firstOrCreate(
                ['menu_id' => $menuId, 'kode_outlet' => $kodeOutlet],
                ['stok' => 0],
            );
        }
    }

    /**
     * Tambal seluruh pasangan menu-outlet yang masih belum punya baris stok.
     *
     * @return int Jumlah baris stok yang berhasil ditambahkan
     */
    public function tambalPasanganYangHilang(): int
    {
        $dibuat = 0;
        $kodeAktif = $this->kodeOutletAktif();

        foreach (Menu::query()->pluck('id') as $menuId) {
            foreach ($kodeAktif as $kodeOutlet) {
                if (! StokOutlet::query()->where('menu_id', $menuId)->where('kode_outlet', $kodeOutlet)->exists()) {
                    StokOutlet::query()->create(['menu_id' => $menuId, 'kode_outlet' => $kodeOutlet, 'stok' => 0]);
                    $dibuat++;
                }
            }
        }

        return $dibuat;
    }

    /**
     * Ambil seluruh kode outlet yang sudah punya akun admin.
     *
     * @return array<int, string>
     */
    private function kodeOutletAktif(): array
    {
        return Lokasi::query()->aktif()->pluck('username_admin')->all();
    }
}
