<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji rantai forensik log aktivitas sampai ke basis data.
 *
 * Nilai jual rantai ini adalah ia membuktikan keutuhannya sendiri. Pengujian
 * di bawah tidak menguji fungsi sidik, tetapi menguji apakah penyisipan,
 * pengubahan, dan penghapusan baris benar-benar terbaca oleh pemeriksaan.
 */
class AuditRantaiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function catatan_baru_selalu_mengikuti_baris_terakhir(): void
    {
        LogAktivitas::catat('arif', 'Login', 'Masuk panel owner', 'owner');
        LogAktivitas::catat('sistem', 'Rekap Harian', 'Rekap terkirim ke 2 outlet', 'publik');
        LogAktivitas::catat('kharis', 'Ubah Status', 'Pesanan DFC-01 menjadi Selesai', 'outlet');

        $baris = LogAktivitas::query()->orderBy('id')->get();

        $this->assertCount(3, $baris);
        $this->assertNull($baris[0]->tautan_sebelumnya);
        $this->assertSame($baris[0]->sidik_jari, $baris[1]->tautan_sebelumnya);
        $this->assertSame($baris[1]->sidik_jari, $baris[2]->tautan_sebelumnya);

        $this->assertSame(['total' => 3, 'putusnya' => 0, 'baris_pertama_rusak' => null], LogAktivitas::periksaRantai());
        $this->artisan('audit:periksa')->assertExitCode(0);
    }

    #[Test]
    public function pengubahan_isi_baris_terdeteksi_oleh_pemeriksaan(): void
    {
        LogAktivitas::catat('arif', 'Login', 'Masuk panel owner', 'owner');
        LogAktivitas::catat('arif', 'Ubah Menu', 'Harga dada naik jadi 12000', 'owner');

        // Simulasi orang dalam mengedit catatan lewat SQL langsung, tanpa
        // menyentuh sidik. Inilah yang harus ketahuan.
        LogAktivitas::query()->where('id', 1)->update(['detail' => 'Tidak pernah terjadi apa-apa']);

        $hasil = LogAktivitas::periksaRantai();

        $this->assertSame(2, $hasil['total']);
        $this->assertSame(1, $hasil['putusnya']);
        $this->assertSame(1, $hasil['baris_pertama_rusak']);
        $this->artisan('audit:periksa')->assertExitCode(1);
    }

    #[Test]
    public function penghapusan_baris_tengah_terdeteksi_sebagai_cabut_rantai(): void
    {
        foreach (['A', 'B', 'C'] as $label) {
            LogAktivitas::catat('sistem', 'Uji', 'Detail '.$label, 'publik');
        }

        LogAktivitas::query()->where('id', 2)->delete();

        $hasil = LogAktivitas::periksaRantai();

        $this->assertSame(2, $hasil['total']);
        $this->assertSame(1, $hasil['putusnya'], 'Baris ketiga harus putus karena tautannya hilang.');
    }

    #[Test]
    public function penyisipan_baris_palsu_antara_dua_baris_terdeteksi(): void
    {
        LogAktivitas::catat('arif', 'Login', 'Masuk panel owner', 'owner');
        LogAktivitas::catat('arif', 'Logout', 'Keluar panel owner', 'owner');

        // Peretas menyisip satu baris dengan sidik yang dihitung sendiri.
        LogAktivitas::query()->insert([
            'id' => 3,
            'waktu' => '2026-11-01 09:00:00',
            'pelaku' => 'arif',
            'peran' => 'owner',
            'aksi' => 'Ubah Akun',
            'detail' => 'Dibuat akun penipu',
            'tautan_sebelumnya' => LogAktivitas::query()->where('id', 1)->value('sidik_jari'),
            'sidik_jari' => str_repeat('f', 64),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hasil = LogAktivitas::periksaRantai();

        $this->assertSame(3, $hasil['total']);
        $this->assertGreaterThan(0, $hasil['putusnya']);
    }

    #[Test]
    public function peran_dicatat_dari_area_permintaan_terakhir(): void
    {
        // Satu peramban dapat menyimpan lebih dari satu sesi peran, jadi
        // segmen alamatlah yang menentukan pemilik catatan, bukan guard default.
        $this->get('/outlet/login')->assertOk();

        LogAktivitas::catat('karyawan', 'Uji Peran', 'Catatan tanpa argumen peran');
        $this->assertSame('outlet', LogAktivitas::query()->value('peran'));

        $this->get('/gudang/login')->assertOk();

        LogAktivitas::catat('admin gudang', 'Uji Peran', 'Catatan tanpa argumen peran');
        $this->assertSame('gudang', LogAktivitas::query()->orderByDesc('id')->value('peran'));
    }
}
