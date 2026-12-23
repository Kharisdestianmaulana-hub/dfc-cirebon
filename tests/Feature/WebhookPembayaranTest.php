<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji pemeriksaan tanda tangan webhook gerbang pembayaran.
 *
 * Alamat webhook sengaja bebas token CSRF karena pihak ketiga tidak mungkin
 * memegang token sesi aplikasi ini. Penggantinya adalah tanda tangan
 * HMAC-SHA512. Bila pemeriksaan itu bisa dilewati, siapa pun cukup mengirim
 * POST untuk menyatakan pesanan sudah dibayar.
 */
class WebhookPembayaranTest extends TestCase
{
    use RefreshDatabase;

    private const KUNCI_SERVER = 'SB-Mid-server-uji-rahasia';

    private const KUNCI_CLIENT = 'SB-Mid-client-uji-publik';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'dfc.midtrans.server_key' => self::KUNCI_SERVER,
            'dfc.midtrans.client_key' => self::KUNCI_CLIENT,
            'dfc.midtrans.sandbox' => true,
        ]);
    }

    private function pesan(string $nomor = 'DFC-011126-UJI01', int $total = 25000): TransaksiPesanan
    {
        return TransaksiPesanan::query()->create([
            'order_id' => $nomor,
            'nama_pemesan' => 'Tamu Uji',
            'no_hp' => '081200000001',
            'kode_outlet' => 'dfccirebon',
            'total_bayar' => $total,
            'metode_bayar' => 'QRIS',
            'detail_pesanan' => json_encode([['nama' => 'Dada', 'jumlah' => 1, 'harga' => $total]]),
            'status_pesanan' => 'Menunggu Konfirmasi',
            'waktu_pesan' => now(),
        ]);
    }

    /**
     * Susun muatan beserta tanda tangan resmi Midtrans:
     * SHA512(order_id + status_code + gross_amount + ServerKey).
     *
     * @param  array<string, mixed>  $ubahan
     * @return array<string, mixed>
     */
    private function muatanSah(string $nomor, int $total, array $ubahan = []): array
    {
        $muatan = array_merge([
            'order_id' => $nomor,
            'status_code' => '200',
            'transaction_id' => 'trx-uji-0001',
            'gross_amount' => number_format($total, 2, '.', ''),
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'fraud_status' => 'accept',
        ], $ubahan);

        $muatan['signature_key'] = hash('sha512',
            $muatan['order_id']
            .$muatan['status_code']
            .$muatan['gross_amount']
            .self::KUNCI_SERVER
        );

        return $muatan;
    }

    #[Test]
    public function muatan_tanpa_tanda_tangan_ditolak_dan_uang_tetap_belum_sah(): void
    {
        $pesanan = $this->pesan();

        $this->postJson('/webhook/pembayaran', [
            'order_id' => $pesanan->order_id,
            'transaction_status' => 'settlement',
        ])->assertStatus(422);

        $this->assertSame(0, TransaksiPembayaran::query()->where('status', TransaksiPembayaran::LUNAS)->count());
    }

    #[Test]
    public function tanda_tangan_carangan_ditolak(): void
    {
        $pesanan = $this->pesan();

        // Nomor pesanan mudah ditebak. Yang tidak bisa ditebak adalah kunci
        // webhook, sehingga pemalsuan tanda tangan wajib berbalik tolak.
        $muatan = $this->muatanSah($pesanan->order_id, (int) $pesanan->total_bayar);
        $muatan['signature_key'] = hash('sha512', 'kunci-punya-penyerang');

        $this->postJson('/webhook/pembayaran', $muatan)->assertStatus(422);
        $this->assertNull(TransaksiPembayaran::query()->value('waktu_verifikasi'));
    }

    #[Test]
    public function nilai_uang_dalam_muatan_yang_berbeda_ditolak(): void
    {
        $pesanan = $this->pesan();

        $muatan = $this->muatanSah($pesanan->order_id, 1, [
            'order_id' => $pesanan->order_id,
            'gross_amount' => '1.00',
        ]);

        $this->postJson('/webhook/pembayaran', $muatan)
            ->assertStatus(422)
            ->assertJson(['pesan' => 'Nominal pembayaran tidak sesuai dengan tagihan pesanan.']);

        $this->assertSame(0, TransaksiPembayaran::query()->where('status', TransaksiPembayaran::LUNAS)->count());
    }

    #[Test]
    public function tanda_tangan_sah_mengubah_status_menjadi_lunas(): void
    {
        $pesanan = $this->pesan();

        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesanan->order_id, (int) $pesanan->total_bayar))
            ->assertStatus(200)
            ->assertJson(['pesan' => 'Status pembayaran dicatat.']);

        $pembayaran = TransaksiPembayaran::query()->where('order_id', $pesanan->order_id)->first();

        $this->assertNotNull($pembayaran);
        $this->assertSame(TransaksiPembayaran::LUNAS, $pembayaran->status);
        $this->assertSame('midtrans', $pembayaran->kanal);
        $this->assertSame('webhook-midtrans', $pembayaran->verifikasi_oleh);
        $this->assertNotNull($pembayaran->waktu_verifikasi);
    }

    #[Test]
    public function nomor_pesanan_asing_ditolak_sebelum_tanda_tangan_diperiksa(): void
    {
        $this->pesan('DFC-011126-PUNYA-KAMI');

        $this->postJson('/webhook/pembayaran', $this->muatanSah('DFC-011126-TIDAK-ADA', 25000))
            ->assertStatus(422)
            ->assertJson(['pesan' => 'Nomor pesanan tidak dikenal.']);

        $this->assertSame(0, TransaksiPembayaran::query()->count());
    }

    #[Test]
    public function tanpa_kunci_webhook_seluruh_muatan_ditolak(): void
    {
        // Pemasangan tanpa server key tidak boleh berubah menjadi "semua muatan
        // sah", karena mode itulah yang paling mudah dieksploitasi.
        config(['dfc.midtrans.server_key' => '']);

        $pesanan = $this->pesan();

        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesanan->order_id, (int) $pesanan->total_bayar))
            ->assertStatus(422);

        $this->assertSame(0, TransaksiPembayaran::query()->where('status', TransaksiPembayaran::LUNAS)->count());
    }

    #[Test]
    public function penolakan_webhook_meninggalkan_jejak_audit(): void
    {
        $pesanan = $this->pesan();

        $this->postJson('/webhook/pembayaran', [
            'order_id' => $pesanan->order_id,
            'transaction_status' => 'settlement',
        ])->assertStatus(422);

        $catatan = LogAktivitas::query()->where('aksi', 'Webhook Ditolak')->orderByDesc('id')->first();

        $this->assertNotNull($catatan);
        $this->assertStringContainsString($pesanan->order_id, (string) $catatan->detail);
        $this->assertTrue($catatan->sidikSah());
    }

    #[Test]
    public function tanda_tangan_sah_disimpan_tanpa_membawa_kunci_rahasia(): void
    {
        $pesanan = $this->pesan();

        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesanan->order_id, (int) $pesanan->total_bayar))
            ->assertStatus(200);

        $muatanTersimpan = (string) TransaksiPembayaran::query()->where('order_id', $pesanan->order_id)->value('muatan');

        $this->assertStringNotContainsString('signature_key', $muatanTersimpan);
        $this->assertStringNotContainsString(self::KUNCI_SERVER, $muatanTersimpan);
    }

    #[Test]
    public function status_fraud_kartu_kredit_dipetakan_dengan_benar(): void
    {
        $pesananChallenge = $this->pesan('DFC-011126-CC01', 30000);
        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesananChallenge->order_id, 30000, [
            'transaction_status' => 'capture',
            'payment_type' => 'credit_card',
            'fraud_status' => 'challenge',
        ]))->assertStatus(200);
        $this->assertSame(
            TransaksiPembayaran::PERLU_DIPERIKSA,
            TransaksiPembayaran::query()->where('order_id', $pesananChallenge->order_id)->value('status')
        );

        $pesananDeny = $this->pesan('DFC-011126-CC02', 30000);
        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesananDeny->order_id, 30000, [
            'transaction_status' => 'capture',
            'payment_type' => 'credit_card',
            'fraud_status' => 'deny',
        ]))->assertStatus(200);
        $this->assertSame(
            TransaksiPembayaran::GAGAL,
            TransaksiPembayaran::query()->where('order_id', $pesananDeny->order_id)->value('status')
        );

        $pesananAccept = $this->pesan('DFC-011126-CC03', 30000);
        $this->postJson('/webhook/pembayaran', $this->muatanSah($pesananAccept->order_id, 30000, [
            'transaction_status' => 'capture',
            'payment_type' => 'credit_card',
            'fraud_status' => 'accept',
        ]))->assertStatus(200);
        $this->assertSame(
            TransaksiPembayaran::LUNAS,
            TransaksiPembayaran::query()->where('order_id', $pesananAccept->order_id)->value('status')
        );
    }

    #[Test]
    public function notifikasi_duplikat_dan_status_mundur_tidak_merusak_data(): void
    {
        $pesanan = $this->pesan('DFC-011126-IDEM01', 25000);

        $muatanLunas = $this->muatanSah($pesanan->order_id, 25000, [
            'transaction_id' => 'trx-idem-001',
            'transaction_status' => 'settlement',
        ]);

        $this->postJson('/webhook/pembayaran', $muatanLunas)->assertStatus(200);
        $this->postJson('/webhook/pembayaran', $muatanLunas)
            ->assertStatus(200)
            ->assertJson(['pesan' => 'Notifikasi duplikat diabaikan.']);

        $this->assertSame(
            1,
            LogAktivitas::query()
                ->where('aksi', 'Pembayaran Webhook')
                ->where('detail', 'like', '%'.$pesanan->order_id.'%')
                ->count()
        );

        $muatanPendingLama = $this->muatanSah($pesanan->order_id, 25000, [
            'transaction_id' => 'trx-idem-001',
            'transaction_status' => 'pending',
        ]);

        $this->postJson('/webhook/pembayaran', $muatanPendingLama)
            ->assertStatus(200)
            ->assertJson(['pesan' => 'Status Lunas dipertahankan terhadap notifikasi sebelumnya.']);

        $this->assertSame(
            TransaksiPembayaran::LUNAS,
            TransaksiPembayaran::query()->where('order_id', $pesanan->order_id)->value('status')
        );
    }
}
