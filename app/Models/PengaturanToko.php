<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model PengaturanToko.
 * Menyimpan status buka atau tutup setiap outlet, dipakai halaman Pesanan
 * untuk menonaktifkan outlet yang sedang tutup. Nama dan telepon outlet
 * dibaca dari model Lokasi agar cukup satu sumber kebenaran.
 */
class PengaturanToko extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'pengaturan_toko';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'kode_outlet',
        'status',
    ];

    /**
     * Relasi ke data lokasi tempat outlet ini berada.
     */
    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'kode_outlet', 'username_admin');
    }

    /**
     * Scope untuk mengambil hanya outlet yang berstatus buka.
     */
    public function scopeBuka($query)
    {
        return $query->where('status', 'buka');
    }

    /**
     * Peta status toko dengan kode_outlet sebagai kunci.
     * Dipakai halaman pesanan konsumen untuk memeriksa status seluruh outlet.
     *
     * @return array<string, string>
     */
    public static function petaStatus(): array
    {
        return static::query()->pluck('status', 'kode_outlet')->toArray();
    }

    /**
     * Status dan nama setiap outlet untuk endpoint pemantauan halaman pesanan.
     *
     * @return array<string, array<string, string>>
     */
    public static function petaStatusLengkap(): array
    {
        return static::query()
            ->with('lokasi:id,username_admin,nama')
            ->get()
            ->mapWithKeys(fn (self $toko) => [$toko->kode_outlet => [
                'nama_outlet' => (string) ($toko->lokasi?->nama ?? ''),
                'status' => $toko->status,
            ]])
            ->all();
    }
}
