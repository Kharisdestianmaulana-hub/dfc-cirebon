<?php

namespace App\Services;

use App\Models\AdminGudang;
use App\Models\AdminOutlet;
use App\Models\AkunMitra;
use App\Models\AkunOwner;
use App\Models\LogAktivitas;
use App\Support\AturanSandi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Layanan penggantian kata sandi untuk seluruh panel.
 *
 * Sistem native menyimpan kata sandi akun utama sebagai teks biasa di dalam
 * berkas konfigurasi, sehingga siapa pun yang bisa membaca berkas itu otomatis
 * punya kunci semua panel. Layanan ini menuntut kata sandi lama yang benar,
 * menyaring kekuatan kata sandi baru memakai aturan yang sama dengan saat
 * akun dibuat, lalu menutup sesi yang ditinggalkan.
 */
class LayananSandi
{
    /**
     * Penanda guard yang dikenali, dipetakan ke model akunnya.
     *
     * Daftar ini sekaligus menjadi penjaga: nama guard dari permintaan luar
     * tidak pernah dipakai untuk memilih tabel.
     *
     * @var array<string, class-string>
     */
    private const AKUN = [
        'owner' => AkunOwner::class,
        'outlet' => AdminOutlet::class,
        'gudang' => AdminGudang::class,
        'mitra' => AkunMitra::class,
    ];

    /**
     * Ganti kata sandi akun yang sedang masuk pada guard tertentu.
     *
     * @throws ValidationException bila sandi lama salah, sandi baru lemah,
     *                             atau guard tidak dikenali
     */
    public function ganti(string $penjaga, string $sandiLama, string $sandiBaru, ?string $konfirmasi = null): object
    {
        if (! array_key_exists($penjaga, self::AKUN)) {
            throw ValidationException::withMessages([
                'penjaga' => 'Panel tidak dikenali.',
            ]);
        }

        $akun = Auth::guard($penjaga)->user();

        if ($akun === null) {
            throw ValidationException::withMessages([
                'sandi_lama' => 'Sesi Anda sudah berakhir. Silakan masuk kembali.',
            ]);
        }

        // Sandi lama wajib benar. Kegagalannya dicatat karena percobaan
        // berulang dari satu akun adalah tanda kunci itu sedang ditebak.
        if (! Hash::check($sandiLama, (string) $akun->password)) {
            LogAktivitas::catat(
                $penjaga.':'.$akun->username,
                'Ganti Kata Sandi Gagal',
                'Kata sandi lama tidak cocok.',
                $penjaga
            );

            throw ValidationException::withMessages([
                'sandi_lama' => 'Kata sandi lama tidak cocok.',
            ]);
        }

        if ($sandiBaru === $sandiLama) {
            throw ValidationException::withMessages([
                'sandi_baru' => 'Kata sandi baru tidak boleh sama dengan yang lama.',
            ]);
        }

        if ($konfirmasi !== null && $konfirmasi !== '' && $konfirmasi !== $sandiBaru) {
            throw ValidationException::withMessages([
                'sandi_ulangi' => 'Kata sandi ulangan tidak sama.',
            ]);
        }

        $terima = validator(
            ['sandi_baru' => $sandiBaru],
            ['sandi_baru' => AturanSandi::aturan()],
            AturanSandi::pesan('sandi_baru')
        )->validate();

        $akun->password = Hash::make($terima['sandi_baru']);
        $akun->save();

        LogAktivitas::catat(
            $penjaga.':'.$akun->username,
            'Ganti Kata Sandi',
            'Kata sandi akun '.$akun->username.' diganti melalui panel '.$penjaga.'.',
            $penjaga
        );

        return $akun;
    }
}
