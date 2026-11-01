<?php

namespace Tests\Unit;

use App\Support\AturanSandi;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji satu kebijakan kata sandi yang dipakai empat panel.
 *
 * Aturan ini sengaja diuji karena seluruh halaman buat akun dan reset sandi
 * memakainya. Bila aturan melonggar, empat panel sekaligus ikut bocor.
 */
class AturanSandiTest extends TestCase
{
    /**
     * @param  array<string, string>  $muatan
     * @return array<string, string>
     */
    private function validasi(array $muatan): array
    {
        return Validator::make($muatan, ['password' => AturanSandi::aturan()], AturanSandi::pesan())->errors()->all();
    }

    #[Test]
    public function sandi_delapan_karakter_berhuruf_dan_berangka_diterima(): void
    {
        $this->assertSame([], $this->validasi(['password' => 'dfc2026x']));
    }

    #[Test]
    public function sandi_terlalu_pendek_ditolak_dengan_pesan_indonesia(): void
    {
        $galat = $this->validasi(['password' => 'df1c']);

        $this->assertCount(1, $galat);
        $this->assertStringContainsString('minimal 8 karakter', $galat[0]);
    }

    #[Test]
    public function sandi_tanpa_angka_ditolak(): void
    {
        $this->assertCount(1, $this->validasi(['password' => 'rahasiakuy']));
    }

    #[Test]
    public function sandi_hanya_angka_ditolak(): void
    {
        $this->assertCount(1, $this->validasi(['password' => '12345678']));
    }

    #[Test]
    public function kolom_kosong_ditolak_hanya_bila_halaman_meminta(): void
    {
        // Aturan dasar memang tidak memuat "required" agar halaman reset
        // boleh mengosongkan kolom. Halaman wajib menambahkan "required"
        // sendiri, dan pengujian ini memastikan celah itu tertutup.
        $this->assertSame([], $this->validasi(['password' => '']));

        $wajib = Validator::make(
            ['password' => ''],
            ['password' => array_merge(['required'], AturanSandi::aturan())],
            array_merge(AturanSandi::pesan(), ['password.required' => 'Kata sandi wajib diisi.']),
        )->errors()->all();

        $this->assertSame(['Kata sandi wajib diisi.'], $wajib);
    }

    #[Test]
    public function pesan_dapat_disesuaikan_untuk_nama_kolom_lain(): void
    {
        $pesan = AturanSandi::pesan('sandi_baru');

        $this->assertArrayHasKey('sandi_baru.min', $pesan);
        $this->assertArrayHasKey('sandi_baru.regex', $pesan);
    }

    #[Test]
    public function sandi_acak_selalu_lolos_dan_aman_dibacakan_lewat_telepon(): void
    {
        for ($uji = 0; $uji < 50; $uji++) {
            $sandi = AturanSandi::acak();

            $this->assertSame(12, strlen($sandi));
            $this->assertSame([], $this->validasi(['password' => $sandi]));

            // Huruf I, O dan angka 0, 1 dibuang karena mudah salah sebut
            // saat sandi disampaikan lewat telepon.
            $this->assertDoesNotMatchRegularExpression('/[IO01]/', $sandi);
        }
    }

    #[Test]
    public function petunjuk_formulir_memuat_syarat_utama(): void
    {
        $this->assertStringContainsString('8 karakter', AturanSandi::PETUNJUK);
        $this->assertStringContainsString('huruf', AturanSandi::PETUNJUK);
        $this->assertStringContainsString('angka', AturanSandi::PETUNJUK);
    }
}
