<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model StokGudang.
 * Menyimpan master stok bahan baku pada gudang pusat.
 * Barang tanpa pemilik adalah barang milik pusat yang dapat dilihat semua mitra.
 */
class StokGudang extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'stok_gudang';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'mitra_username',
        'kategori',
        'nama_barang',
        'stok',
        'satuan',
    ];

    /**
     * Batas stok dianggap kritis, dipakai untuk badge status dan dashboard.
     */
    public const BATAS_KRITIS = 10;

    /**
     * Relasi ke akun mitra pemilik barang, bila barang ini titipan mitra.
     */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(AkunMitra::class, 'mitra_username', 'username');
    }

    /**
     * Barang mana yang boleh dilihat seorang mitra.
     *
     * Tanpa pembatasan ini, satu akun mitra dapat membaca seluruh isi gudang
     * milik mitra lain lewat halaman maupun endpoint JSON-nya.
     */
    public function scopeUntukMitra($query, ?string $username)
    {
        return $query->where(function ($q) use ($username) {
            $q->whereNull('mitra_username');

            if ($username !== null && $username !== '') {
                $q->orWhere('mitra_username', $username);
            }
        });
    }

    /**
     * Scope untuk menyaring barang dengan stok kritis.
     */
    public function scopeKritis($query)
    {
        return $query->where('stok', '<', self::BATAS_KRITIS);
    }

    /**
     * Accessor penanda apakah stok barang ini kritis.
     */
    public function getKritisAttribute(): bool
    {
        return (int) $this->stok < self::BATAS_KRITIS;
    }

    /**
     * Accessor penanda apakah barang ini milik pusat, bukan titipan mitra.
     */
    public function getMilikPusatAttribute(): bool
    {
        return trim((string) $this->mitra_username) === '';
    }

    /**
     * Nama pemilik barang untuk dipakai pada tabel.
     */
    public function getPemilikTampilAttribute(): string
    {
        if ($this->milik_pusat) {
            return 'Gudang Pusat';
        }

        return $this->mitra?->nama_mitra ?: $this->mitra_username;
    }

    /**
     * Label kategori untuk daftar dropdown dan badge.
     */
    public function getKategoriTampilAttribute(): string
    {
        return trim((string) $this->kategori) === '' ? 'Tanpa Kategori' : $this->kategori;
    }
}
