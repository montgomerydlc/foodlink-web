<?php

namespace Database\Factories;

use App\Models\KategoriUsaha;
use App\Models\Mitra;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mitra>
 */
class MitraFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama_mitra' => fake()->company(),
            'email_bisnis' => fake()->unique()->safeEmail(),
            'password_hash' => UserFactory::hash(),
            'nomor_telepon' => '0813' . fake()->numerify('########'),
            'alamat' => fake()->address(),
            'deskripsi' => 'Toko contoh.',
            'kategori_usaha_id' => fn () => KategoriUsaha::firstOrCreate(['nama_kategori' => 'Restoran'])->kategori_usaha_id,
            'status_verifikasi' => 'Verified',
            'status_akun' => 'Aktif',
            'saldo_pemasukan' => 0,
        ];
    }

    public function menunggu(): static
    {
        return $this->state(['status_verifikasi' => 'Pending']);
    }

    public function ditolak(): static
    {
        return $this->state(['status_verifikasi' => 'Rejected']);
    }

    public function diblokir(): static
    {
        return $this->state(['status_akun' => 'Diblokir']);
    }
}
