<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\AiChatSession;
use App\Models\MutasiPoin;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class AkunService
{
    /** Sama untuk email yang terdaftar maupun tidak, supaya tidak bisa dipakai mencari tahu siapa pelanggan kami. */
    public const PESAN_TAUTAN_RESET = 'Jika email tersebut terdaftar, tautan untuk mengatur ulang kata sandi sudah kami kirim. Periksa juga folder spam.';

    public function __construct(private readonly PoinService $poin)
    {
    }

    public function kirimTautanReset(string $email): void
    {
        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();

        if (! $user || ! $user->akunAktif()) {
            return;
        }

        $broker = Password::broker('users');

        try {
            $broker->sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            // Tanpa ini, permintaan ulang dalam 60 detik dianggap sudah terkirim.
            $broker->deleteToken($user);
            Log::error('Email atur ulang kata sandi gagal dikirim: ' . $e->getMessage());

            throw new AturanBisnisException('Email sedang tidak bisa dikirim. Silakan coba lagi beberapa saat lagi.', 503);
        }
    }

    /**
     * Hapus akun atas permintaan pemiliknya.
     *
     * Data pribadinya dihapus permanen, tetapi barisnya tetap ada karena riwayat pesanan
     * dibutuhkan untuk pembukuan mitra dan FoodLink.
     */
    public function hapus(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user = User::lockForUpdate()->findOrFail($user->user_id);

            $adaPesananAktif = $user->transaksi()
                ->whereIn('status_pemesanan', [Transaksi::PENDING, Transaksi::PAID, Transaksi::SIAP_DIAMBIL])
                ->exists();

            if ($adaPesananAktif) {
                throw new AturanBisnisException('Masih ada pesanan yang belum selesai. Selesaikan atau batalkan dulu sebelum menghapus akun.', 409);
            }

            $this->poin->ubah($user, -$user->poin_reward, MutasiPoin::PENYESUAIAN, null, 'Akun dihapus oleh pemiliknya');

            AiChatSession::where('user_type', 'user')->where('user_id', $user->user_id)->delete();
            DB::table('user_password_reset_tokens')->where('email', $user->email)->delete();
            $user->tokens()->delete();

            $user->forceFill([
                'nama_lengkap' => 'Pengguna Dihapus',
                'email' => "dihapus-{$user->user_id}@akun.invalid",
                'nomor_telepon' => null,
                'jenis_kelamin' => null,
                'foto_profil' => null,
                'password_hash' => Hash::make(Str::random(40)),
                'remember_token' => null,
                'status_akun' => 'Dihapus',
                'alasan_blokir' => null,
            ])->save();
        }, 3);
    }
}
