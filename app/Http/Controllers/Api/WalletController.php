<?php
// app/Http/Controllers/Api/WalletController.php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TopupTransaction;
use App\Services\MidtransService;
use App\Services\TopupService;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class WalletController extends Controller
{
    public function __construct(
        private readonly TopupService $topup,
        private readonly MidtransService $midtrans,
    ) {
    }

    /**
     * Meminta Top-Up Poin (Dibayar pakai Midtrans)
     * Endpoint: POST /api/wallet/topup
     */
    public function requestTopup(Request $request)
    {
        $batas = config('foodlink.topup');

        $request->validate([
            'amount' => ['required', 'integer', 'min:' . $batas['minimal'], 'max:' . $batas['maksimal']],
        ], [
            'amount.min' => 'Top up minimal Rp ' . number_format($batas['minimal'], 0, ',', '.') . '.',
            'amount.max' => 'Top up maksimal Rp ' . number_format($batas['maksimal'], 0, ',', '.') . ' sekali transaksi.',
        ]);

        $topup = $this->topup->buat($request->user(), (int) $request->input('amount'));

        return response()->json([
            'message' => 'Token pembayaran berhasil dibuat',
            'payment_token' => $topup->snap_token,
        ] + $this->bentuk($topup));
    }

    /**
     * Riwayat top up milik pengguna
     * Endpoint: GET /api/wallet/topup
     */
    public function riwayatTopup(Request $request)
    {
        $this->topup->tutupYangKedaluwarsa($request->user()->user_id, 3);

        return response()->json(
            $request->user()->topups()->latest()->paginate(15)->through(fn ($topup) => $this->bentuk($topup))
        );
    }

    /**
     * Status satu top up. Bila masih menunggu, statusnya ditanyakan langsung ke Midtrans.
     * Endpoint: GET /api/wallet/topup/{topupId}
     */
    public function statusTopup(Request $request, string $topupId)
    {
        $topup = $request->user()->topups()->find($topupId);

        if (! $topup) {
            return response()->json(['message' => 'Top up tidak ditemukan'], 404);
        }

        try {
            $topup = $this->topup->sinkronkan($topup);
        } catch (Throwable $e) {
            Log::warning("Status top up {$topupId} belum bisa ditanyakan ke Midtrans: " . $e->getMessage());
        }

        return response()->json($this->bentuk($topup) + [
            'poin_sekarang' => $request->user()->fresh()->poin_reward,
        ]);
    }

    /**
     * Catatan keluar masuk poin
     * Endpoint: GET /api/wallet/mutasi
     */
    public function mutasi(Request $request)
    {
        return response()->json(
            $request->user()->mutasiPoin()->latest('mutasi_id')->paginate(20)->through(fn ($mutasi) => [
                'id' => $mutasi->mutasi_id,
                'tipe' => $mutasi->tipe,
                'jumlah' => $mutasi->jumlah,
                'saldo_sesudah' => $mutasi->saldo_sesudah,
                'referensi' => $mutasi->referensi,
                'keterangan' => $mutasi->keterangan,
                'waktu' => Waktu::api($mutasi->created_at),
            ])
        );
    }

    private function bentuk(TopupTransaction $topup): array
    {
        $menunggu = $topup->status === 'pending';

        return [
            'topup_id' => $topup->topup_id,
            'jumlah' => $topup->amount,
            'poin_didapat' => $topup->poin_didapat,
            'status' => $topup->status,
            'waktu' => Waktu::api($topup->created_at),
            'batas_bayar' => $menunggu ? Waktu::api($topup->batas_bayar) : null,
            'sisa_detik' => $menunggu ? Waktu::sisaDetik($topup->batas_bayar) : null,
            'snap_token' => $menunggu ? $topup->snap_token : null,
            'redirect_url' => $menunggu ? $topup->redirect_url : null,
            'midtrans' => $menunggu ? $this->midtrans->infoKlien() : null,
        ];
    }
}
