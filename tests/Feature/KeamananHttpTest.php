<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Uji kepala keamanan HTTP, token CSRF, dan pembatas laju login.
 *
 * Tiga lapisan ini tidak terlihat pengguna, tetapi justru yang menahan
 * serangan paling murah: penanaman bingkai, penyimpanan halaman panel di
 * peramban bersama, pemalsuan formulir, dan tebak sandi berulang.
 */
class KeamananHttpTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Alamat publik yang boleh dibuka tanpa login.
     *
     * @var list<string>
     */
    private const HALAMAN_PUBLIK = ['/', '/menu', '/lokasi', '/profil', '/kemitraan'];

    /**
     * Alamat panel yang wajib dianggap pribadi.
     *
     * @var list<string>
     */
    private const HALAMAN_PANEL = ['owner', 'outlet', 'gudang', 'mitra'];

    /**
     * Matikan jalan belakang kerangka yang meloloskan permintaan tanpa token
     * saat pengujian berjalan, supaya perlindungan CSRF benar-benar ikut diuji.
     */
    private function paksaPerlindunganCsrf(): void
    {
        $this->app->instance('env', 'production');
    }

    #[Test]
    public function setiap_halaman_publik_mengirim_penanda_keamanan(): void
    {
        foreach (self::HALAMAN_PUBLIK as $alamat) {
            $respons = $this->get($alamat);

            $respons->assertOk();
            $respons->assertHeader('X-Content-Type-Options', 'nosniff');
            $respons->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $respons->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $respons->assertHeader('Permissions-Policy', 'geolocation=(), camera=(), microphone=(), payment=(), usb=()');

            $kebijakan = (string) $respons->headers->get('Content-Security-Policy-Report-Only');

            $this->assertStringContainsString("default-src 'self'", $kebijakan, "Kebijakan isi di {$alamat} berkurang.");
            $this->assertStringContainsString("frame-ancestors 'self'", $kebijakan);
            $this->assertStringContainsString("form-action 'self'", $kebijakan);

            $this->assertNull($respons->headers->get('X-Powered-By'), "Versi PHP terbaca di {$alamat}.");
        }
    }

    #[Test]
    public function halaman_panel_dilarang_disimpan_oleh_peramban(): void
    {
        foreach (self::HALAMAN_PANEL as $peran) {
            $respons = $this->get('/'.$peran.'/login');

            // Arahannya ditulis ulang dan diurutkan oleh Symfony, jadi yang
            // diuji adalah kehadiran tiap petunjuk, bukan urutan teksnya.
            $petunjuk = array_map('trim', explode(',', (string) $respons->headers->get('Cache-Control')));

            foreach (['no-store', 'no-cache', 'must-revalidate', 'private'] as $harusAda) {
                $this->assertContains($harusAda, $petunjuk, "Petunjuk {$harusAda} hilang di /{$peran}/login.");
            }

            $respons->assertHeader('Pragma', 'no-cache');
        }

        $this->get('/')->assertHeaderMissing('Pragma');
    }

    #[Test]
    public function formulir_pengubah_data_ditolak_tanpa_token_csrf(): void
    {
        $this->paksaPerlindunganCsrf();

        $this->post('/kemitraan/kirim', ['nama' => 'Uji'])->assertStatus(419);
        $this->post('/gudang/login', ['username' => 'u', 'password' => 'p'])->assertStatus(419);
        $this->post('/owner/login', ['user' => 'u', 'pass' => 'p'])->assertStatus(419);
    }

    #[Test]
    public function token_sesi_sendiri_diterima_dan_token_carangan_ditolak(): void
    {
        $this->paksaPerlindunganCsrf();

        // Pengujian dijalankan langsung pada penjaganya karena kerangka
        // sengaja meloloskan permintaan tanpa token selama pengujian berjalan.
        $penjaga = new PreventRequestForgery($this->app, $this->app['encrypter']);
        $sesi = $this->app['session']->driver('array');
        $sesi->start();

        $respons = $penjaga->handle(
            $this->permintaan('/kemitraan/kirim', $sesi, ['_token' => $sesi->token()]),
            fn (): Response => new Response('formulir diproses'),
        );

        $this->assertSame('formulir diproses', $respons->getContent());

        $this->expectException(TokenMismatchException::class);

        $penjaga->handle(
            $this->permintaan('/kemitraan/kirim', $sesi, ['_token' => 'token-carangan']),
            fn (): Response => new Response('formulir diproses'),
        );
    }

    /**
     * Bangun permintaan POST yang sudah menempel pada sesi pengujian.
     *
     * @param  array<string, mixed>  $muatan
     */
    private function permintaan(string $alamat, Store $sesi, array $muatan): Request
    {
        $permintaan = Request::create($alamat, 'POST', $muatan);
        $permintaan->setLaravelSession($sesi);

        return $permintaan;
    }

    #[Test]
    public function hanya_webhook_gerbang_bayar_yang_kecuali_dari_csrf(): void
    {
        $this->paksaPerlindunganCsrf();

        // Sengaja tanpa token. Pengecualian ini sah karena pembenihan muatan
        // dipindah ke tanda tangan HMAC; sisanya tetap wajib berbenteng CSRF.
        $this->post('/webhook/pembayaran', ['order_id' => 'TIDAK-ADA', 'transaction_status' => 'settlement'])
            ->assertStatus(422);
    }

    #[Test]
    public function alamat_panel_yang_belum_masuk_dialihkan_ke_halaman_masuk(): void
    {
        foreach (self::HALAMAN_PANEL as $peran) {
            $this->get('/'.$peran)->assertRedirect('/'.$peran.'/login');
        }
    }

    #[Test]
    public function percobaan_login_keenam_dalam_satu_menit_diblokir(): void
    {
        for ($percobaan = 1; $percobaan <= 5; $percobaan++) {
            $this->post('/gudang/login', ['username' => 'karyawan-uji', 'password' => 'salah123'])
                ->assertSessionHasErrors('login');
        }

        $this->post('/gudang/login', ['username' => 'karyawan-uji', 'password' => 'salah123'])
            ->assertStatus(429);
    }

    #[Test]
    public function akun_palsu_tidak_membuka_sesi_dan_tidak_mengumbar_rancangan_inti(): void
    {
        $respons = $this->post('/owner/login', ['user' => 'tidak-ada', 'pass' => 'apa-apa-1']);

        $respons->assertSessionHasErrors('login');
        $this->assertGuest('owner');

        $isi = strip_tags((string) $respons->getContent());

        $this->assertStringNotContainsString('SQLSTATE', $isi);
        $this->assertStringNotContainsString('Stack trace', $isi);
        $this->assertStringNotContainsString('vendor/', $isi);
    }

    #[Test]
    public function penolakan_login_ikut_tercatat_pada_rantai_audit(): void
    {
        $this->post('/owner/login', ['user' => 'tidak-ada', 'pass' => 'apa-apa-1']);

        $catatan = LogAktivitas::query()->where('aksi', 'Percobaan Masuk Gagal')->orderByDesc('id')->first();

        $this->assertNotNull($catatan, 'Kegagalan login wajib meninggalkan jejak.');
        $this->assertTrue($catatan->sidikSah());
    }
}
