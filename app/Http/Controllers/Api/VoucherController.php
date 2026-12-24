<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MitraVoucher;
use App\Services\VoucherService;
use App\Support\Waktu;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    /**
     * Mengambil daftar voucher aktif untuk pembeli
     */
    public function index(Request $request)
    {
        $data = $request->validate(['mitra_id' => 'nullable|integer']);

        $vouchers = MitraVoucher::berlaku()
            ->with(['mitra:mitra_id,nama_mitra,logo_mitra', 'produk:produk_id,nama_produk'])
            ->whereHas('mitra', fn ($mitra) => $mitra->aktifDanTerverifikasi())
            ->when($data['mitra_id'] ?? null, fn ($q, $id) => $q->where('mitra_id', $id))
            ->latest()
            ->limit(config('foodlink.maks_daftar'))
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar voucher berhasil diambil',
            'data' => $vouchers->map(fn (MitraVoucher $voucher) => $this->bentuk($voucher)),
        ]);
    }

    /**
     * Mengecek & memvalidasi kode voucher. Total akhirnya tetap dihitung ulang saat checkout.
     */
    public function cekVoucher(Request $request, VoucherService $layanan)
    {
        $data = $request->validate([
            'kode_voucher' => 'required|string|max:50',
            'mitra_id' => 'required|integer',
            'total_belanja' => 'nullable|numeric|min:0|max:99999999',
        ]);

        $voucher = $layanan->cari($data['kode_voucher'], (int) $data['mitra_id']);

        $potongan = 0;
        if (isset($data['total_belanja'])) {
            $total = (int) round($data['total_belanja']);
            $layanan->pastikanMinimal($voucher, $total);
            $potongan = $layanan->potongan($voucher, $total);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voucher valid dan dapat digunakan',
            'data' => $this->bentuk($voucher->load(['mitra', 'produk'])) + ['nominal_potongan_dihitung' => $potongan],
        ]);
    }

    private function bentuk(MitraVoucher $voucher): array
    {
        return [
            'id' => $voucher->id,
            'mitra_id' => $voucher->mitra_id,
            'nama_voucher' => $voucher->nama_voucher,
            'kode_voucher' => $voucher->kode_voucher,
            'tipe_potongan' => $voucher->tipe_potongan,
            // Teks dengan dua desimal, sesuai yang dibaca aplikasi versi lama.
            'nilai_potongan' => number_format($voucher->nilai_potongan, 2, '.', ''),
            'alokasi' => $voucher->alokasi,
            'produk_id' => $voucher->produk_id,
            'minimal_belanja' => $voucher->minimal_belanja,
            'kuota' => $voucher->kuota,
            'sisa_kuota' => $voucher->sisaKuota(),
            'tanggal_mulai' => Waktu::api($voucher->tanggal_mulai),
            'tanggal_selesai' => Waktu::api($voucher->tanggal_selesai),
            'status' => $voucher->status,
            'mitra' => $voucher->mitra ? [
                'mitra_id' => $voucher->mitra->mitra_id,
                'nama_mitra' => $voucher->mitra->nama_mitra,
                'logo_mitra' => $voucher->mitra->urlLogo(),
            ] : null,
            'produk' => $voucher->produk?->only(['produk_id', 'nama_produk']),
        ];
    }
}
