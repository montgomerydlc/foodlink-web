<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slider', function (Blueprint $table) {
            $table->id('slider_id');
            $table->foreignId('mitra_id')->nullable()->constrained('mitra', 'mitra_id')->cascadeOnDelete(); // kosong = dibuat SuperAdmin
            $table->string('judul', 100);
            $table->text('deskripsi');
            $table->string('gambar');
            $table->string('status', 20)->default('Menunggu'); // Menunggu, Disetujui, Ditolak
            $table->boolean('aktif')->default(true);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->string('catatan_admin', 500)->nullable();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'aktif']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE slider ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('slider');
    }
};
