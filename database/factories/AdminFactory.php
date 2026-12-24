<?php

namespace Database\Factories;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama_lengkap' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password_hash' => UserFactory::hash(),
            'role' => 'Admin',
            'saldo_pemasukan' => 0,
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(['role' => 'SuperAdmin']);
    }
}
