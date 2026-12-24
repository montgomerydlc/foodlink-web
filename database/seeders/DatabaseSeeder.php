<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Data yang wajib ada agar aplikasi bisa dipakai. Aman dijalankan berulang kali: data
     * dan biaya yang sudah diatur admin tidak ditimpa. Untuk data contoh lihat DemoSeeder.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            KategoriUsahaSeeder::class,
            KategoriProdukSeeder::class,
            AlasanBlokirOptionsSeeder::class,
        ]);

        Setting::lengkapiBiaya();
    }
}
