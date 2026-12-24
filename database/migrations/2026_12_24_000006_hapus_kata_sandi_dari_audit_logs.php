<?php

use App\Support\PenyensorData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Log aktivitas lama menyimpan kata sandi apa adanya (mis. password_baru dan
 * password_hash dari form admin). Nilainya disensor permanen, barisnya tetap ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('audit_logs')->whereNotNull('payload')->orderBy('id')
            ->chunkById(500, function ($baris) {
                foreach ($baris as $log) {
                    $asli = json_decode($log->payload, true);
                    if (! is_array($asli)) {
                        continue;
                    }

                    $bersih = PenyensorData::sensor($asli, ringkas: false);
                    if ($bersih !== $asli) {
                        DB::table('audit_logs')->where('id', $log->id)
                            ->update(['payload' => json_encode($bersih)]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan, dan memang tidak boleh.
    }
};
