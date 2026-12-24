<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BerkasSanggahan;
use App\Services\PemeliharaanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dipanggil Vercel Cron setiap hari (lihat vercel.json). Di server biasa pekerjaan yang
 * sama dijalankan lewat penjadwal Laravel di routes/console.php.
 */
class CronController extends Controller
{
    public function __invoke(Request $request, PemeliharaanService $pemeliharaan, BerkasSanggahan $berkas): JsonResponse
    {
        $rahasia = (string) config('foodlink.cron_secret');

        if ($rahasia === '' || ! hash_equals($rahasia, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Data tidak ditemukan.'], 404);
        }

        return response()->json($pemeliharaan->jalankan() + [
            'bukti_dienkripsi' => $berkas->amankanYangLama(maks: 20),
        ]);
    }
}
