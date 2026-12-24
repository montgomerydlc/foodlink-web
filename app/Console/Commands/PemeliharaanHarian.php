<?php

namespace App\Console\Commands;

use App\Services\PemeliharaanService;
use Illuminate\Console\Command;

class PemeliharaanHarian extends Command
{
    protected $signature = 'foodlink:harian';

    protected $description = 'Batalkan pesanan dan top up yang lewat batas bayar, lalu bersihkan token dan cache lama';

    public function handle(PemeliharaanService $pemeliharaan): int
    {
        foreach ($pemeliharaan->jalankan() as $pekerjaan => $jumlah) {
            $this->line("{$pekerjaan}: {$jumlah}");
        }

        return self::SUCCESS;
    }
}
