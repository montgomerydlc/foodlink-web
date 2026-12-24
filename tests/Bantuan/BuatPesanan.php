<?php

namespace Tests\Bantuan;

use App\Models\Produk;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\PesananService;

/**
 * Pesanan contoh dibuat lewat layanan yang asli, jadi isinya sama seperti di aplikasi.
 *
 * Harga baku: 2 x Rp10.000 = 20.000, PPN 11% = 2.200, layanan 1.000, total 23.200.
 * Bagian mitra: 20.000 dikurangi potongan 5% = 19.000.
 */
trait BuatPesanan
{
    protected function pesananPoin(?Produk $produk = null, ?User $user = null, int $jumlah = 2): Transaksi
    {
        return $this->layanan()->buatDenganPoin(
            $user ?? User::factory()->poin(100000)->create(),
            [['produk_id' => ($produk ?? Produk::factory()->create())->produk_id, 'jumlah' => $jumlah]],
        );
    }

    protected function pesananMidtrans(?Produk $produk = null, ?User $user = null, int $jumlah = 2, ?string $voucher = null): Transaksi
    {
        return $this->layanan()->buatDenganMidtrans(
            $user ?? User::factory()->create(),
            [['produk_id' => ($produk ?? Produk::factory()->create())->produk_id, 'jumlah' => $jumlah]],
            $voucher,
        );
    }

    protected function layanan(): PesananService
    {
        return app(PesananService::class);
    }

    protected function kirimNotifikasi(string $orderId, string $status, int $jumlah, array $tambahan = [], string $alamat = '/api/transaksi/midtrans-callback')
    {
        return $this->postJson($alamat, MidtransPalsu::notifikasi($orderId, $status, $jumlah, $tambahan));
    }
}
