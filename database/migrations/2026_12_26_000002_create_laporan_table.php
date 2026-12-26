<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan', function (Blueprint $table) {
            $table->id('laporan_id');
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->foreignId('mitra_id')->constrained('mitra', 'mitra_id')->cascadeOnDelete();
            $table->foreignId('produk_id')->nullable()->constrained('produk', 'produk_id')->nullOnDelete(); // kosong = melaporkan tokonya
            $table->string('nama_produk')->nullable(); // disalin, supaya laporan tetap terbaca setelah produknya dihapus
            $table->string('alasan', 30); // kunci di config/foodlink.php
            $table->string('keterangan', 1000)->nullable();
            $table->string('status', 20)->default('Menunggu'); // Menunggu, Ditindak, Diabaikan
            $table->string('catatan_admin', 500)->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('admins', 'admin_id')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'mitra_id']);
        });

        // Supabase membuka tabel tanpa RLS ke API publiknya. Laravel tidak terpengaruh
        // karena terhubung sebagai pemilik tabel.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE laporan ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan');
    }
};
