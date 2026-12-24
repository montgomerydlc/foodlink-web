<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    /**
     * Buat akun "superadmin" bila belum ada. Akun yang sudah ada tidak pernah diubah.
     */
    public function run(): void
    {
        if (Admin::where('username', 'superadmin')->exists()) {
            return;
        }

        $sandi = config('foodlink.superadmin_password');
        if (empty($sandi)) {
            $sandi = Str::password(16, symbols: false);
            $this->command?->warn("Akun admin dibuat. Username: superadmin, password: {$sandi}");
            $this->command?->warn('Catat sekarang, password ini tidak akan ditampilkan lagi.');
        }

        Admin::create([
            'username' => 'superadmin',
            'nama_lengkap' => 'Super Admin Utama',
            'password_hash' => Hash::make($sandi),
            'role' => 'SuperAdmin',
        ]);
    }
}
