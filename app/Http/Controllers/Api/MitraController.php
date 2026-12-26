<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Support\Terjual;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class MitraController extends Controller
{
    /**
     * Daftar toko yang sedang bisa menerima pesanan. Jarak dihitung di ponsel dari
     * latitude dan longitude toko, jadi lokasi pembeli tidak pernah dikirim ke server.
     * Endpoint: GET /api/mitra
     */
    public function index(): JsonResponse
    {
        $daftar = $this->toko()->orderBy('nama_mitra')->limit(config('foodlink.maks_daftar'))->get();
        $terjual = Terjual::perMitra($daftar->modelKeys());

        return response()->json($daftar->map(
            fn (Mitra $mitra) => $this->format($mitra, $terjual[$mitra->mitra_id] ?? 0)
        ));
    }

    /**
     * Isi header halaman toko
     * Endpoint: GET /api/mitra/{id}
     */
    public function show(int $id): JsonResponse
    {
        $mitra = $this->toko()->with('kategoriUsaha')->find($id)
            ?? throw new AturanBisnisException('Toko ini sedang tidak bisa menerima pesanan.', 404);

        return response()->json($this->format($mitra, Terjual::perMitra([$id])[$id] ?? 0) + [
            'kategori' => $mitra->kategoriUsaha?->nama_kategori,
        ]);
    }

    private function toko(): Builder
    {
        return Mitra::aktifDanTerverifikasi()->withAvg('ulasan', 'rating')->withCount('ulasan');
    }

    private function format(Mitra $mitra, int $terjual): array
    {
        return [
            'mitra_id' => $mitra->mitra_id,
            'nama_mitra' => $mitra->nama_mitra,
            'alamat' => $mitra->alamat,
            'latitude' => $mitra->latitude,
            'longitude' => $mitra->longitude,
            'deskripsi' => $mitra->deskripsi,
            'telepon' => $mitra->nomor_telepon,
            'jam_buka' => $mitra->jam_buka,
            'jam_tutup' => $mitra->jam_tutup,
            'status_verifikasi' => $mitra->status_verifikasi,
            'logo_mitra' => $mitra->urlLogo(),
            'foto_header' => $mitra->urlHeader(),
            // null selama belum ada ulasan, supaya aplikasi tidak menampilkan angka karangan.
            'rating' => $mitra->ulasan_avg_rating === null ? null : round((float) $mitra->ulasan_avg_rating, 1),
            'jumlah_ulasan' => (int) $mitra->ulasan_count,
            'terjual' => $terjual,
            'created_at' => Waktu::api($mitra->created_at),
        ];
    }
}
