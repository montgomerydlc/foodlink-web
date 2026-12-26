<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Berkas unggahan di penyimpanan bawaan (Supabase di server).
 */
class Berkas
{
    /** URL lengkap, karena aplikasi tidak bisa membuka alamat relatif. */
    public static function url(?string $jalur): ?string
    {
        if (! $jalur) {
            return null;
        }

        $url = Storage::url($jalur);

        return str_starts_with($url, 'http') ? $url : url($url);
    }

    /**
     * Berkas tidak bisa dikembalikan seperti isi database, jadi di dalam transaksi
     * penghapusannya menunggu sampai perubahannya benar-benar tersimpan.
     */
    public static function hapus(?string $jalur): void
    {
        // Gambar lama tersimpan langsung di database sebagai base64, jadi tidak punya berkas.
        if (! $jalur || str_starts_with($jalur, 'data:image')) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => Storage::delete($jalur)));
    }
}
