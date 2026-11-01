<?php

namespace Tests\Unit;

use App\Models\TransaksiPesanan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji pengenal pemilik pesanan pada halaman lacak.
 *
 * Halaman lacak tidak memakai login. Satu-satunya penanda bahwa penebus boleh
 * melihat rincian pesanan adalah nomor HP yang sama dengan nomor saat memesan.
 * Penanda itu harus toleran pada gaya penulisan nomor, tetapi tidak boleh
 * memberi akses kepada nomor lain.
 */
class TransaksiPesananNomorTest extends TestCase
{
    private function pesanan(string $noHp): TransaksiPesanan
    {
        $pesanan = new TransaksiPesanan;
        $pesanan->no_hp = $noHp;

        return $pesanan;
    }

    /**
     * @return array<int, array{string, string, bool}>
     */
    public static function pasanganNomor(): array
    {
        return [
            ['081234567890', '081234567890', true],
            ['081234567890', '6281234567890', true],
            ['081234567890', '+62 812-3456-7890', true],
            ['081234567890', '81234567890', true],
            ['6281234567890', '081234567890', true],
            ['081234567890', '(081) 234-567-890', true],
            ['081234567890', '08123456789', false],
            ['081234567890', '081234567891', false],
            ['081234567890', '0812345678901', false],
            ['081234567890', '', false],
            ['', '081234567890', false],
            ['081234567890', 'bukan nomor sama sekali', false],
        ];
    }

    #[Test]
    #[DataProvider('pasanganNomor')]
    public function nomor_dikenali_walau_gaya_penulisannya_berbeda(string $nomorPemilik, string $diklaim, bool $harusCocok): void
    {
        $cocok = $this->pesanan($nomorPemilik)->cocokDenganNomor($diklaim);

        $this->assertSame($harusCocok, $cocok, "Nomor {$nomorPemilik} ditagih dengan {$diklaim}.");
    }

    #[Test]
    public function pesanan_tanpa_nomor_pemilik_ditolak_mutlak(): void
    {
        // Baris warisan native ada yang kehilangan nomor. Pesanan seperti ini
        // tidak boleh terbuka untuk klaim nomor apa pun, termasuk nomor kosong.
        $pesanan = $this->pesanan('');

        $this->assertFalse($pesanan->cocokDenganNomor(''));
        $this->assertFalse($pesanan->cocokDenganNomor('081234567890'));
    }
}
