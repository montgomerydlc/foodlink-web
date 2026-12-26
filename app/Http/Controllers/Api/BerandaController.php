<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Siaran;
use App\Models\Slider;
use Illuminate\Http\JsonResponse;

/**
 * Isi yang sama untuk semua pembeli, jadi tidak perlu login dan boleh disimpan sebentar
 * di jaringan Vercel. Ponsel yang memeriksa berkala tidak ikut membebani server.
 */
class BerandaController extends Controller
{
    /**
     * Gambar geser di beranda aplikasi
     * Endpoint: GET /api/slider
     */
    public function slider(): JsonResponse
    {
        return $this->simpanSebentar(
            Slider::tampil()->with('mitra:mitra_id,nama_mitra')->limit(config('foodlink.maks_slider'))->get()
                ->map(fn (Slider $slider) => [
                    'id' => $slider->slider_id,
                    'judul' => $slider->judul,
                    'deskripsi' => $slider->deskripsi,
                    'gambar' => $slider->urlGambar(),
                    // Kosong bila dari FoodLink. Kalau terisi, aplikasi menampilkan tombol ke tokonya.
                    'mitra_id' => $slider->mitra_id,
                    'nama_toko' => $slider->mitra?->nama_mitra,
                ])
        );
    }

    /**
     * Notifikasi dari admin dan mitra
     * Endpoint: GET /api/notifikasi
     */
    public function notifikasi(): JsonResponse
    {
        return $this->simpanSebentar(
            Siaran::terbit()->with('mitra:mitra_id,nama_mitra')->limit(config('foodlink.notifikasi.maks'))->get()
                ->map(fn (Siaran $siaran) => $siaran->untukAplikasi())
        );
    }

    private function simpanSebentar(mixed $isi): JsonResponse
    {
        $detik = config('foodlink.notifikasi.cache_detik');

        // s-maxage hanya berlaku untuk jaringan Vercel; ponselnya sendiri tetap bertanya setiap kali.
        return response()->json($isi)->header('Cache-Control', "public, max-age=0, s-maxage={$detik}, stale-while-revalidate={$detik}");
    }
}
