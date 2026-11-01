<?php

namespace App\Console\Commands;

use App\Models\LogAktivitas;
use Illuminate\Console\Command;

/**
 * Command audit:periksa.
 * Membuktikan rantai sidik log aktivitas tidak pernah diputus, baik oleh
 * kegagalan aplikasi maupun oleh tangan yang mengubah isi basis data.
 */
class PeriksaJejakAudit extends Command
{
    protected $signature = 'audit:periksa';

    protected $description = 'Periksa keutuhan rantai SHA-256 pada log aktivitas';

    public function handle(): int
    {
        $hasil = LogAktivitas::periksaRantai();

        if ($hasil['total'] === 0) {
            $this->warn('Belum ada satu pun catatan log aktivitas.');

            return self::SUCCESS;
        }

        if ($hasil['putusnya'] === 0) {
            $this->info('Rantai utuh: '.$hasil['total'].' baris log cocok dengan sidiknya.');

            return self::SUCCESS;
        }

        $this->error('Rantai rusak pada '.$hasil['putusnya'].' baris, dimulai dari baris #'.$hasil['baris_pertama_rusak'].':');
        $catatan = LogAktivitas::query()->find($hasil['baris_pertama_rusak']);

        if ($catatan) {
            $this->line('  waktu : '.$catatan->waktu);
            $this->line('  pelaku: '.$catatan->pelaku.' ('.($catatan->peran ?? '-').')');
            $this->line('  aksi  : '.$catatan->aksi);
            $this->line('  detail: '.$catatan->detail);
        }

        $this->line('Ubah, hapus, atau selip satu baris saja akan menghentikan rantai di titik ini.');

        return self::FAILURE;
    }
}
