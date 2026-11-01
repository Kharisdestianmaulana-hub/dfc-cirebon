<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration pembersihan permukaan kerangka yang tidak dipakai.
 *
 * Tabel users dan password_reset_tokens warisan Laravel tidak pernah diisi:
 * aplikasi ini memakai satu tabel akun per peran. Keduanya dihapus agar tidak
 * ada kolom email atau reset sandi yang bisa disalahgunakan, dan pencatatan
 * migrasi diganti nama mengikuti berkas migrasi sesi yang sekarang berdiri
 * sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');

        DB::table('migrations')
            ->where('migration', '0001_01_01_000000_create_users_table')
            ->update(['migration' => '0001_01_01_000000_create_sessions_table']);
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens', function ($table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('migrations')
            ->where('migration', '0001_01_01_000000_create_sessions_table')
            ->update(['migration' => '0001_01_01_000000_create_users_table']);
    }
};
