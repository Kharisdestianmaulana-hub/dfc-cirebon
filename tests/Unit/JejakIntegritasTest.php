<?php

namespace Tests\Unit;

use App\Support\JejakIntegritas;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Uji sidik rantai audit.
 *
 * Rantai integritas hanya bernilai forensik bila perhitungan sidiknya pasti:
 * sama isi, sama hasil; beda satu karakter, beda hasil. Kelas ini menguji
 * kepastian itu tanpa menyentuh basis data.
 */
class JejakIntegritasTest extends TestCase
{
    #[Test]
    public function sidik_bersifat_pasti_untuk_isi_yang_sama(): void
    {
        $sidik = JejakIntegritas::hitung(null, '2026-11-01 08:00:00', 'arif', 'Login', 'Berhasil');

        $this->assertSame($sidik, JejakIntegritas::hitung(null, '2026-11-01 08:00:00', 'arif', 'Login', 'Berhasil'));
        $this->assertSame(JejakIntegritas::PANJANG_SIDIK, strlen($sidik));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sidik);
    }

    #[Test]
    public function setiap_isi_mempengaruhi_sidik(): void
    {
        $acuan = JejakIntegritas::hitung('sidik-lama', '2026-11-01 08:00:00', 'arif', 'Login', 'Berhasil');

        $varian = [
            'tautan' => JejakIntegritas::hitung('sidik-lain', '2026-11-01 08:00:00', 'arif', 'Login', 'Berhasil'),
            'waktu' => JejakIntegritas::hitung('sidik-lama', '2026-11-01 08:00:01', 'arif', 'Login', 'Berhasil'),
            'pelaku' => JejakIntegritas::hitung('sidik-lama', '2026-11-01 08:00:00', 'nanda', 'Login', 'Berhasil'),
            'aksi' => JejakIntegritas::hitung('sidik-lama', '2026-11-01 08:00:00', 'arif', 'Logout', 'Berhasil'),
            'detail' => JejakIntegritas::hitung('sidik-lama', '2026-11-01 08:00:00', 'arif', 'Login', 'Gagal'),
        ];

        foreach ($varian as $nama => $sidik) {
            $this->assertNotSame($acuan, $sidik, "Perubahan pada kolom {$nama} seharusnya mengubah sidik.");
        }
    }

    #[Test]
    public function nilai_null_diperlakukan_sama_dengan_teks_kosong(): void
    {
        $this->assertSame(
            JejakIntegritas::hitung('', '', '', '', ''),
            JejakIntegritas::hitung(null, null, null, null, null),
        );
    }

    #[Test]
    public function isi_berhuruf_unik_tidak_dipecah_oleh_pengkodean(): void
    {
        // Detail log memakai panah dan huruf beraksen. Bila JSON mengescape-nya
        // menjadi \uXXXX, sidik yang sama dapat lahir dari dua tulisan berbeda
        // saat basis data memindahkan baris antar mesin.
        $sidik = JejakIntegritas::hitung(null, '2026-11-01 08:00:00', 'sistem', 'Ubah Stok', 'Stok tepung: 5 → 3 (kg)');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sidik);
        $this->assertNotSame(
            $sidik,
            JejakIntegritas::hitung(null, '2026-11-01 08:00:00', 'sistem', 'Ubah Stok', 'Stok tepung: 5 → 4 (kg)'),
        );
    }
}
