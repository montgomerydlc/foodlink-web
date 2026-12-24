<?php

namespace Database\Factories;

use App\Models\KategoriProduk;
use App\Models\Mitra;
use App\Models\Produk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Produk>
 */
class ProdukFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mitra_id' => Mitra::factory(),
            'kategori_id' => fn () => KategoriProduk::firstOrCreate(['nama_kategori' => 'Roti & Kue'])->kategori_id,
            'nama_produk' => fake()->unique()->words(3, true),
            'deskripsi' => 'Masih segar.',
            'harga_normal' => 20000,
            'harga_diskon' => 10000,
            'tipe_penawaran' => 'Jual-Cepat',
            'stok_awal' => 10,
            'stok_tersisa' => 10,
            'waktu_kadaluarsa' => now()->addDays(3),
            'waktu_ambil_mulai' => now()->subHour(),
            'waktu_ambil_selesai' => now()->addDays(2),
            'status_produk' => 'Tersedia',
        ];
    }

    public function harga(int $harga, ?int $normal = null): static
    {
        return $this->state(['harga_diskon' => $harga, 'harga_normal' => $normal ?? $harga]);
    }

    public function stok(int $stok): static
    {
        return $this->state(['stok_awal' => max($stok, 1), 'stok_tersisa' => $stok]);
    }

    public function donasi(): static
    {
        return $this->state(['tipe_penawaran' => 'Donasi', 'harga_normal' => 0, 'harga_diskon' => 0]);
    }

    public function kedaluwarsa(): static
    {
        return $this->state(['waktu_kadaluarsa' => now()->subDay()]);
    }
}
