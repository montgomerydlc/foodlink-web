<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mutasi_poin', function (Blueprint $table) {
            $table->id('mutasi_id');
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->string('tipe', 30); // topup, belanja, refund_batal, refund_bayar, penyesuaian
            $table->bigInteger('jumlah'); // positif = masuk, negatif = keluar
            $table->bigInteger('saldo_sesudah');
            $table->string('referensi')->nullable(); // kode pesanan atau kode top-up
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            // Satu pesanan/top-up hanya boleh punya satu mutasi per tipe (anti poin ganda).
            $table->unique(['tipe', 'referensi']);
        });

        // Supabase membuka tabel tanpa RLS ke API publiknya. Laravel tidak terpengaruh
        // karena terhubung sebagai pemilik tabel.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mutasi_poin ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_poin');
    }
};
