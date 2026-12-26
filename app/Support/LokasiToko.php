<?php

namespace App\Support;

/**
 * Aturan titik toko di peta. Dibatasi wilayah Indonesia, sehingga lintang dan bujur
 * yang tertukar langsung ketahuan.
 */
class LokasiToko
{
    public const PESAN = [
        'latitude.required' => 'Tandai lokasi toko di peta dulu, supaya pembeli bisa menemukan toko terdekat.',
    ];

    /** @return array<string, list<string>> */
    public static function aturan(bool $wajib = false): array
    {
        return [
            'latitude' => [$wajib ? 'required' : 'nullable', 'required_with:longitude', 'numeric', 'between:-11.5,6.5'],
            // Selalu diisi berdua, jadi kewajibannya cukup diperiksa di latitude dan pesannya tidak muncul dua kali.
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:94.5,141.5'],
        ];
    }
}
