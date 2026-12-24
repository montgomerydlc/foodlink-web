<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use App\Services\MidtransService;
use App\Services\PesananService;
use App\Support\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pesanan dari sisi pembeli. Aturan mainnya ada di App\Services\PesananService,
 * di sini hanya menerima permintaan dan membentuk jawaban untuk aplikasi.
 */
class TransaksiController extends Controller
{
    public function __construct(
        private readonly PesananService $pesanan,
        private readonly MidtransService $midtrans,
    ) {
    }

    // =========================================================================
    // 0. PRATINJAU BIAYA (dipakai layar pembayaran sebelum memesan)
    // =========================================================================
    public function hitung(Request $request): JsonResponse
    {
        [$items, $kodeVoucher] = $this->validasiKeranjang($request);

        $pesanVoucher = null;
        try {
            $hitungan = $this->pesanan->hitung($items, $kodeVoucher);
        } catch (AturanBisnisException $e) {
            if ($kodeVoucher === null) {
                throw $e;
            }
            // Total tanpa voucher tetap perlu tampil. Bila keranjangnya yang bermasalah,
            // perhitungan ulang ini akan menolak dengan alasannya sendiri.
            $hitungan = $this->pesanan->hitung($items);
            $pesanVoucher = $e->getMessage();
        }

        return response()->json([
            'rincian_biaya' => [
                'total_produk' => $hitungan['total_produk'],
                'potongan_voucher' => $hitungan['potongan_voucher'],
                'biaya_ppn' => $hitungan['biaya_ppn'],
                'biaya_layanan' => $hitungan['biaya_layanan'],
                'total_bayar' => $hitungan['total_bayar'],
            ],
            'kode_voucher' => $hitungan['voucher']?->kode_voucher,
            'pesan_voucher' => $pesanVoucher,
            'poin_saya' => $request->user()->poin_reward,
        ]);
    }

    // =========================================================================
    // 1. CHECKOUT DENGAN POIN
    // =========================================================================
    public function checkoutPoin(Request $request): JsonResponse
    {
        [$items, $kodeVoucher] = $this->validasiKeranjang($request);
        $pesanan = $this->pesanan->buatDenganPoin($request->user(), $items, $kodeVoucher);

        return $this->jawabanCheckout($pesanan, 'Pembayaran dengan poin berhasil');
    }

    // =========================================================================
    // 2. CHECKOUT DENGAN MIDTRANS (generate Snap Token)
    // =========================================================================
    public function checkout(Request $request): JsonResponse
    {
        [$items, $kodeVoucher] = $this->validasiKeranjang($request);
        $pesanan = $this->pesanan->buatDenganMidtrans($request->user(), $items, $kodeVoucher);

        return $this->jawabanCheckout($pesanan, 'Checkout berhasil');
    }

