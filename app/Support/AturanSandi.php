<?php

namespace App\Support;

/**
 * AturanSandi.
 *
 * Satu kebijakan kata sandi untuk seluruh akun kerja aplikasi: admin gudang,
 * karyawan outlet, mitra, dan owner. Aturan dan pesannya ditulis di satu
 * tempat supaya halaman buat akun dan halaman reset tidak dapat berbeda tanpa
 * disadari.
 */
class AturanSandi
{
    /**
     * Penjelasan singkat untuk dicetak pada formulir.
     */
    public const PETUNJUK = 'minimal 8 karakter serta mengandung huruf dan angka';

    /**
     * Aturan validasi untuk kata sandi yang diketik pengguna.
     *
     * Aturan ini tanpa "required" supaya halaman yang memperbolehkan kolom
     * kata sandi dibiarkan kosong (reset password) cukup menambahkan aturan
     * sendiri di depan aturan ini.
     *
     * @return array<int, string>
     */
    public static function aturan(): array
    {
        return [
            'string',
            'min:8',
            'regex:/[a-zA-Z]/',
            'regex:/[0-9]/',
        ];
    }

    /**
     * Pesan berbahasa Indonesia untuk satu kolom kata sandi.
     *
     * @return array<string, string>
     */
    public static function pesan(string $kolom = 'password'): array
    {
        return [
            $kolom.'.min' => 'Kata sandi harus '.self::PETUNJUK.'.',
            $kolom.'.regex' => 'Kata sandi harus '.self::PETUNJUK.'.',
        ];
    }

    /**
     * Kata sandi acakan yang pasti memenuhi aturan di atas.
     *
     * Huruf I, O, dan angka 0/1 dibuang karena mudah tertukar saat disampaikan
     * lewat telepon. Satu angka dipastikan ada sehingga hasil acakan tidak
     * pernah ditolak oleh validasi saat akun baru dibuat.
     */
    public static function acak(int $panjang = 12): string
    {
        $karakter = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maksimum = strlen($karakter) - 1;

        $kataSandi = '';
        for ($indeks = 0; $indeks < $panjang; $indeks++) {
            $kataSandi .= $karakter[random_int(0, $maksimum)];
        }

        // Ganti satu posisi acak dengan angka, supaya hasil acakan selalu
        // mengandung angka dan lolos aturan di atas.
        $posisi = random_int(0, $panjang - 1);

        return substr_replace($kataSandi, (string) random_int(2, 9), $posisi, 1);
    }
}
