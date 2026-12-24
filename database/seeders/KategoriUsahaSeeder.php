<?php

namespace Database\Seeders;

use App\Models\KategoriUsaha;
use Illuminate\Database\Seeder;

class KategoriUsahaSeeder extends Seeder
{
    /**
     * Tanpa kategori usaha, mitra tidak bisa mendaftar. Hanya diisi bila tabelnya masih
     * kosong supaya tidak bercampur dengan kategori yang sudah diatur admin.
     */
    public function run(): void
    {
        if (KategoriUsaha::exists()) {
            return;
        }

        foreach (['Restoran', 'Kafe', 'Toko Roti & Kue', 'Katering', 'Hotel', 'Supermarket & Minimarket', 'UMKM Makanan', 'Lainnya'] as $nama) {
            KategoriUsaha::create(['nama_kategori' => $nama]);
        }
    }
}
