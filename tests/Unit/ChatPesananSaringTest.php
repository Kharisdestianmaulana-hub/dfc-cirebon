<?php

namespace Tests\Unit;

use App\Models\ChatPesanan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji penyaring isi chat peninggalan sistem lama.
 *
 * Versi native mencetak kolom pesan apa adanya di panel pedagang, sehingga
 * satu konsumen mampu menyelipkan skrip yang berjalan di layar pemilik toko.
 * Accessor pesan_aman wajib meredam itu tanpa menghapus bukti bayar yang
 * justru diharapkan pedagang.
 */
class ChatPesananSaringTest extends TestCase
{
    private function saring(string $pesan): string
    {
        $chat = new ChatPesanan;
        $chat->pesan = $pesan;

        return $chat->pesan_aman;
    }

    #[Test]
    public function skrip_dari_konsumen_tidak_pernah_dicetak_sebagai_tag(): void
    {
        $hasil = $this->saring("<script>alert('hacked')</script>Pesanan saya mana?");

        $this->assertStringNotContainsString('<script', $hasil);
        $this->assertStringNotContainsString('</script>', $hasil);
        $this->assertStringContainsString('&lt;script&gt;', $hasil);
        $this->assertStringContainsString('Pesanan saya mana?', $hasil);
    }

    #[Test]
    public function percobaan_penanganan_event_diredam(): void
    {
        $hasil = $this->saring('<img src=x onerror=alert(1)>');

        $this->assertStringNotContainsString('<img', $hasil);
        $this->assertStringNotContainsString('<', $hasil);
        $this->assertStringContainsString('onerror=alert(1)', $hasil);
    }

    #[Test]
    public function pemisah_baris_dan_tebal_dihidupkan_kembali(): void
    {
        $hasil = $this->saring('<b>Bukti Pembayaran QRIS:</b><br>Terima kasih<br/>');

        $this->assertStringContainsString('<strong>Bukti Pembayaran QRIS:</strong>', $hasil);
        $this->assertStringContainsString('<br>Terima kasih<br>', $hasil);
        $this->assertStringNotContainsString('<b>', $hasil);
    }

    #[Test]
    public function gambar_bukti_beralamat_https_ditampilkan_kembali(): void
    {
        $bukti = '<img src=\'http://127.0.0.1:8000/assets/img/qris/qris_contoh.svg\' '
            .'class=\'chat-img-zoomable\' onclick=\'openLightbox(this.src)\' alt=\'Bukti Transfer\'>';

        $hasil = $this->saring('<strong>Bukti:</strong><br>'.$bukti);

        $this->assertStringContainsString('<img src="http://127.0.0.1:8000/assets/img/qris/qris_contoh.svg"', $hasil);
        $this->assertStringContainsString('alt="Bukti pembayaran"', $hasil);

        // Tag gambar disusun ulang dari nol, jadi atribut warisan hilang.
        $this->assertStringNotContainsString('openLightbox', $hasil);
        $this->assertStringNotContainsString('onclick', $hasil);
    }

    #[Test]
    public function skema_url_bukan_http_ditolak(): void
    {
        foreach (['javascript', 'data', 'file'] as $skema) {
            $hasil = $this->saring("<img src='{$skema}:alert(1)'>");

            $this->assertStringNotContainsString('<img', $hasil, "Skema {$skema} tidak boleh dihidupkan.");
        }
    }

    #[Test]
    public function gambar_beralamat_relatif_dibiarkan_sebagai_teks(): void
    {
        // Accessor hanya menghidupkan gambar beralamat http(s) mutlak. Alamat
        // relatif peninggalan lama ditampilkan sebagai teks agar tidak ada
        // penafsiran baru atas berkas yang tidak dikenal.
        $hasil = $this->saring("<img src='img/bukti.png'>");

        $this->assertStringNotContainsString('<img', $hasil);
        $this->assertStringContainsString('&lt;img', $hasil);
    }

    #[Test]
    public function kutip_dari_pengirim_dilepaskan_sebelum_dibersihkan(): void
    {
        $hasil = $this->saring('Pesan "petik" & <em>miring</em>');

        $this->assertStringContainsString('&quot;petik&quot;', $hasil);
        $this->assertStringContainsString('&amp;', $hasil);
        $this->assertStringNotContainsString('<em>', $hasil);
    }
}
