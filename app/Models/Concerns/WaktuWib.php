<?php

namespace App\Models\Concerns;

use DateTimeInterface;

/**
 * Bawaan Laravel mengirim waktu ke JSON dalam UTC. Aplikasi menampilkannya sebagai
 * jam dinding, jadi harus dikirim dalam WIB agar tidak meleset 7 jam.
 */
trait WaktuWib
{
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
