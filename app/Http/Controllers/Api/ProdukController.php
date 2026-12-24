<?php
// app/Http/Controllers/Api/ProdukController.php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class ProdukController extends Controller
{
    /**
     * Fitur 3: Menampilkan daftar produk
     * Endpoint: GET /api/produk
     */
    public function index(): JsonResponse
    {
        return $this->daftar(Produk::query());
    }

    /**
     * Fitur 3: Menampilkan detail produk
     * Endpoint: GET /api/produk/{produk}
     */
    public function show(string $produk): JsonResponse
    {
        $item = ctype_digit($produk) ? Produk::bisaDibeli()->with('mitra')->find((int) $produk) : null;

        if (! $item) {
            return response()->json(['message' => 'Produk tidak ditemukan atau tidak tersedia'], 404);
        }

        return response()->json($this->formatProduk($item));
    }

    /**
     * Fitur Tambahan: Menampilkan produk berdasarkan ID Mitra
     * Endpoint: GET /api/mitra/{id}/produk
     */
    public function getByMitra(int $id): JsonResponse
    {
        return $this->daftar(Produk::where('mitra_id', $id));
    }

    public function flashSale(): JsonResponse
    {
        return $this->daftar(Produk::where('tipe_penawaran', 'Jual-Cepat'));
    }

    public function produkDonasi(): JsonResponse
    {
        return $this->daftar(Produk::where('tipe_penawaran', 'Donasi'));
    }

    /** Hanya produk yang benar-benar masih bisa dibeli: ada stok, belum kedaluwarsa, tokonya aktif. */
    private function daftar(Builder $query): JsonResponse
    {
        $produk = $query->bisaDibeli()
            ->with('mitra:mitra_id,nama_mitra')
            ->orderByDesc('created_at')
            ->orderByDesc('produk_id')
            ->limit(config('foodlink.maks_daftar'))
            ->get();

        return response()->json($produk->map(fn (Produk $item) => $this->formatProduk($item)));
    }

    private function formatProduk(Produk $item): array
    {
        return [
            'produk_id' => $item->produk_id,
            'nama_produk' => $item->nama_produk,
            // Aplikasi versi lama berhenti mendadak bila deskripsinya null.
            'deskripsi' => $item->deskripsi ?? '',
            'harga_normal' => $item->harga_normal,
            'harga_diskon' => (int) $item->harga_diskon,
            'harga_jual' => $item->hargaJual(),
            'tipe_penawaran' => $item->tipe_penawaran,
            'stok_tersisa' => $item->stok_tersisa,
            'foto_produk' => $item->urlFoto(),
            'waktu_kadaluarsa' => Waktu::api($item->waktu_kadaluarsa),
            'waktu_ambil_mulai' => Waktu::api($item->waktu_ambil_mulai),
            'waktu_ambil_selesai' => Waktu::api($item->waktu_ambil_selesai),
            'nama_toko' => $item->mitra?->nama_mitra ?? 'Mitra Foodlink',
            'mitra_id' => $item->mitra_id,
            'created_at' => Waktu::api($item->created_at),
        ];
    }
}
