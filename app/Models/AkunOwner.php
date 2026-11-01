<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Model AkunOwner.
 * Menyimpan akun pemilik aplikasi. Satu-satunya peran yang berhak atas
 * seluruh modul, sehingga kata sandinya wajib berupa hash bcrypt.
 */
class AkunOwner extends Authenticatable
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'akun_owner';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nama_pemilik',
        'username',
        'password',
    ];

    /**
     * Kolom yang disembunyikan saat model diubah menjadi array atau JSON.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'waktu_masuk_terakhir' => 'datetime',
    ];
}
