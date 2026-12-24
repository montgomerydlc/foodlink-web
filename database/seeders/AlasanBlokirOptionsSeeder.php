<?php

namespace Database\Seeders;

use App\Models\AlasanBlokirOption;
use Illuminate\Database\Seeder;

class AlasanBlokirOptionsSeeder extends Seeder
{
    public function run(): void
    {
        $alasan = [
            'Pelanggaran Ketentuan Layanan',
            'Aktivitas Mencurigakan/Spam',
            'Laporan Pengguna Lain',
            'Konten Tidak Pantas',
            'Penipuan atau Upaya Penipuan',
            'Akun Ganda/Duplikat',
        ];

        foreach ($alasan as $teks) {
            AlasanBlokirOption::firstOrCreate(['alasan_text' => $teks]);
        }
    }
}
