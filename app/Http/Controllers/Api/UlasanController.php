<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Transaksi;
use App\Models\Ulasan;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UlasanController extends Controller
{
    /**
     * Ulasan sebuah toko beserta ringkasannya
     * Endpoint: GET /api/mitra/{id}/ulasan
     */
    public function index(int $id): JsonResponse
    {
        return $this->ringkasan(Ulasan::where('mitra_id', $id));
    }

    /**
     * Ulasan dari pesanan yang berisi produk ini. Pembeli mengulas pesanannya, bukan barangnya
     * satu per satu.
     * Endpoint: GET /api/produk/{id}/ulasan
     */
    public function produk(int $id): JsonResponse
    {
        return $this->ringkasan(Ulasan::whereHas(
            'transaksi.detailTransaksi',
            fn (Builder $detail) => $detail->where('produk_id', $id)
        ));
    }

    private function ringkasan(Builder $ulasan): JsonResponse
    {
        $perBintang = $ulasan->clone()
            ->selectRaw('rating, COUNT(*) as jumlah')
            ->groupBy('rating')
            ->pluck('jumlah', 'rating');

        $jumlah = (int) $perBintang->sum();
        $total = $perBintang->map(fn ($banyak, $rating) => $banyak * $rating)->sum();

        $daftar = $ulasan
            ->with('user:user_id,nama_lengkap')
            ->latest('ulasan_id')
            ->paginate(20)
            ->through(fn (Ulasan $ulasan) => [
                'id' => $ulasan->ulasan_id,
                'nama' => $this->samarkan($ulasan->user?->nama_lengkap),
                'rating' => $ulasan->rating,
                'komentar' => $ulasan->komentar,
                'waktu' => Waktu::tampil($ulasan->created_at, 'd M Y'),
            ]);

        return response()->json([
            'rating' => $jumlah > 0 ? round($total / $jumlah, 1) : null,
            'jumlah_ulasan' => $jumlah,
            'per_bintang' => collect([5, 4, 3, 2, 1])
                ->map(fn (int $bintang) => ['bintang' => $bintang, 'jumlah' => (int) ($perBintang[$bintang] ?? 0)]),
            'ulasan' => $daftar,
        ]);
    }

    /**
     * Mengulas pesanan yang sudah selesai, satu kali untuk setiap pesanan
     * Endpoint: POST /api/transaksi/{kode_transaksi}/ulasan
     */
    public function store(Request $request, string $kode_transaksi): JsonResponse
    {
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string|max:1000',
        ]);

        $pesanan = Transaksi::where('kode_unik_pengambilan', $kode_transaksi)
            ->where('user_id', $request->user()->user_id)
            ->first();

        if (! $pesanan) {
            throw new AturanBisnisException('Transaksi tidak ditemukan', 404);
        }
        if ($pesanan->status_pemesanan !== Transaksi::SELESAI) {
            throw new AturanBisnisException('Pesanan baru bisa diulas setelah diambil.');
        }

        $komentar = trim($data['komentar'] ?? '');

        // transaksi_id unik di database, jadi dua ketukan bersamaan pun hanya menghasilkan satu ulasan.
        $ulasan = Ulasan::createOrFirst(['transaksi_id' => $pesanan->transaksi_id], [
            'user_id' => $pesanan->user_id,
            'mitra_id' => $pesanan->mitra_id,
            'rating' => $data['rating'],
            'komentar' => $komentar === '' ? null : $komentar,
        ]);

        if (! $ulasan->wasRecentlyCreated) {
            throw new AturanBisnisException('Pesanan ini sudah pernah Anda ulas.', 409);
        }

        return response()->json([
            'message' => 'Terima kasih, ulasan Anda sudah tersimpan.',
            'ulasan' => $ulasan->only(['rating', 'komentar']),
        ], 201);
    }

    /** Nama pembeli tidak ditampilkan lengkap ke publik, misalnya "Budi S." */
    private function samarkan(?string $nama): string
    {
        $kata = preg_split('/\s+/', trim((string) $nama), -1, PREG_SPLIT_NO_EMPTY);

        if ($kata === []) {
            return 'Pengguna';
        }

        return $kata[0] . (count($kata) > 1 ? ' ' . Str::upper(Str::substr(end($kata), 0, 1)) . '.' : '');
    }
}
