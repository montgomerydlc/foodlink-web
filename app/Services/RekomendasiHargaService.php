<?php

namespace App\Services;

use App\Models\DetailTransaksi;
use App\Models\Produk;
use App\Models\Transaksi;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Saran harga saat mitra mengisi produk. Dasarnya dua: sisa waktu sebelum kedaluwarsa, dan
 * potongan harga produk sekategori yang benar-benar laku di FoodLink.
 */
class RekomendasiHargaService
{
    /** Sisa jam => potongan (%). Makin dekat kedaluwarsa, makin besar supaya tidak terbuang. */
    private const POTONGAN_WAKTU = [6 => 70, 12 => 60, 24 => 50, 48 => 40, 72 => 30];
    private const POTONGAN_AWAL = 20;

    private const HARI_PEMBANDING = 90;
    // Terlalu sedikit penjualan belum bisa disebut kebiasaan pasar.
    private const MIN_PEMBANDING = 5;
    private const BOBOT_PASAR = 0.4;
    private const LEBAR_RENTANG = 10;

    /**
     * @return array{harga: ?int, potongan: ?int, rentang: ?array{min: int, maks: int}, harga_normal_sejenis: ?array{tengah: int, min: int, maks: int}, alasan: list<string>}
     */
    public function untuk(int $kategoriId, int $hargaNormal, ?CarbonInterface $kedaluwarsa, ?int $kecualiProduk = null): array
    {
        $hasil = [
            'harga' => null,
            'potongan' => null,
            'rentang' => null,
            'harga_normal_sejenis' => $this->hargaNormalSejenis($kategoriId, $kecualiProduk),
            'alasan' => [],
        ];

        if ($hargaNormal <= 0) {
            return $hasil;
        }
        if ($kedaluwarsa?->isPast()) {
            $hasil['alasan'][] = 'Tanggal kedaluwarsanya sudah lewat. Perbarui dulu untuk melihat rekomendasi harga jual.';

            return $hasil;
        }

        [$potongan, $hasil['alasan'][]] = $this->dariWaktu($kedaluwarsa);

        $pasar = $this->potonganPasar($kategoriId);
        if ($pasar !== null) {
            $potongan = (int) round($potongan * (1 - self::BOBOT_PASAR) + $pasar * self::BOBOT_PASAR);
            $hasil['alasan'][] = "Produk sekategori yang laku dalam " . self::HARI_PEMBANDING . " hari terakhir biasanya dipotong sekitar {$pasar}%.";
        }

        $hasil['harga'] = $this->bulatkan($hargaNormal, $potongan);
        $hasil['potongan'] = (int) round(100 - $hasil['harga'] / $hargaNormal * 100);
        $hasil['rentang'] = [
            'min' => $this->bulatkan($hargaNormal, min(90, $potongan + self::LEBAR_RENTANG)),
            'maks' => $this->bulatkan($hargaNormal, max(5, $potongan - self::LEBAR_RENTANG)),
        ];

        return $hasil;
    }

    /** @return array{0: int, 1: string} */
    private function dariWaktu(?CarbonInterface $kedaluwarsa): array
    {
        if ($kedaluwarsa === null) {
            return [self::POTONGAN_AWAL, 'Isi tanggal kedaluwarsa supaya sarannya lebih tepat.'];
        }

        $jam = now()->diffInHours($kedaluwarsa, false);
        $sisa = $jam < 48 ? (int) floor($jam) . ' jam' : (int) floor($jam / 24) . ' hari';

        foreach (self::POTONGAN_WAKTU as $batas => $potongan) {
            if ($jam < $batas) {
                return [$potongan, "Kedaluwarsa {$sisa} lagi, jadi potongan sekitar {$potongan}% membantu produk cepat habis."];
            }
        }

        return [self::POTONGAN_AWAL, "Kedaluwarsa masih {$sisa} lagi, jadi potongan ringan sudah cukup."];
    }

    /** Potongan yang paling umum pada penjualan sekategori, ditimbang dengan jumlah yang terjual. */
    private function potonganPasar(int $kategoriId): ?int
    {
        $penjualan = DetailTransaksi::join('produk', 'produk.produk_id', '=', 'detail_transaksi.produk_id')
            ->join('transaksi', 'transaksi.transaksi_id', '=', 'detail_transaksi.transaksi_id')
            ->where('produk.kategori_id', $kategoriId)
            ->where('produk.harga_normal', '>', 0)
            ->where('detail_transaksi.harga_saat_transaksi', '>', 0)
            ->whereIn('transaksi.status_pemesanan', Transaksi::LUNAS)
            ->where('transaksi.waktu_pemesanan', '>', now()->subDays(self::HARI_PEMBANDING))
            ->orderByDesc('detail_transaksi.detail_id')
            ->limit(500)
            ->toBase()
            ->get(['detail_transaksi.harga_saat_transaksi as harga', 'produk.harga_normal as normal', 'detail_transaksi.jumlah']);

        if ($penjualan->count() < self::MIN_PEMBANDING) {
            return null;
        }

        $potongan = $penjualan
            ->flatMap(fn ($p) => array_fill(0, min(20, (int) $p->jumlah), max(0, 100 - $p->harga / $p->normal * 100)));

        return (int) round($this->tengah($potongan));
    }

    /** Membantu mitra yang belum tahu harus mengisi harga normal berapa. */
    private function hargaNormalSejenis(int $kategoriId, ?int $kecualiProduk): ?array
    {
        $harga = Produk::where('kategori_id', $kategoriId)
            ->where('harga_normal', '>', 0)
            ->when($kecualiProduk, fn ($q) => $q->whereKeyNot($kecualiProduk))
            ->latest('produk_id')
            ->limit(200)
            ->pluck('harga_normal')
            ->sort()
            ->values();

        if ($harga->count() < self::MIN_PEMBANDING) {
            return null;
        }

        // Tanpa 10% termurah dan termahal, satu harga yang aneh tidak ikut memengaruhi.
        $buang = intdiv($harga->count(), 10);
        $wajar = $harga->slice($buang, $harga->count() - 2 * $buang)->values();

        return ['tengah' => (int) $this->tengah($wajar), 'min' => (int) $wajar->first(), 'maks' => (int) $wajar->last()];
    }

    private function tengah(Collection $nilai): float
    {
        return (float) $nilai->median();
    }

    /** Harga yang enak dibayar tunai: kelipatan 500, atau 100 untuk barang murah. */
    private function bulatkan(int $hargaNormal, int $potongan): int
    {
        $harga = $hargaNormal * (100 - $potongan) / 100;
        $kelipatan = $harga >= 5000 ? 500 : 100;

        return min($hargaNormal, max($kelipatan, (int) (round($harga / $kelipatan) * $kelipatan)));
    }
}