    /** @return array{0: array, 1: ?string} */
    private function validasiKeranjang(Request $request): array
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.produk_id' => 'required|integer',
            'items.*.jumlah' => 'required|integer|min:1|max:1000',
            'kode_voucher' => 'nullable|string|max:50',
        ], [], [
            'items' => 'keranjang',
            'items.*.produk_id' => 'produk',
            'items.*.jumlah' => 'jumlah',
        ]);

        return [$data['items'], $data['kode_voucher'] ?? null];
    }

    private function jawabanCheckout(Transaksi $pesanan, string $pesan): JsonResponse
    {
        return response()->json([
            'message' => $pesan,
            'transaksi_id' => $pesanan->kode_unik_pengambilan,
            'kode_transaksi' => $pesanan->kode_unik_pengambilan,
            'status' => $pesanan->status_pemesanan,
            'total_bayar' => $pesanan->total_harga,
        ] + $this->infoBayar($pesanan));
    }

    /** Semua yang dibutuhkan aplikasi untuk membuka halaman bayar. */
    private function infoBayar(Transaksi $pesanan): array
    {
        $menunggu = $pesanan->menungguMidtrans();

        return [
            'snap_token' => $menunggu ? $pesanan->snap_token : null,
            'redirect_url' => $menunggu ? $pesanan->redirect_url : null,
            // Teks ini dibaca apa adanya oleh aplikasi versi lama.
            'batas_bayar' => $menunggu ? $pesanan->batas_bayar?->translatedFormat('d M Y, H:i') : null,
            'batas_bayar_waktu' => $menunggu ? Waktu::api($pesanan->batas_bayar) : null,
            'sisa_detik' => $menunggu ? Waktu::sisaDetik($pesanan->batas_bayar) : null,
            'midtrans' => $menunggu ? $this->midtrans->infoKlien() : null,
        ];
    }

    // =========================================================================
    // 3. RIWAYAT TRANSAKSI
    // =========================================================================
    public function riwayat(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->bereskanKedaluwarsa($user->user_id);

        $daftar = Transaksi::where('user_id', $user->user_id)
            ->when($request->boolean('belum_diulas'), fn ($query) => $query
                ->where('status_pemesanan', Transaksi::SELESAI)
                ->whereDoesntHave('ulasan'))
            ->with(['detailTransaksi.produk', 'mitra', 'ulasan'])
            ->orderByDesc('waktu_pemesanan')
            ->orderByDesc('transaksi_id')
            ->paginate(15)
            ->through(function (Transaksi $pesanan) {
                $nama = $pesanan->detailTransaksi->map(fn ($detail) => $detail->produk?->nama_produk)->filter()->values();

                return [
                    'id' => $pesanan->transaksi_id,
                    'kode_transaksi' => $pesanan->kode_unik_pengambilan,
                    'total_harga' => $pesanan->total_harga,
                    'status' => match (true) {
                        in_array($pesanan->status_pemesanan, Transaksi::LUNAS, true) => 'SUKSES',
                        $pesanan->status_pemesanan === Transaksi::BATAL => 'GAGAL',
                        default => 'PENDING',
                    },
                    'status_pesanan' => $pesanan->status_pemesanan,
                    'created_at' => Waktu::tampil($pesanan->waktu_pemesanan),
                    'waktu' => Waktu::api($pesanan->waktu_pemesanan),
                    'mitra_nama' => $pesanan->mitra?->nama_mitra ?? 'Mitra Tidak Dikenal',
                    'detail_singkat' => $nama->isEmpty()
                        ? 'Item tidak tersedia'
                        : $nama->take(2)->implode(', ')
                            . ($nama->count() > 2 ? ', dll.' : '')
                            . ' (' . $pesanan->detailTransaksi->sum('jumlah') . ' item)',
                    'metode_pembayaran' => $pesanan->metode_pembayaran ?? '-',
                    'bisa_diulas' => $pesanan->status_pemesanan === Transaksi::SELESAI && $pesanan->ulasan === null,
                ];
            });

        return response()->json($daftar);
    }

    // =========================================================================
    // 4. DETAIL TRANSAKSI
    // =========================================================================
    public function show(Request $request, string $kode_transaksi): JsonResponse
    {
        $this->bereskanKedaluwarsa($request->user()->user_id);

        $pesanan = $this->cariMilikPengguna($request, $kode_transaksi);
        $pesanan->load(['detailTransaksi.produk', 'mitra', 'ulasan']);

        $produk = $pesanan->detailTransaksi->map(fn ($detail) => $detail->produk)->filter();
        $lunas = in_array($pesanan->status_pemesanan, Transaksi::LUNAS, true);

        return response()->json([
            'kode_transaksi' => $pesanan->kode_unik_pengambilan,
            // Hanya muncul setelah lunas: inilah bukti yang ditunjukkan ke toko.
            'kode_ambil' => $lunas ? ($pesanan->kode_ambil ?? $pesanan->kode_unik_pengambilan) : null,
            'status' => $pesanan->status_pemesanan,
            'metode_pembayaran' => $pesanan->metode_pembayaran ?? 'Poin',
            'mitra_id' => $pesanan->mitra_id,
            'mitra_nama' => $pesanan->mitra?->nama_mitra ?? 'Mitra',
            'alamat_mitra' => $pesanan->mitra?->alamat ?? '-',
            'telepon_mitra' => $pesanan->mitra?->nomor_telepon,
            'tanggal' => Waktu::tampil($pesanan->waktu_pemesanan, 'd F Y H:i'),
            'waktu' => Waktu::api($pesanan->waktu_pemesanan),
            // Bila berisi beberapa produk, waktu yang aman adalah irisannya.
            'waktu_ambil_mulai' => Waktu::api($produk->max('waktu_ambil_mulai')),
            'waktu_ambil_selesai' => Waktu::api($produk->min('waktu_ambil_selesai')),
            'waktu_diambil' => Waktu::api($pesanan->waktu_pengambilan),
            'alasan_batal' => $pesanan->alasan_batal,
            'va_number' => $pesanan->va_number,
            'payment_type' => $pesanan->payment_type,
            'bank' => $pesanan->bank,
            'kode_biller' => $pesanan->kode_biller,
            'bisa_dibatalkan' => $pesanan->status_pemesanan === Transaksi::PENDING,
            'bisa_diulas' => $pesanan->status_pemesanan === Transaksi::SELESAI && $pesanan->ulasan === null,
            'ulasan' => $pesanan->ulasan?->only(['rating', 'komentar']),

            'items' => $pesanan->detailTransaksi->map(fn (DetailTransaksi $detail) => [
                'produk_id' => $detail->produk_id,
                'nama_produk' => $detail->produk?->nama_produk ?? 'Produk dihapus',
                'qty' => $detail->jumlah,
                'harga' => $detail->harga_saat_transaksi,
                'subtotal' => $detail->jumlah * $detail->harga_saat_transaksi,
                'gambar' => $detail->produk?->urlFoto(),
                'waktu_ambil_mulai' => Waktu::api($detail->produk?->waktu_ambil_mulai),
                'waktu_ambil_selesai' => Waktu::api($detail->produk?->waktu_ambil_selesai),
            ]),

            'rincian_biaya' => [
                'total_produk' => $pesanan->total_harga_poin,
                'potongan_voucher' => $pesanan->potongan_voucher,
                'kode_voucher' => $pesanan->kode_voucher,
                'biaya_ppn' => $pesanan->biaya_ppn_user,
                'biaya_layanan' => $pesanan->biaya_layanan_user,
                'total_bayar' => $pesanan->total_harga,
            ],
        ] + $this->infoBayar($pesanan));
    }

    // =========================================================================
    // 5. CEK STATUS
    // =========================================================================

    /**
     * Dipanggil aplikasi setelah pembeli kembali dari halaman bayar. Bila pesanan masih
     * menunggu, Midtrans ditanya langsung sehingga tidak bergantung pada notifikasi.
     */
    public function cekStatus(Request $request, string $kode_transaksi): JsonResponse
    {
        $pesanan = $this->cariMilikPengguna($request, $kode_transaksi);

        if ($pesanan->menungguMidtrans() && Cache::add("cek-midtrans:{$pesanan->transaksi_id}", true, 5)) {
            try {
                $pesanan = $this->pesanan->sinkronkan($pesanan);
            } catch (Throwable $e) {
                Log::warning("Status {$kode_transaksi} belum bisa ditanyakan ke Midtrans: " . $e->getMessage());
            }
        }

        return response()->json([
            'status' => $pesanan->status_pemesanan,
            'kode_transaksi' => $pesanan->kode_unik_pengambilan,
            'total_harga' => $pesanan->total_harga,
            'alasan_batal' => $pesanan->alasan_batal,
            'sisa_detik' => $pesanan->menungguMidtrans() ? Waktu::sisaDetik($pesanan->batas_bayar) : null,
        ]);
    }

    // =========================================================================
    // 6. GANTI KE POIN & BATALKAN
    // =========================================================================

    /**
     * Ganti metode pembayaran dari Midtrans ke Poin
     */
    public function bayarDenganPoin(Request $request, string $kode_transaksi): JsonResponse
    {
        $pesanan = $this->pesanan->bayarDenganPoin($this->cariMilikPengguna($request, $kode_transaksi));

        return response()->json([
            'message' => 'Berhasil dibayar dengan poin',
            'status' => $pesanan->status_pemesanan,
            'kode_transaksi' => $pesanan->kode_unik_pengambilan,
        ]);
    }

    /**
     * Membatalkan transaksi yang masih berstatus Pending
     */
    public function batalkanTransaksi(Request $request, string $kode_transaksi): JsonResponse
    {
        $this->pesanan->batalkanOlehPembeli($this->cariMilikPengguna($request, $kode_transaksi));

        return response()->json(['message' => 'Transaksi berhasil dibatalkan', 'status' => Transaksi::BATAL]);
    }

    // =========================================================================
    // PEMBANTU
    // =========================================================================

    private function cariMilikPengguna(Request $request, string $kode): Transaksi
    {
        $pesanan = Transaksi::where('kode_unik_pengambilan', $kode)
            ->where('user_id', $request->user()->user_id)
            ->first();

        if (! $pesanan) {
            throw new AturanBisnisException('Transaksi tidak ditemukan', 404);
        }

        return $pesanan;
    }

    /** Vercel tidak punya proses latar, jadi pesanan pembeli ini dibereskan saat ia membukanya. */
    private function bereskanKedaluwarsa(int $userId): void
    {
        try {
            $this->pesanan->batalkanYangKedaluwarsa($userId, 3);
        } catch (Throwable $e) {
            Log::warning('Pesanan kedaluwarsa belum bisa dibereskan: ' . $e->getMessage());
        }
    }
}
