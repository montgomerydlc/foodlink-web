<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Bentuk waktu yang dikirim ke aplikasi Android: jam dinding WIB tanpa zona,
 * karena versi aplikasi yang sudah terpasang membacanya apa adanya.
 */
class Waktu
{
    public static function api(CarbonInterface|string|null $waktu): ?string
    {
        return self::carbon($waktu)?->format('Y-m-d H:i:s');
    }

    public static function iso(CarbonInterface|string|null $waktu): ?string
    {
        return self::carbon($waktu)?->toIso8601String();
    }

    /** Contoh: "24 Des 2026, 15:30". */
    public static function tampil(CarbonInterface|string|null $waktu, string $format = 'd M Y, H:i'): ?string
    {
        return self::carbon($waktu)?->translatedFormat($format);
    }

    /** Sisa waktu dihitung server supaya jam HP yang salah tidak berpengaruh. */
    public static function sisaDetik(CarbonInterface|string|null $waktu): ?int
    {
        $waktu = self::carbon($waktu);

        return $waktu === null ? null : max(0, (int) floor(now()->diffInSeconds($waktu, false)));
    }

    private static function carbon(CarbonInterface|string|null $waktu): ?CarbonInterface
    {
        if ($waktu === null || $waktu === '') {
            return null;
        }

        return $waktu instanceof CarbonInterface ? $waktu : Carbon::parse($waktu);
    }
}
