<?php

namespace App\Support;

/**
 * Menyembunyikan nilai rahasia sebelum data disimpan ke log aktivitas.
 */
class PenyensorData
{
    public const PENGGANTI = '[DISENSOR]';

    /** Potongan nama field yang nilainya tidak boleh tersimpan. */
    private const KUNCI_RAHASIA = ['password', 'kata_sandi', 'sandi', 'secret', 'token', 'signature', 'otp', 'pin', 'api_key'];

    private const PANJANG_MAKS = 500;

    /** $ringkas: teks panjang ikut dipotong supaya log tidak membengkak. */
    public static function sensor(array $data, bool $ringkas = true): array
    {
        foreach ($data as $kunci => $nilai) {
            if (is_string($kunci) && self::rahasia($kunci)) {
                $data[$kunci] = $nilai === null || $nilai === '' ? $nilai : self::PENGGANTI;
            } elseif (is_array($nilai)) {
                $data[$kunci] = self::sensor($nilai, $ringkas);
            } elseif (is_string($nilai) && str_starts_with($nilai, 'data:image')) {
                $data[$kunci] = '[BASE64_IMAGE_DATA]';
            } elseif ($ringkas && is_string($nilai) && mb_strlen($nilai) > self::PANJANG_MAKS) {
                $data[$kunci] = mb_substr($nilai, 0, self::PANJANG_MAKS) . '... [dipotong]';
            }
        }

        return $data;
    }

    private static function rahasia(string $kunci): bool
    {
        $kunci = strtolower($kunci);

        foreach (self::KUNCI_RAHASIA as $potongan) {
            // "pin" dan "otp" harus utuh supaya tidak ikut menyensor kata seperti "pinggir".
            $cocok = strlen($potongan) <= 3
                ? preg_match('/(^|_)' . $potongan . '($|_)/', $kunci) === 1
                : str_contains($kunci, $potongan);

            if ($cocok) {
                return true;
            }
        }

        return false;
    }
}
