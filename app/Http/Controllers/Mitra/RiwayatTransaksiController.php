<?php

namespace App\Http\Controllers\Mitra;

use App\Exceptions\AturanBisnisException;
use App\Exports\RiwayatTransaksiExport;
use App\Http\Controllers\Controller;
use App\Models\Transaksi;
use App\Services\PesananService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class RiwayatTransaksiController extends Controller
{
    /** Batas salah memasukkan kode per pesanan, supaya kodenya tidak bisa ditebak. */
    private const MAKS_SALAH_KODE = 5;

    public function __construct(private readonly PesananService $pesanan)
    {
    }

    /** Pesanan yang sudah selesai atau batal. */
    public function index(Request $request)
    {
        $transaksis = $this->daftar($request, [Transaksi::SELESAI, Transaksi::BATAL]);

        return view('mitra.riwayat.index', compact('transaksis'));
    }

    /** Pesanan lunas yang belum diambil. */
    public function index2(Request $request)
    {
        $transaksis = $this->daftar($request, [Transaksi::PAID, Transaksi::SIAP_DIAMBIL]);

        return view('mitra.pesanan.index', compact('transaksis'));
    }

    private function daftar(Request $request, array $status)
    {
        $cari = trim((string) $request->query('cari', ''));

        return Transaksi::where('mitra_id', Auth::guard('mitra')->id())
            ->whereIn('status_pemesanan', $status)
            ->when($cari !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereHas('user', fn (Builder $user) => $user->whereLike('nama_lengkap', "%{$cari}%"))
                ->orWhereHas('detailTransaksi.produk', fn (Builder $produk) => $produk->whereLike('nama_produk', "%{$cari}%"))
                ->orWhere(fn (Builder $q) => $q
                    // Kode pesanan yang belum diambil dirahasiakan, jadi tidak bisa dicari.
                    ->whereIn('status_pemesanan', [Transaksi::SELESAI, Transaksi::BATAL])
                    ->whereLike('kode_unik_pengambilan', "%{$cari}%"))))
            ->with('user', 'detailTransaksi.produk')
            ->orderByDesc('waktu_pemesanan')
            ->orderByDesc('transaksi_id')
            ->paginate(20)
            ->withQueryString();
    }

    // --- FUNGSI KONFIRMASI (PESANAN DIAMBIL PEMBELI) ---
    public function konfirmasi(Request $request, int $id)
    {
        $data = $request->validate(['kode' => 'required|string|max:50'], [
            'kode.required' => 'Masukkan kode pengambilan yang ditunjukkan pembeli.',
        ]);

        $kunci = "kode-ambil:{$id}";
        if (RateLimiter::tooManyAttempts($kunci, self::MAKS_SALAH_KODE)) {
            $menit = (int) ceil(RateLimiter::availableIn($kunci) / 60);

            return back()->with('error', "Terlalu banyak kode yang salah. Coba lagi dalam {$menit} menit.");
        }

        try {
            $this->pesanan->selesaikan($id, Auth::guard('mitra')->id(), $data['kode']);
        } catch (AturanBisnisException $e) {
            if ($e->status === 422) {
                RateLimiter::hit($kunci, 600);
            }

            return back()->with('error', $e->getMessage());
        }

        RateLimiter::clear($kunci);

        return redirect()->route('mitra.pesanan.index')
            ->with('success', 'Transaksi selesai. Saldo masuk ke dompet Anda.');
    }

    // --- FUNGSI BATALKAN (TOLAK PESANAN) ---
    public function batalkan(Request $request, int $id)
    {
        $data = $request->validate(['alasan' => 'nullable|string|max:150']);

        try {
            $refund = $this->pesanan->batalkanOlehMitra($id, Auth::guard('mitra')->id(), $data['alasan'] ?? null);
        } catch (AturanBisnisException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitra.pesanan.index')
            ->with('success', 'Transaksi dibatalkan. Poin dikembalikan penuh (' . number_format($refund, 0, ',', '.') . ') ke user.');
    }

    public function exportExcel()
    {
        try {
            // Membersihkan buffer output yang mungkin mengganggu PhpSpreadsheet (mencegah corrupt/500)
            if (ob_get_length() > 0) {
                ob_end_clean();
            }

            return Excel::download(
                new RiwayatTransaksiExport(Auth::guard('mitra')->id()),
                'riwayat_transaksi_mitra_' . date('Y-m-d') . '.xlsx'
            );
        } catch (Throwable $e) {
            Log::error('Ekspor riwayat transaksi gagal: ' . $e->getMessage(), ['exception' => $e]);

            return redirect()->route('mitra.riwayat.index')
                ->with('error', 'Berkas Excel gagal dibuat. Silakan coba lagi beberapa saat lagi.');
        }
    }
}
