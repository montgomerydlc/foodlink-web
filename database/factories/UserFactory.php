<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Kata sandi semua akun contoh. */
    public const SANDI = 'rahasia-123';

    protected static ?string $hash = null;

    public function definition(): array
    {
        return [
            'nama_lengkap' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => self::hash(),
            'nomor_telepon' => '0812' . fake()->numerify('########'),
            'jenis_kelamin' => fake()->randomElement(['Laki-laki', 'Perempuan']),
            'poin_reward' => 0,
            'status_akun' => 'Aktif',
        ];
    }

    public static function hash(): string
    {
        return self::$hash ??= Hash::make(self::SANDI);
    }

    public function poin(int $jumlah): static
    {
        return $this->state(['poin_reward' => $jumlah]);
    }

    public function diblokir(string $alasan = 'Aktivitas Mencurigakan/Spam'): static
    {
        return $this->state(['status_akun' => 'Diblokir', 'alasan_blokir' => $alasan]);
    }
}
