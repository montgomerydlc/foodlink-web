<?php

namespace App\Support;

use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use Illuminate\Support\Collection;

/**
 * Banyaknya barang yang sudah terjual (pesanan lunas). Dihitung dalam satu permintaan untuk
 * semua baris yang ditampilkan, bukan satu per satu.
 */
class Terjual
{
    /** @return Collection<int, int> produk_id => jumlah */
    public static function perProduk(iterable $produkId): Collection
    {
        return self::hitung('detail_transaksi.produk_id', $produkId);
    }

    /** @return Collection<int, int> mitra_id => jumlah */
    public static function perMitra(iterable $mitraId): Collection
    {
        return self::hitung('transaksi.mitra_id', $mitraId);
    }

    private static function hitung(string $kolom, iterable $id): Collection
    {
        return DetailTransaksi::join('transaksi', 'transaksi.transaksi_id', '=', 'detail_transaksi.transaksi_id')
            ->whereIn('transaksi.status_pemesanan', Transaksi::LUNAS)
            ->whereIn($kolom, collect($id)->all())
            ->groupBy($kolom)
            ->selectRaw("{$kolom} as id, SUM(detail_transaksi.jumlah) as terjual")
            ->pluck('terjual', 'id')
            ->map(fn ($jumlah) => (int) $jumlah);
    }
}
