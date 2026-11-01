<?php

namespace Tests\Feature;

use App\Models\Lokasi;
use App\Models\Menu;
use App\Models\StokOutlet;
use App\Models\TransaksiPesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji perhitungan harga pada keranjang konsumen.
 *
 * Keranjang dikirim sebagai JSON dari peramban, jadi nilainya adalah permintaan
 * pihak luar, bukan fakta. Harga akhir harus selalu lahir dari tabel menu di
 * basis data; bila tidak, satu ubahan di panel jaringan sudah cukup untuk
 * membeli dua porsi dengan harga satu rupiah.
 */
class CheckoutHargaTerverifikasiTest extends TestCase
{
    use RefreshDatabase;

    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->menu = Menu::query()->create([
            'nama' => 'Dada Crispy',
            'harga' => 10000,
            'kategori' => 'satuan',
            'pemilik_menu' => 'pusat',
        ]);

        Lokasi::query()->create([
            'nama' => 'Outlet Uji',
            'kategori' => 'Outlet',
            'username_admin' => 'outletuji',
        ]);
    }

    /**
     * Kirim satu checkout dengan keranjang berbentuk JSON.
     *
     * @param  array<int, array<string, mixed>>  $keranjang
     */
    private function pesan(array $keranjang, string $metode = 'Cash'): TestResponse
    {
        return $this->post('/pesanan/proses-checkout', [
            'cust_name' => 'Tamu Uji',
            'cust_phone' => '081200000001',
            'payment' => $metode,
            'outlet_name' => 'Outlet Uji',
            'cart_data' => json_encode($keranjang),
        ]);
    }

    #[Test]
    public function harga_dalam_keranjang_peramban_dibuang_dan_diganti_harga_asli(): void
    {
        $this->pesan([
            ['id' => $this->menu->id, 'qty' => 2, 'harga' => 1, 'nama' => 'Dada Palsu', 'subtotal' => 2],
        ])->assertSessionHasNoErrors();

        $pesanan = TransaksiPesanan::query()->firstOrFail();

        $this->assertSame(20000.0, (float) $pesanan->total_bayar);
        $this->assertStringNotContainsString('Dada Palsu', (string) $pesanan->detail_pesanan);

        $rincian = $pesanan->items;

        $this->assertSame('Dada Crispy', $rincian[0]['nama']);
        $this->assertSame(10000, $rincian[0]['harga']);
    }

    #[Test]
    public function jumlah_melebihi_stok_ditolak_dan_stok_tetap_aman(): void
    {
        StokOutlet::query()->create([
            'menu_id' => $this->menu->id,
            'kode_outlet' => 'outletuji',
            'stok' => 1,
        ]);

        $this->pesan([['id' => $this->menu->id, 'qty' => 2]])
            ->assertRedirect();

        $this->assertSame(0, TransaksiPesanan::query()->count());
        $this->assertSame(1, (int) StokOutlet::query()->value('stok'));
    }

    #[Test]
    public function stok_berkurang_tepat_sesuai_porsi_yang_dibayar(): void
    {
        StokOutlet::query()->create([
            'menu_id' => $this->menu->id,
            'kode_outlet' => 'outletuji',
            'stok' => 5,
        ]);

        $this->pesan([['id' => $this->menu->id, 'qty' => 2]])->assertSessionHasNoErrors();

        $this->assertSame(3, (int) StokOutlet::query()->value('stok'));
    }

    #[Test]
    public function menu_yang_sudah_tidak_dijual_ditolak_dan_total_tetap_bersih(): void
    {
        $this->pesan([
            ['id' => $this->menu->id, 'qty' => 1],
            ['id' => 999999, 'qty' => 1, 'harga' => 0],
        ])->assertRedirect();

        $this->assertSame(0, TransaksiPesanan::query()->count());
    }

    #[Test]
    public function porsi_nol_dan_satu_keranjang_kosong_ditolak(): void
    {
        $this->pesan([['id' => $this->menu->id, 'qty' => 0]])->assertRedirect();
        $this->pesan([])->assertRedirect();

        $this->assertSame(0, TransaksiPesanan::query()->count());
    }

    #[Test]
    public function metode_bayar_yang_belum_dipasang_kuncinya_ditolak(): void
    {
        // Tanpa kunci Midtrans, metode itu tidak boleh bisa dipilih, bahkan
        // bila penyerang mengirim namanya langsung lewat formulir.
        $this->pesan([['id' => $this->menu->id, 'qty' => 1]], 'Midtrans')->assertRedirect();

        $this->assertSame(0, TransaksiPesanan::query()->count());
    }

    #[Test]
    public function outlet_belum_punya_admin_ditolak_sebagai_tempat_mesan(): void
    {
        Lokasi::query()->create(['nama' => 'Calon Outlet', 'kategori' => 'Mitra']);

        $this->post('/pesanan/proses-checkout', [
            'cust_name' => 'Tamu Uji',
            'cust_phone' => '081200000001',
            'payment' => 'Cash',
            'outlet_name' => 'Calon Outlet',
            'cart_data' => json_encode([['id' => $this->menu->id, 'qty' => 1]]),
        ])->assertRedirect();

        $this->assertSame(0, TransaksiPesanan::query()->count());
    }

    #[Test]
    public function nomor_pesanan_dibuat_unik_dan_mengandung_tanggal(): void
    {
        $this->pesan([['id' => $this->menu->id, 'qty' => 1]]);
        $this->pesan([['id' => $this->menu->id, 'qty' => 1]]);

        $nomor = TransaksiPesanan::query()->pluck('order_id');

        $this->assertCount(2, $nomor);
        $this->assertSame(2, $nomor->unique()->count());

        foreach ($nomor as $order) {
            $this->assertMatchesRegularExpression('/^DFC-\d{6}-[A-Z0-9]{10}$/', $order);
            $this->assertStringContainsString(now()->format('dmy'), $order);
        }
    }
}
