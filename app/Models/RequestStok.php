<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model RequestStok.
 * Menyimpan permintaan restock bahan baku dari outlet ke gudang pusat.
 */
class RequestStok extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'request_stok';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nama_outlet',
        'kode_outlet',
        'nama_barang',
        'stok_gudang_id',
        'jumlah',
        'satuan',
        'status',
        'alasan_tolak',
        'waktu_request',
    ];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'waktu_request' => 'datetime',
    ];

    /**
     * Nilai status permintaan yang sah.
     */
    public const STATUS_MENUNGGU = 'Pending';

    public const STATUS_DISETUJUI = 'Disetujui';

    public const STATUS_DITOLAK = 'Ditolak';

    /**
     * Daftar status permintaan yang sah.
     *
     * @var array<int, string>
     */
    public const STATUS = [self::STATUS_MENUNGGU, self::STATUS_DISETUJUI, self::STATUS_DITOLAK];

    /**
     * Scope untuk permintaan yang masih menunggu keputusan owner.
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_MENUNGGU);
    }

    /**
     * Penanda bahwa permintaan belum pernah diputus owner.
     */
    public function getMasihMenungguAttribute(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    /**
     * Relasi ke baris master stok gudang yang diminta.
     */
    public function barangGudang(): BelongsTo
    {
        return $this->belongsTo(StokGudang::class, 'stok_gudang_id');
    }
}
