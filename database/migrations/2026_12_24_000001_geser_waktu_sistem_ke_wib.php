<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zona waktu aplikasi pindah dari UTC ke Asia/Jakarta (WIB).
 *
 * Semua waktu yang dicatat otomatis oleh sistem sebelum ini tersimpan dalam UTC,
 * jadi harus digeser +7 jam supaya tidak tampil 7 jam lebih awal.
 *
 * Kolom yang diketik orang lewat form (waktu produk dan masa berlaku voucher)
 * SENGAJA tidak ikut digeser, karena sejak awal sudah diisi dalam WIB.
 */
return new class extends Migration
{
    private const KOLOM = [
        'users' => ['email_verified_at', 'created_at', 'updated_at'],
        'password_reset_tokens' => ['created_at'],
        'admins' => ['created_at', 'updated_at'],
        'mitra' => ['created_at', 'updated_at'],
        'produk' => ['created_at', 'updated_at'],
        'transaksi' => ['waktu_pemesanan', 'waktu_pengambilan'],
        'voucher' => ['created_at', 'updated_at'],
        'mitra_vouchers' => ['created_at', 'updated_at'],
        'barter' => ['waktu_pengajuan', 'created_at', 'updated_at'],
        'personal_access_tokens' => ['last_used_at', 'expires_at', 'created_at', 'updated_at'],
        'topup_transactions' => ['created_at', 'updated_at'],
        'rekening_bank' => ['created_at', 'updated_at'],
        'penarikan_dana' => ['created_at', 'updated_at'],
        'log_keuangan' => ['created_at', 'updated_at'],
        'penyanggahan_mitra' => ['created_at', 'updated_at'],
        'settings' => ['created_at', 'updated_at'],
        'mitra_notifikasi' => ['created_at', 'updated_at'],
        'anggota_tims' => ['created_at', 'updated_at'],
        'ai_chat_sessions' => ['created_at', 'updated_at'],
        'ai_chat_messages' => ['created_at', 'updated_at'],
        'audit_logs' => ['created_at', 'updated_at'],
        'failed_jobs' => ['failed_at'],
    ];

    public function up(): void
    {
        $this->geser(7);
    }

    public function down(): void
    {
        $this->geser(-7);
    }

    private function geser(int $jam): void
    {
        foreach (self::KOLOM as $tabel => $daftarKolom) {
            if (! Schema::hasTable($tabel)) {
                continue;
            }

            $ubah = [];
            foreach ($daftarKolom as $kolom) {
                if (Schema::hasColumn($tabel, $kolom)) {
                    $ubah[$kolom] = DB::raw($this->tambahJam($kolom, $jam));
                }
            }

            if ($ubah !== []) {
                DB::table($tabel)->update($ubah);
            }
        }
    }

    private function tambahJam(string $kolom, int $jam): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "{$kolom} + interval '{$jam} hours'",
            'sqlite' => "datetime({$kolom}, '{$jam} hours')",
            default => "DATE_ADD({$kolom}, INTERVAL {$jam} HOUR)",
        };
    }
};
