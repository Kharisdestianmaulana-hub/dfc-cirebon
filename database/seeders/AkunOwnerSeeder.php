<?php

namespace Database\Seeders;

use App\Models\AkunOwner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeder akun owner.
 *
 * Pada sistem native kredensial owner tertulis sebagai teks biasa di dalam
 * Owner_model.php, sehingga siapa pun yang membaca berkas sumber dapat masuk
 * ke panel pemilik. Di sini yang disimpan hanya hash bcrypt. Nama akun diambil
 * dari .env, dan bila kata sandi belum diisi seeder membuat satu kata sandi
 * acak yang dicetak sekali lalu dibuang dari memori.
 */
class AkunOwnerSeeder extends Seeder
{
    public function run(): void
    {
        if (AkunOwner::query()->exists()) {
            $this->command?->info('Akun owner sudah ada, pembuatan dilewati.');

            return;
        }

        $username = trim((string) env('DFC_OWNER_USERNAME', ''));

        if ($username === '') {
            $this->command?->error('DFC_OWNER_USERNAME belum diisi di berkas .env. Seeder akun owner dihentikan.');

            return;
        }

        $kataSandi = (string) env('DFC_OWNER_PASSWORD', '');
        $dibuatAcak = $kataSandi === '';

        if ($dibuatAcak) {
            $kataSandi = Str::password(20, true, true, false);
        }

        AkunOwner::query()->create([
            'username' => $username,
            'password' => Hash::make($kataSandi),
            'nama_pemilik' => trim((string) env('DFC_OWNER_NAMA', 'Pemilik DFC Cirebon')),
        ]);

        if (! $dibuatAcak) {
            $this->command?->info("Akun owner '$username' dibuat memakai kata sandi dari .env.");

            return;
        }

        $this->command?->warn("Akun owner '$username' dibuat dengan kata sandi acak berikut. Nilai ini hanya sekali tampil, salin sekarang lalu simpan di DFC_OWNER_PASSWORD:");
        $this->command?->warn("  $kataSandi");

        $kataSandi = '';
    }
}
