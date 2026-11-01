<?php

namespace App\Models;

use App\Support\JejakIntegritas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Model LogAktivitas.
 * Menyimpan jejak aktivitas seluruh peran untuk halaman log pada panel owner.
 * Setiap baris dirantai memakai SHA-256 sehingga perubahan isi akan terlihat.
 */
class LogAktivitas extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang dipakai model ini.
     *
     * @var string
     */
    protected $table = 'log_aktivitas';

    /**
     * Kolom yang boleh diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'waktu',
        'pelaku',
        'peran',
        'alamat_ip',
        'pengguna_agent',
        'aksi',
        'detail',
        'tautan_sebelumnya',
        'sidik_jari',
    ];

    /**
     * Nama peran yang dikenal peladen.
     *
     * @var array<int, string>
     */
    public const PERAN_GUARD = ['owner', 'outlet', 'gudang', 'mitra'];

    /**
     * Konversi tipe kolom secara otomatis.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'waktu' => 'datetime',
    ];

    /**
     * Helper statis untuk mencatat satu baris log aktivitas.
     *
     * Peran, alamat IP, agen pengguna, dan sidik rantai diisi otomatis agar
     * setiap jalur penyimpanan log memakai bentuk yang sama.
     */
    public static function catat(string $pelaku, string $aksi, string $detail, ?string $peran = null): void
    {
        DB::transaction(function () use ($pelaku, $aksi, $detail, $peran) {
            // Kunci baris terakhir agar dua log bersamaan tidak merebut
            // tautan yang sama dan menghasilkan dua cabang rantai.
            $tautan = static::query()
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('sidik_jari');

            $waktu = now();

            static::query()->create([
                'waktu' => $waktu,
                'pelaku' => $pelaku,
                'peran' => $peran ?? static::peranAktif(),
                'alamat_ip' => self::alamatPengunjung(),
                'pengguna_agent' => Str::limit(trim((string) request()->userAgent()), 255, ''),
                'aksi' => $aksi,
                'detail' => $detail,
                'tautan_sebelumnya' => $tautan,
                'sidik_jari' => JejakIntegritas::hitung($tautan, $waktu->toDateTimeString(), $pelaku, $aksi, $detail),
            ]);
        });
    }

    /**
     * Tentukan peran pelaku, terutama dari area yang sedang dipanggil.
     *
     * Urutan segmen URI didahulukan karena satu peramban dapat menyimpan
     * lebih dari satu sesi peran sekaligus. Tanpa penanda area, sebuah tindakan
     * di panel outlet bisa saja tercatat sebagai milik owner hanya karena
     * guard owner diperiksa lebih dulu.
     */
    public static function peranAktif(): string
    {
        $area = request()?->segment(1);

        if (is_string($area) && in_array($area, self::PERAN_GUARD, true)) {
            return $area;
        }

        foreach (self::PERAN_GUARD as $peran) {
            if (Auth::guard($peran)->check()) {
                return $peran;
            }
        }

        return 'publik';
    }

    /**
     * Alamat IP pengunjung, atau null bila log ditulis dari baris perintah.
     */
    private static function alamatPengunjung(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        return request()->ip();
    }

    /**
     * Periksa apakah isi baris masih cocok dengan sidiknya.
     */
    public function sidikSah(?string $tautan = null): bool
    {
        $tautan ??= $this->tautan_sebelumnya;

        return $this->sidik_jari === JejakIntegritas::hitung(
            $tautan,
            optional($this->waktu)->toDateTimeString(),
            (string) $this->pelaku,
            (string) $this->aksi,
            (string) $this->detail,
        );
    }

    /**
     * Telusuri seluruh rantai dari baris pertama.
     *
     * @return array{total: int, putusnya: int, baris_pertama_rusak: int|null}
     */
    public static function periksaRantai(): array
    {
        $hasil = ['total' => 0, 'putusnya' => 0, 'baris_pertama_rusak' => null];
        $tautan = null;

        static::query()->orderBy('id')->chunkById(500, function ($baris) use (&$tautan, &$hasil) {
            foreach ($baris as $catatan) {
                $hasil['total']++;

                $cocok = $catatan->tautan_sebelumnya === $tautan && $catatan->sidikSah($tautan);

                if (! $cocok && $hasil['baris_pertama_rusak'] === null) {
                    $hasil['baris_pertama_rusak'] = $catatan->id;
                }

                $hasil['putusnya'] += $cocok ? 0 : 1;
                $tautan = $catatan->sidik_jari;
            }
        });

        return $hasil;
    }
}
