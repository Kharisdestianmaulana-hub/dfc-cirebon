<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model NotifikasiKeluar.
 *
 * Satu baris adalah satu pemberitahuan yang keluar dari sistem ke pedagang,
 * baik yang benar-benar dikirim lewat gateway maupun yang masih berupa tautan
 * WhatsApp siap kirim dari panel.
 */
class NotifikasiKeluar extends Model
{
    protected $table = 'notifikasi_keluar';

    public const PERLU_TAUTAN = 'Perlu Tautan';

    public const TERKIRIM = 'Terkirim';

    public const GAGAL = 'Gagal';

    public const TIDAK_AKTIF = 'Tidak Aktif';

    protected $fillable = [
        'kanal',
        'kode_outlet',
        'tujuan',
        'judul',
        'isi',
        'status',
        'tautan',
        'pesanan',
        'waktu_kirim',
    ];

    protected $casts = [
        'waktu_kirim' => 'datetime',
    ];
}
