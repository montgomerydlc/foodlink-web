<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Penolakan yang wajar dan pesannya aman dibaca pengguna (stok habis, poin kurang, dst).
 * Kesalahan lain dicatat di log dan tidak pernah ditampilkan mentah.
 */
class AturanBisnisException extends RuntimeException
{
    public function __construct(string $pesan, public readonly int $status = 400)
    {
        parent::__construct($pesan);
    }
}
