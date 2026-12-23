<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model TransaksiPembayaran.
 *
 * Satu baris mewakili satu percobaan pembayaran atas satu pesanan. Pesanan
 * boleh memiliki beberapa baris (misalnya pembayaran gagal lalu dicoba lagi),
 * tetapi hanya satu yang boleh berada pada status Lunas.
 */
class TransaksiPembayaran extends Model
{
    protected $table = 'transaksi_pembayaran';

    /**
     * Status yang boleh ditulis ke tabel.
     *
     * @var list<string>
     */
    public const STATUS = ['Menunggu', 'Perlu Diperiksa', 'Lunas', 'Gagal', 'Refund'];

    public const MENUNGGU = 'Menunggu';

    public const PERLU_DIPERIKSA = 'Perlu Diperiksa';

    public const LUNAS = 'Lunas';

    public const GAGAL = 'Gagal';

    public const REFUND = 'Refund';

    protected $fillable = [
        'order_id',
        'kanal',
        'metode',
        'status',
        'jumlah',
        'referensi',
        'snap_token',
        'snap_redirect_url',
        'muatan',
        'waktu_diklaim',
        'waktu_verifikasi',
        'verifikasi_oleh',
    ];

    protected $casts = [
        'jumlah' => 'decimal:2',
        'waktu_diklaim' => 'datetime',
        'waktu_verifikasi' => 'datetime',
    ];

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(TransaksiPesanan::class, 'order_id', 'order_id');
    }

    /**
     * Rangkum status pembayaran sebuah pesanan untuk tampilan daftar.
     *
     * @param  array<int, string>  $nomorPesanan
     * @return array<string, self>
     */
    public static function petaTerbaru(array $nomorPesanan): array
    {
        if ($nomorPesanan === []) {
            return [];
        }

        return static::query()
            ->whereIn('order_id', $nomorPesanan)
            ->orderBy('id')
            ->get()
            ->keyBy('order_id')
            ->all();
    }
}
