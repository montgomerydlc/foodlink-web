<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notifikasi yang dikirim ke ponsel semua pembeli.
        Schema::create('siaran', function (Blueprint $table) {
            $table->id('siaran_id');
            $table->foreignId('mitra_id')->nullable()->constrained('mitra', 'mitra_id')->cascadeOnDelete(); // kosong = dari admin
            $table->foreignId('admin_id')->nullable()->constrained('admins', 'admin_id')->nullOnDelete();
            $table->string('judul', 65);
            $table->string('isi', 240);
            $table->string('status', 20)->default('Menunggu'); // Menunggu, Disetujui, Ditolak
            $table->string('catatan_admin', 500)->nullable();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamp('terbit_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'terbit_pada']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE siaran ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('siaran');
    }
};
