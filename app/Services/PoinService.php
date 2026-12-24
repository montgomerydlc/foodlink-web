<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\MutasiPoin;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Semua perubahan saldo poin lewat sini supaya selalu ada catatannya.
 */
class PoinService
{
    /**
     * Wajib dipanggil di dalam transaksi database, dengan $user hasil lockForUpdate().
     */
    public function ubah(User $user, int $jumlah, string $tipe, ?string $referensi, string $keterangan): void
    {
        if ($jumlah === 0) {
            return;
        }

        $saldo = $user->poin_reward + $jumlah;

        if ($saldo < 0) {
            throw new AturanBisnisException(sprintf(
                'Poin tidak cukup. Dibutuhkan %s, dimiliki %s.',
                number_format(abs($jumlah), 0, ',', '.'),
                number_format($user->poin_reward, 0, ',', '.')
            ));
        }

        $user->forceFill(['poin_reward' => $saldo])->save();

        MutasiPoin::create([
            'user_id' => $user->user_id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'saldo_sesudah' => $saldo,
            'referensi' => $referensi,
            'keterangan' => Str::limit($keterangan, 250),
        ]);
    }
}
