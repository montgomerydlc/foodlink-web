<?php

namespace Database\Factories;

use App\Models\Mitra;
use App\Models\MitraVoucher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MitraVoucher>
 */
class MitraVoucherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mitra_id' => Mitra::factory(),
            'nama_voucher' => 'Voucher Hemat',
            'kode_voucher' => strtoupper(fake()->unique()->bothify('HEMAT-####')),
            'tipe_potongan' => 'nominal',
            'nilai_potongan' => 5000,
            'alokasi' => 'semua_menu',
            'produk_id' => null,
            'minimal_belanja' => 0,
            'kuota' => 0,
            'tanggal_mulai' => now()->subDay(),
            'tanggal_selesai' => now()->addMonth(),
            'status' => 'aktif',
        ];
    }

    public function persen(float $nilai): static
    {
        return $this->state(['tipe_potongan' => 'persentase', 'nilai_potongan' => $nilai]);
    }
}
