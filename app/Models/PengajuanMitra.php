<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Model PengajuanMitra.
 * Menyimpan pengajuan kemitraan dari halaman publik form kemitraan.
 */
class PengajuanMitra extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'pengajuan_mitra';

    /**
     * Nilai status yang mungkin dipakai pada kolom status.
     */
    public const STATUS_MENUNGGU = 'Pending';

    public const STATUS_DISETUJUI = 'Disetujui';

    public const STATUS_DITOLAK = 'Ditolak';

    /**
     * Seluruh status sah, dipakai aturan validasi dan badge tampilan.
     *
     * @var array<int, string>
     */
    public const STATUS = [self::STATUS_MENUNGGU, self::STATUS_DISETUJUI, self::STATUS_DITOLAK];

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * Hanya kolom kiriman form publik yang daftar di sini. Status serta jejak
     * proses owner diisi satu per satu di controller supaya pengaju tidak bisa
     * menyetujui pengajuannya sendiri lewat tambahan field pada request.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nama',
        'whatsapp',
        'lokasi_usaha',
        'pesan',
        'tanggal',
    ];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tanggal' => 'datetime',
        'waktu_diproses' => 'datetime',
    ];

    /**
     * Ambil pengajuan yang belum diproses owner.
     */
    public function scopeMenunggu($query)
    {
        return $query->where('status', self::STATUS_MENUNGGU);
    }

    /**
     * Penanda apakah pengajuan ini masih menunggu keputusan owner.
     */
    public function getMasihDiprosesAttribute(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    /**
     * Nomor WhatsApp dalam format tampilan 628xxx -> 08xxx.
     */
    public function getNomorWaTampilAttribute(): string
    {
        return preg_replace('/^62/', '0', $this->whatsapp);
    }

    /**
     * Tautan deep-link WhatsApp untuk menghubungi calon mitra.
     */
    public function getTautanWaAttribute(): string
    {
        return 'https://wa.me/'.preg_replace('/\D/', '', $this->whatsapp);
    }
}
