<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Laporan;
use App\Models\Mitra;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LaporanController extends Controller
{
    /**
     * Melaporkan toko (mitra_id) atau produk (produk_id) ke admin
     * Endpoint: POST /api/laporan
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'produk_id' => 'nullable|integer|required_without:mitra_id',
            'mitra_id' => 'nullable|integer|required_without:produk_id',
            'alasan' => ['required', Rule::in(array_keys(config('foodlink.alasan_laporan')))],
            'keterangan' => 'nullable|string|max:1000|required_if:alasan,lainnya',
        ], [
            'alasan.required' => 'Pilih alasan laporannya dulu.',
            'keterangan.required_if' => 'Jelaskan masalahnya pada kolom keterangan.',
        ]);

        // Produk yang baru saja ditarik atau dihapus mitra tetap boleh dilaporkan.
        $produk = isset($data['produk_id']) ? Produk::withTrashed()->find($data['produk_id']) : null;
        $mitra = Mitra::find($produk?->mitra_id ?? $data['mitra_id'] ?? null);

        if (! $mitra || (isset($data['produk_id']) && ! $produk)) {
            throw new AturanBisnisException('Toko atau produk yang dilaporkan tidak ditemukan.', 404);
        }

        $pembeli = $request->user();
        $sasaran = ['user_id' => $pembeli->user_id, 'mitra_id' => $mitra->mitra_id, 'produk_id' => $produk?->produk_id];

        DB::transaction(function () use ($pembeli, $sasaran, $produk, $data) {
            // Dikunci supaya dua ketukan bersamaan tidak menghasilkan dua laporan.
            $pembeli->newQuery()->lockForUpdate()->find($pembeli->user_id);

            if (Laporan::menunggu()->where($sasaran)->exists()) {
                throw new AturanBisnisException('Anda sudah melaporkan ini. Laporannya sedang diperiksa admin.', 409);
            }

            Laporan::create($sasaran + [
                'nama_produk' => $produk?->nama_produk,
                'alasan' => $data['alasan'],
                'keterangan' => $data['keterangan'] ?? null,
            ]);
        });

        return response()->json(['message' => 'Terima kasih, laporan Anda sudah diterima dan akan diperiksa admin.'], 201);
    }
}
