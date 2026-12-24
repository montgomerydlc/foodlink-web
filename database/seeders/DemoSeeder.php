<?php

namespace Database\Seeders;

use App\Models\KategoriProduk;
use App\Models\KategoriUsaha;
use App\Models\Mitra;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data contoh untuk mencoba di komputer sendiri:
 * php artisan db:seed --class=DemoSeeder
 *
 * Pembeli: pembeli@contoh.test, mitra: mitra@contoh.test, password keduanya "rahasia-123".
 */
class DemoSeeder extends Seeder
{
    private const SANDI = 'rahasia-123';

    public function run(): void
    {
        $koneksi = DB::connection();
        $host = $koneksi->getConfig('host');
        if (app()->isProduction() || ! ($koneksi->getDriverName() === 'sqlite' || in_array($host, ['localhost', '127.0.0.1'], true))) {
            throw new RuntimeException('Data contoh hanya boleh diisi ke database di komputer sendiri.');
        }

        $this->call(DatabaseSeeder::class);

        User::firstOrCreate(['email' => 'pembeli@contoh.test'], [
            'nama_lengkap' => 'Pembeli Contoh',
            'nomor_telepon' => '081200000001',
            'password_hash' => Hash::make(self::SANDI),
            'poin_reward' => 100000,
            'status_akun' => 'Aktif',
        ]);

        $mitra = Mitra::firstOrCreate(['email_bisnis' => 'mitra@contoh.test'], [
            'nama_mitra' => 'Dapur Contoh',
            'nomor_telepon' => '081200000002',
            'alamat' => 'Jl. Contoh No. 1, Bandung',
            'deskripsi' => 'Toko contoh untuk mencoba FoodLink.',
            'password_hash' => Hash::make(self::SANDI),
            'kategori_usaha_id' => KategoriUsaha::value('kategori_usaha_id'),
        ]);
        $mitra->forceFill(['status_verifikasi' => 'Verified', 'status_akun' => 'Aktif'])->save();

        $contoh = [
            ['Roti Tawar Gandum', 'Jual-Cepat', 20000, 12000],
            ['Salad Buah', 'Jual-Cepat', 18000, 15000],
            ['Donat Hari Ini', 'Donasi', 0, 0],
        ];
        foreach ($contoh as [$nama, $tipe, $harga, $hargaDiskon]) {
            Produk::firstOrCreate(['mitra_id' => $mitra->mitra_id, 'nama_produk' => $nama], [
                'kategori_id' => KategoriProduk::value('kategori_id'),
                'deskripsi' => 'Produk contoh.',
                'harga_normal' => $harga,
                'harga_diskon' => $hargaDiskon,
                'tipe_penawaran' => $tipe,
                'stok_awal' => 20,
                'stok_tersisa' => 20,
                'waktu_kadaluarsa' => now()->addDays(3)->endOfDay(),
                'waktu_ambil_mulai' => now()->startOfDay()->addHours(8),
                'waktu_ambil_selesai' => now()->addDays(2)->startOfDay()->addHours(21),
                'status_produk' => 'Tersedia',
            ]);
        }

        $this->call(VoucherSeeder::class);
    }
}
