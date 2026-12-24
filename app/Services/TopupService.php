<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\MutasiPoin;
use App\Models\Setting;
use App\Models\TopupTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Isi ulang poin lewat Midtrans. 1 rupiah = 1 poin.
 */
class TopupService
{
    public const AWALAN = 'TOPUP-';

    public function __construct(
        private readonly MidtransService $midtrans,
        private readonly PoinService $poin,
    ) {
    }

    public function buat(User $user, int $jumlah): TopupTransaction
    {
        $topup = TopupTransaction::create([
            'topup_id' => self::AWALAN . $user->user_id . '-' . time() . '-' . strtoupper(Str::random(6)),
            'user_id' => $user->user_id,
            'amount' => $jumlah,
            'poin_didapat' => $jumlah,
            'status' => 'pending',
            'batas_bayar' => now()->addMinutes(max(5, (int) Setting::biaya()['batas_bayar_menit'])),
        ]);

        try {
            $tagihan = $this->midtrans->buatTagihan([
                'transaction_details' => ['order_id' => $topup->topup_id, 'gross_amount' => $jumlah],
                'customer_details' => array_filter([
                    'first_name' => $user->nama_lengkap,
                    'email' => $user->email,
                    'phone' => $user->nomor_telepon,
                ]),
                'item_details' => [[
                    'id' => 'POIN',
                    'price' => $jumlah,
                    'quantity' => 1,
                    'name' => 'Top Up ' . number_format($jumlah, 0, ',', '.') . ' Poin FoodLink',
                ]],
                'expiry' => PesananService::masaBerlaku($topup->batas_bayar),
            ]);
        } catch (Throwable $e) {
            Log::error("Tagihan top-up {$topup->topup_id} gagal dibuat: " . $e->getMessage());
            $topup->delete();

            throw new AturanBisnisException('Pembayaran sedang tidak bisa dibuat. Silakan coba lagi sebentar lagi.', 503);
        }

        $topup->update(['snap_token' => $tagihan['token'], 'redirect_url' => $tagihan['redirect_url']]);

        return $topup;
    }

    public function terapkanStatusMidtrans(TopupTransaction $topup, array $data): void
    {
        $status = $data['transaction_status'] ?? '';
        $lunas = $status === 'settlement'
            || ($status === 'capture' && ($data['fraud_status'] ?? 'accept') === 'accept');

        if ($lunas) {
            $this->terimaPembayaran($topup, $data);
        } elseif (in_array($status, ['expire', 'cancel'], true)) {
            TopupTransaction::whereKey($topup->topup_id)->where('status', 'pending')->update(['status' => 'failed']);
        }
    }

    private function terimaPembayaran(TopupTransaction $topup, array $data): void
    {
        DB::transaction(function () use ($topup, $data) {
            $topup = TopupTransaction::lockForUpdate()->findOrFail($topup->topup_id);

            // Poin hanya masuk sekali walaupun notifikasinya dikirim berulang. Top-up yang
            // sudah dianggap gagal tetap diproses, karena uangnya nyata sudah diterima.
            if ($topup->status === 'success') {
                return;
            }

            $jumlah = (int) round((float) ($data['gross_amount'] ?? 0));
            if ($jumlah !== $topup->amount) {
                Log::critical("Nominal top-up {$topup->topup_id} tidak cocok: diterima {$jumlah}, tagihan {$topup->amount}. Periksa manual.");

                return;
            }

            $user = User::lockForUpdate()->findOrFail($topup->user_id);
            $this->poin->ubah($user, $topup->poin_didapat, MutasiPoin::TOPUP, $topup->topup_id, 'Top up poin');

            $topup->update([
                'status' => 'success',
                'payment_gateway_ref' => $data['transaction_id'] ?? null,
                'dibayar_pada' => now(),
                'snap_token' => null,
                'redirect_url' => null,
            ]);
        }, 3);
    }

    /** Tanyakan statusnya langsung ke Midtrans, untuk notifikasi yang terlambat atau hilang. */
    public function sinkronkan(TopupTransaction $topup): TopupTransaction
    {
        if ($topup->status === 'pending') {
            $data = $this->midtrans->status($topup->topup_id);

            if ($data !== null) {
                $this->terapkanStatusMidtrans($topup, $data);
                $topup->refresh();
            }
        }

        return $topup;
    }

    /** @return int jumlah top-up yang ditutup karena tidak dibayar */
    public function tutupYangKedaluwarsa(?int $userId = null, int $maks = 200): int
    {
        $daftar = TopupTransaction::where('status', 'pending')
            ->where('batas_bayar', '<', now()->subMinutes(config('foodlink.toleransi_batas_bayar_menit')))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->orderBy('batas_bayar')
            ->limit($maks)
            ->get();

        $jumlah = 0;
        foreach ($daftar as $topup) {
            try {
                $this->sinkronkan($topup);
            } catch (Throwable $e) {
                Log::warning("Status top-up {$topup->topup_id} belum bisa dipastikan ke Midtrans: " . $e->getMessage());
                break;
            }

            if ($topup->status !== 'success') {
                TopupTransaction::whereKey($topup->topup_id)->where('status', 'pending')->update(['status' => 'failed']);
                $jumlah++;
            }
        }

        return $jumlah;
    }
}
