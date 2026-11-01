<?php

use App\Models\AdminGudang;
use App\Models\AdminOutlet;
use App\Models\AkunMitra;
use App\Models\AkunOwner;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | Guard bawaan diarahkan ke owner karena tidak ada satu pun halaman yang
    | memakai akun users bawaan Laravel. Setiap peran memiliki guard sendiri
    | supaya sesi kasir outlet tidak dapat membuka panel gudang, dan
    | sebaliknya.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'owner'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'owner'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        // Guard pemilik aplikasi memakai tabel akun_owner.
        'owner' => [
            'driver' => 'session',
            'provider' => 'akun_owner',
        ],

        // Guard karyawan outlet (kasir) memakai tabel admin.
        'outlet' => [
            'driver' => 'session',
            'provider' => 'admin_outlet',
        ],

        // Guard admin gudang pusat memakai tabel admin_gudang.
        'gudang' => [
            'driver' => 'session',
            'provider' => 'admin_gudang',
        ],

        // Guard mitra memakai tabel akun_mitra.
        'mitra' => [
            'driver' => 'session',
            'provider' => 'akun_mitra',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        // Provider akun pemilik aplikasi.
        'akun_owner' => [
            'driver' => 'eloquent',
            'model' => AkunOwner::class,
        ],

        // Provider akun karyawan outlet.
        'admin_outlet' => [
            'driver' => 'eloquent',
            'model' => AdminOutlet::class,
        ],

        // Provider akun admin gudang pusat.
        'admin_gudang' => [
            'driver' => 'eloquent',
            'model' => AdminGudang::class,
        ],

        // Provider akun mitra.
        'akun_mitra' => [
            'driver' => 'eloquent',
            'model' => AkunMitra::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | Aplikasi ini sengaja tidak menyediakan alur lupa sandi. Nomor telepon
    | konsumen dan karyawan tidak dapat diverifikasi sebagai bukti kepemilikan
    | akun, sehingga pemulihan sandi dilakukan manual oleh owner setelah
    | identitas peminta dipastikan. Kolom token reset ikut dihapus bersama
    | tabel users bawaan Laravel.
    |
    */

    'passwords' => [],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
