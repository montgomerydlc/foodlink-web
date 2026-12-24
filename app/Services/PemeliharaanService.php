<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Pekerjaan rutin harian.
 */
class PemeliharaanService
{
    public function __construct(
        private readonly PesananService $pesanan,
        private readonly TopupService $topup,
    ) {
    }

    /** @return array<string, int> */
    public function jalankan(): array
    {
        return [
            'pesanan_dibatalkan' => $this->pesanan->batalkanYangKedaluwarsa(maks: 50),
            'topup_ditutup' => $this->topup->tutupYangKedaluwarsa(maks: 50),
            'token_dihapus' => $this->hapusTokenKedaluwarsa(),
            'cache_dihapus' => DB::table('cache')->where('expiration', '<', now()->getTimestamp())->delete(),
        ];
    }

    private function hapusTokenKedaluwarsa(): int
    {
        $menit = config('sanctum.expiration');

        return $menit ? PersonalAccessToken::where('created_at', '<', now()->subMinutes($menit))->delete() : 0;
    }
}
