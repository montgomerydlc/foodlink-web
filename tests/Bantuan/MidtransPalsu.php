<?php

namespace Tests\Bantuan;

use App\Services\MidtransService;
use Exception;

/**
 * Pengganti Midtrans untuk tes. Pemeriksaan tanda tangannya tetap yang asli.
 */
class MidtransPalsu extends MidtransService
{
    /** @var array<string, array> parameter tagihan per order_id */
    public array $tagihan = [];

    /** @var array<int, string> */
    public array $dibatalkan = [];

    /** @var array<string, array> jawaban untuk pertanyaan status, per order_id */
    public array $statusTersimpan = [];

    public bool $mati = false;

    public function buatTagihan(array $params): array
    {
        $this->pastikanHidup();

        $orderId = $params['transaction_details']['order_id'];
        $this->tagihan[$orderId] = $params;

        return ['token' => "token-{$orderId}", 'redirect_url' => "https://midtrans.uji/{$orderId}"];
    }

    public function batalkanTagihan(string $orderId): void
    {
        $this->dibatalkan[] = $orderId;
    }

    public function status(string $orderId): ?array
    {
        $this->pastikanHidup();

        return $this->statusTersimpan[$orderId] ?? null;
    }

    /** Notifikasi lengkap dengan tanda tangan yang sah. */
    public static function notifikasi(string $orderId, string $status, int $jumlah, array $tambahan = []): array
    {
        $data = $tambahan + [
            'order_id' => $orderId,
            'transaction_status' => $status,
            'transaction_id' => 'mid-' . $orderId,
            'status_code' => $status === 'pending' ? '201' : '200',
            'gross_amount' => $jumlah . '.00',
            'payment_type' => 'bank_transfer',
        ];
        $data['signature_key'] ??= hash('sha512', $data['order_id'] . $data['status_code'] . $data['gross_amount'] . config('services.midtrans.server_key'));

        return $data;
    }

    private function pastikanHidup(): void
    {
        if ($this->mati) {
            throw new Exception('Midtrans tidak bisa dihubungi.', 500);
        }
    }
}
