<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;

/**
 * Satu-satunya tempat yang berbicara dengan Midtrans.
 */
class MidtransService
{
    public function __construct()
    {
        Config::$serverKey = $this->kunciServer();
        Config::$isProduction = $this->modeProduksi();
        Config::$isSanitized = true;
        Config::$is3ds = true;
        // Tanpa batas waktu, gangguan di Midtrans membuat permintaan pembeli menggantung.
        // CURLOPT_HTTPHEADER wajib ada karena pustaka Midtrans membacanya langsung.
        Config::$curlOptions = [
            CURLOPT_HTTPHEADER => [],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ];
    }

    private function kunciServer(): string
    {
        return (string) config('services.midtrans.server_key');
    }

    public function modeProduksi(): bool
    {
        return (bool) config('services.midtrans.is_production');
    }

    /** Data yang dibutuhkan aplikasi untuk membuka halaman bayar. Client key memang bersifat publik. */
    public function infoKlien(): array
    {
        return [
            'client_key' => config('services.midtrans.client_key'),
            'is_production' => $this->modeProduksi(),
        ];
    }

    /**
     * @return array{token: string, redirect_url: ?string}
     *
     * @throws Exception
     */
    public function buatTagihan(array $params): array
    {
        $hasil = Snap::createTransaction($params);

        if (empty($hasil->token)) {
            throw new Exception('Midtrans tidak mengembalikan token pembayaran.');
        }

        return ['token' => $hasil->token, 'redirect_url' => $hasil->redirect_url ?? null];
    }

    /**
     * Batalkan tagihan agar tidak bisa dibayar lagi. Kegagalannya tidak menggagalkan proses
     * di sini: bila tagihan tetap terbayar, uangnya dikembalikan sebagai poin.
     */
    public function batalkanTagihan(string $orderId): void
    {
        try {
            Transaction::cancel($orderId);
        } catch (Exception $e) {
            // 404 wajar: pembeli belum memilih metode bayar, jadi belum ada transaksi di Midtrans.
            if ($e->getCode() !== 404) {
                Log::warning("Tagihan Midtrans {$orderId} gagal dibatalkan: " . $e->getMessage());
            }
        }
    }

    /**
     * Status terkini langsung dari Midtrans, null bila belum ada transaksinya.
     *
     * @throws Exception bila Midtrans tidak bisa dihubungi
     */
    public function status(string $orderId): ?array
    {
        try {
            $hasil = json_decode(json_encode(Transaction::status($orderId)), true);
        } catch (Exception $e) {
            if ($e->getCode() === 404) {
                return null;
            }

            throw $e;
        }

        return is_array($hasil) && isset($hasil['transaction_status']) ? $hasil : null;
    }

    /** Hanya Midtrans yang memegang server key, jadi hanya Midtrans yang bisa membuat tanda tangan ini. */
    public function tandaTanganSah(array $payload): bool
    {
        $kunci = $this->kunciServer();
        $tanda = $payload['signature_key'] ?? null;

        if ($kunci === '' || ! is_string($tanda)) {
            return false;
        }

        foreach (['order_id', 'status_code', 'gross_amount'] as $field) {
            if (! isset($payload[$field]) || ! is_scalar($payload[$field])) {
                return false;
            }
        }

        $seharusnya = hash('sha512', $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $kunci);

        return hash_equals($seharusnya, $tanda);
    }
}
