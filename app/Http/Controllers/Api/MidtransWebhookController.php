<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TopupTransaction;
use App\Models\Transaksi;
use App\Services\MidtransService;
use App\Services\PesananService;
use App\Services\TopupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Penerima notifikasi Midtrans untuk pesanan DAN top-up.
 *
 * Dashboard Midtrans hanya menyediakan satu alamat notifikasi, jadi kedua alamat lama
 * (/api/transaksi/midtrans-callback dan /api/payment/webhook) sama-sama mengarah ke sini.
 *
 * Kode jawaban penting: selain 2xx, Midtrans akan mengirim ulang notifikasinya. Karena itu
 * kesalahan di server ini dibiarkan menjadi 500 supaya pembayaran tidak hilang diam-diam.
 */
class MidtransWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        MidtransService $midtrans,
        PesananService $pesanan,
        TopupService $topup,
    ): JsonResponse {
        if ($request->isMethod('get')) {
            return response()->json(['message' => 'Endpoint Webhook Midtrans Aktif. Menunggu POST request.']);
        }

        $data = $request->json()->all() ?: $request->post();
        $orderId = $data['order_id'] ?? null;

        // Tombol "Test" di dashboard Midtrans. Tidak ada data yang diubah.
        if (! is_string($orderId) || $orderId === '' || str_starts_with($orderId, 'payment_notif_test')) {
            return response()->json(['message' => 'Uji notifikasi diterima.']);
        }

        if (! $midtrans->tandaTanganSah($data)) {
            Log::warning('Notifikasi Midtrans ditolak karena tanda tangan tidak sah.', [
                'order_id' => mb_substr($orderId, 0, 100),
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Tanda tangan tidak sah.'], 403);
        }

        if (str_starts_with($orderId, TopupService::AWALAN)) {
            $tagihan = TopupTransaction::find($orderId);
            $tagihan && $topup->terapkanStatusMidtrans($tagihan, $data);
        } else {
            $tagihan = Transaksi::where('kode_pemesanan', $orderId)
                ->orWhere('kode_unik_pengambilan', $orderId)
                ->first();
            $tagihan && $pesanan->terapkanStatusMidtrans($tagihan, $data);
        }

        if (! $tagihan) {
            // Sah tetapi tidak dikenal, misalnya tagihan dari lingkungan lain dengan kunci yang sama.
            Log::warning("Notifikasi Midtrans untuk {$orderId} tidak cocok dengan data mana pun.");
        }

        return response()->json(['message' => 'Notifikasi berhasil diproses.']);
    }
}
