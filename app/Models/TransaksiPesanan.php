<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model TransaksiPesanan.
 * Mewakili pesanan konsumen dari website, termasuk rincian item dalam JSON
 * dan status pengerjaan yang diperbarui karyawan outlet.
 */
class TransaksiPesanan extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'transaksi_pesanan';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'order_id',
        'nama_pemesan',
        'no_hp',
        'kode_outlet',
        'total_bayar',
        'metode_bayar',
        'detail_pesanan',
        'status_pesanan',
        'waktu_pesan',
    ];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'waktu_pesan' => 'datetime',
        'total_bayar' => 'decimal:2',
    ];

    /**
     * Daftar status pesanan yang sah, dipakai untuk validasi perubahan status.
     *
     * @var array<int, string>
     */
    public const STATUS = [
        'Menunggu Konfirmasi',
        'Sedang Disiapkan',
        'Siap Diambil',
        'Selesai',
    ];

    /**
     * Ambil rincian item pesanan hasil decode kolom JSON.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getItemsAttribute(): array
    {
        $data = json_decode((string) $this->detail_pesanan, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Seluruh catatan pembayaran yang pernah dibuat untuk pesanan ini.
     */
    public function pembayaran(): HasMany
    {
        return $this->hasMany(TransaksiPembayaran::class, 'order_id', 'order_id');
    }

    /**
     * Apakah nomor HP yang dibawa pihak luar sama dengan nomor pemilik
     * pesanan. Perbandingan memakai angka murni supaya awalan 0, +62, dan
     * 62 tetap dikenali sebagai nomor yang sama.
     */
    public function cocokDenganNomor(string $nomorDiklaim): bool
    {
        $pemilik = self::angkaNomor((string) $this->no_hp);
        $pendatang = self::angkaNomor($nomorDiklaim);

        return $pemilik !== '' && $pendatang !== '' && hash_equals($pemilik, $pendatang);
    }

    /**
     * Kembalikan nomor dalam bentuk angka murni tanpa awalan negara.
     */
    private static function angkaNomor(string $nomor): string
    {
        $angka = preg_replace('/\D+/', '', $nomor) ?? '';

        if (str_starts_with($angka, '62')) {
            $angka = substr($angka, 2);
        }

        return ltrim($angka, '0');
    }

    /**
     * Scope untuk menyaring pesanan berdasarkan status.
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status_pesanan', $status);
    }

    /**
     * Scope untuk pesanan yang belum selesai.
     */
    public function scopeBelumSelesai($query)
    {
        return $query->where('status_pesanan', '!=', 'Selesai');
    }
}
