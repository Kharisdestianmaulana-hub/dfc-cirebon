<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model ChatPesanan.
 *
 * Mewakili satu pesan dalam percakapan pesanan antara konsumen dan outlet.
 * Relasi ke TransaksiPesanan dihubungkan melalui kolom order_id, bukan id
 * bawaan, karena nomor pesanan itulah yang menjadi topik percakapan.
 */
class ChatPesanan extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'chat_pesanan';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'order_id',
        'pengirim',
        'pesan',
        'is_read',
        'waktu',
    ];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_read' => 'boolean',
        'waktu' => 'datetime',
    ];

    /**
     * Relasi ke pesanan induk.
     */
    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(TransaksiPesanan::class, 'order_id', 'order_id');
    }

    /**
     * Ruang lingkup pesan yang belum dibaca oleh pihak lawan bicara.
     */
    public function scopeBelumDibaca($query)
    {
        return $query->where('is_read', false);
    }

    /**
     * Accessor penanda apakah pesan berasal dari konsumen.
     */
    public function getDariKonsumenAttribute(): bool
    {
        return $this->pengirim === 'konsumen';
    }

    /**
     * Isi pesan yang aman ditampilkan sebagai HTML.
     *
     * Chat peninggalan sistem lama menyimpan markup di dalam kolom pesan,
     * sementara native mencetaknya apa adanya. Cara begitu membuat satu
     * konsumen iseng mampu menyisipkan skrip ke panel pedagang. Di sini
     * seluruh isi dibersihkan lebih dulu, lalu hanya tiga bentuk yang
     * dihidupkan kembali: ganti baris, teks tebal, dan gambar bukti bayar
     * beralamat http(s). Atribut apa pun pada tag gambar, termasuk onclick,
     * dibuang karena tag-nya disusun ulang dari nol.
     */
    public function getPesanAmanAttribute(): string
    {
        $pesan = e((string) $this->pesan);

        $pesan = preg_replace('/&lt;br\s*\/?&gt;/i', '<br>', $pesan);
        $pesan = preg_replace_callback(
            '/&lt;\/?(?:b|strong)&gt;/i',
            fn (array $cocok): string => str_contains($cocok[0], '/') ? '</strong>' : '<strong>',
            $pesan
        );
        $pesan = preg_replace(
            '/&lt;img\b.*?src=&#039;(https?:\/\/[^&]+)&#039;.*?&gt;/is',
            '<img src="$1" class="chat-img-zoomable" loading="lazy" alt="Bukti pembayaran">',
            $pesan
        );

        return $pesan;
    }
}
