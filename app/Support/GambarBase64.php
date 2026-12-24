<?php

namespace App\Support;

use Illuminate\Http\Response;

/**
 * Foto lama yang tersimpan langsung di database sebagai teks "data:image/...;base64,...".
 */
class GambarBase64
{
    public static function respons(string $isi): ?Response
    {
        // SVG sengaja tidak dilayani: isinya bisa berupa skrip yang berjalan di domain ini.
        if (! preg_match('#^data:(image/(?:jpe?g|png|gif|webp));base64,(.+)$#s', $isi, $bagian)) {
            return null;
        }

        return response(base64_decode($bagian[2]), 200, [
            'Content-Type' => $bagian[1],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
