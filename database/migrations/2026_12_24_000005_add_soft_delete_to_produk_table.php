<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * detail_transaksi ikut terhapus saat produknya dihapus, sehingga riwayat pesanan
     * pembeli hilang dan stok/refund kacau. Produk yang pernah dipesan kini diarsipkan.
     */
    public function up(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['status_produk', 'waktu_kadaluarsa']);
            $table->index('mitra_id');
        });
    }

    public function down(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->dropIndex(['status_produk', 'waktu_kadaluarsa']);
            $table->dropIndex(['mitra_id']);
            $table->dropSoftDeletes();
        });
    }
};
