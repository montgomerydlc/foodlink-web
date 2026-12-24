<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Support\Waktu;

class MitraController extends Controller
{
    /**
     * Daftar toko yang sedang bisa menerima pesanan
     * Endpoint: GET /api/mitra
     */
    public function index()
    {
        $daftar = Mitra::aktifDanTerverifikasi()
            ->withAvg('ulasan', 'rating')
            ->withCount('ulasan')
            ->orderBy('nama_mitra')
            ->limit(config('foodlink.maks_daftar'))
            ->get();

        return response()->json($daftar->map(fn (Mitra $mitra) => [
            'mitra_id' => $mitra->mitra_id,
            'nama_mitra' => $mitra->nama_mitra,
            'alamat' => $mitra->alamat,
            'deskripsi' => $mitra->deskripsi,
            'telepon' => $mitra->nomor_telepon,
            'jam_buka' => $mitra->jam_buka,
            'jam_tutup' => $mitra->jam_tutup,
            'status_verifikasi' => $mitra->status_verifikasi,
            'logo_mitra' => $mitra->urlLogo(),
            // null selama belum ada ulasan, supaya aplikasi tidak menampilkan angka karangan.
            'rating' => $mitra->ulasan_avg_rating === null ? null : round((float) $mitra->ulasan_avg_rating, 1),
            'jumlah_ulasan' => (int) $mitra->ulasan_count,
            'created_at' => Waktu::api($mitra->created_at),
        ]));
    }
}
