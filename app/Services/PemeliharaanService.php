<?php

namespace App\Services;

use App\Models\Slider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use League\Flysystem\StorageAttributes;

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
            'gambar_slider_dihapus' => rescue(fn () => $this->hapusGambarSliderLama(maks: 50), 0),
        ];
    }

    /**
     * Gambar slider yang sudah diganti atau dihapus. Ditunggu sehari, karena beberapa menit setelah
     * diubah pun jaringan Vercel masih membagikan daftar slider yang lama ke aplikasi.
     */
    private function hapusGambarSliderLama(int $maks): int
    {
        $lama = collect(Storage::listContents('slider')->toArray())
            ->filter(fn (StorageAttributes $berkas) => $berkas->isFile() && $berkas->lastModified() < now()->subDay()->getTimestamp())
            ->map(fn (StorageAttributes $berkas) => $berkas->path())
            ->diff(Slider::pluck('gambar'))
            ->take($maks);
        Storage::delete($lama->all());

        return $lama->count();
    }

    private function hapusTokenKedaluwarsa(): int
    {
        $menit = config('sanctum.expiration');

        return $menit ? PersonalAccessToken::where('created_at', '<', now()->subMinutes($menit))->delete() : 0;
    }
}
