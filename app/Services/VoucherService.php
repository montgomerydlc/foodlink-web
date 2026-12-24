<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\MitraVoucher;

/**
 * Aturan voucher. Dipakai saat pembeli mengecek kode dan saat checkout,
 * supaya hasil keduanya tidak mungkin berbeda.
 */
class VoucherService
{
    /**
     * @param  bool  $kunci  true saat checkout, agar kuota tidak terlampaui oleh pesanan bersamaan
     */
    public function cari(string $kode, int $mitraId, bool $kunci = false): MitraVoucher
    {
        $query = MitraVoucher::where('kode_voucher', mb_strtoupper(trim($kode)))
            ->where('mitra_id', $mitraId)
            ->where('status', 'aktif');

        $voucher = $kunci ? $query->lockForUpdate()->first() : $query->first();

        if (! $voucher) {
            throw new AturanBisnisException('Kode voucher tidak valid atau tidak tersedia untuk toko ini.', 404);
        }
        if ($voucher->tanggal_mulai->isFuture()) {
            throw new AturanBisnisException('Voucher ini belum mulai berlaku.');
        }
        if ($voucher->tanggal_selesai->isPast()) {
            throw new AturanBisnisException('Voucher ini sudah kedaluwarsa.');
        }
        if ($voucher->kuotaHabis()) {
            throw new AturanBisnisException('Kuota voucher ini sudah habis.');
        }

        return $voucher;
    }

    /**
     * Hitung potongan untuk sebuah keranjang.
     *
     * @param  array<int, int>  $subtotalPerProduk  produk_id => subtotal rupiah
     */
    public function hitungPotongan(MitraVoucher $voucher, array $subtotalPerProduk): int
    {
        $total = array_sum($subtotalPerProduk);
        $this->pastikanMinimal($voucher, $total);

        $dasar = $total;
        if ($voucher->alokasi === 'menu_tertentu') {
            $dasar = $subtotalPerProduk[$voucher->produk_id] ?? 0;

            if ($dasar === 0) {
                $nama = $voucher->produk?->nama_produk;
                throw new AturanBisnisException($nama
                    ? "Voucher ini hanya berlaku untuk menu \"{$nama}\"."
                    : 'Voucher ini tidak berlaku untuk menu yang dipilih.');
            }
        }

        return $this->potongan($voucher, $dasar);
    }

    public function pastikanMinimal(MitraVoucher $voucher, int $total): void
    {
        if ($total < $voucher->minimal_belanja) {
            throw new AturanBisnisException(
                'Total belanja belum mencapai minimum transaksi (Rp ' . number_format($voucher->minimal_belanja, 0, ',', '.') . ').'
            );
        }
    }

    /** Potongan rupiah utuh dari sebuah nilai belanja, tidak pernah melebihi nilainya. */
    public function potongan(MitraVoucher $voucher, int $dasar): int
    {
        $potongan = $voucher->tipe_potongan === 'persentase'
            ? (int) floor($dasar * $voucher->nilai_potongan / 100)
            : (int) floor($voucher->nilai_potongan);

        return max(0, min($potongan, $dasar));
    }

    public function pakai(MitraVoucher $voucher): void
    {
        $voucher->increment('terpakai');
    }

    /** Kuota dikembalikan saat pesanan yang memakainya batal. */
    public function lepas(?int $voucherId): void
    {
        if ($voucherId) {
            MitraVoucher::whereKey($voucherId)->where('terpakai', '>', 0)->decrement('terpakai');
        }
    }
}
