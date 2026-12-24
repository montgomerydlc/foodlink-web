<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_vouchers', function (Blueprint $table) {
            // Kuota 0 berarti tanpa batas, jadi pemakaian dihitung terpisah.
            $table->integer('terpakai')->default(0)->after('kuota');
        });

        Schema::table('transaksi', function (Blueprint $table) {
            $table->foreignId('voucher_id')->nullable()->constrained('mitra_vouchers')->nullOnDelete();
            $table->string('kode_voucher')->nullable();
            $table->bigInteger('potongan_voucher')->default(0);
            // Kode pendek yang ditunjukkan pembeli saat mengambil pesanan.
            $table->string('kode_ambil', 12)->nullable();
            $table->text('redirect_url')->nullable();
            // Nomor VA tidak berguna bagi pembeli tanpa nama banknya. Mandiri juga meminta kode biller.
            $table->string('bank', 30)->nullable();
            $table->string('kode_biller', 20)->nullable();
            $table->timestamp('batas_bayar')->nullable();
            $table->timestamp('dibayar_pada')->nullable();
            // Terisi sekali saat uang Midtrans diterima. Mencegah satu pembayaran diproses dua kali.
            $table->timestamp('dana_masuk_pada')->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->string('alasan_batal')->nullable();

            $table->index(['status_pemesanan', 'batas_bayar']);
            $table->index(['user_id', 'waktu_pemesanan']);
            $table->index(['mitra_id', 'status_pemesanan']);
        });

        Schema::table('log_keuangan', function (Blueprint $table) {
            $table->string('keterangan')->nullable()->after('jumlah');
            $table->index('transaksi_id');
        });

        Schema::table('topup_transactions', function (Blueprint $table) {
            $table->text('snap_token')->nullable();
            $table->text('redirect_url')->nullable();
            $table->timestamp('batas_bayar')->nullable();
            $table->timestamp('dibayar_pada')->nullable();
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->index('transaksi_id');
            $table->index('produk_id');
        });

        $this->isiDataLama();
    }

    private function isiDataLama(): void
    {
        // Dulu kode_pemesanan tidak pernah tersimpan (tidak ada di $fillable).
        DB::table('transaksi')->whereNull('kode_pemesanan')
            ->update(['kode_pemesanan' => DB::raw('kode_unik_pengambilan')]);

        DB::table('transaksi')->whereIn('status_pemesanan', ['Paid', 'Siap Diambil', 'Selesai'])
            ->update(['dibayar_pada' => DB::raw('waktu_pemesanan')]);

        // Pesanan Midtrans lama yang sudah selesai urusannya tidak boleh dikembalikan
        // otomatis bila notifikasi lamanya terkirim ulang.
        DB::table('transaksi')->where('metode_pembayaran', 'Midtrans')
            ->where('status_pemesanan', '!=', 'Pending')
            ->update(['dana_masuk_pada' => DB::raw('waktu_pemesanan')]);

        DB::table('transaksi')->where('status_pemesanan', 'Pending')
            ->update(['batas_bayar' => DB::raw($this->sehariSetelah('waktu_pemesanan'))]);

        DB::table('topup_transactions')->where('status', 'pending')
            ->update(['batas_bayar' => DB::raw($this->sehariSetelah('created_at'))]);

        $this->seragamkanKodeVoucher();

        // Default lama "aktif" tidak seragam dengan "Aktif" yang ditulis panel admin.
        DB::table('users')->whereRaw("LOWER(status_akun) = 'aktif'")->update(['status_akun' => 'Aktif']);
    }

    /** Form menampilkan kode dengan huruf besar, tetapi yang tersimpan apa adanya. */
    private function seragamkanKodeVoucher(): void
    {
        foreach (DB::table('mitra_vouchers')->orderBy('id')->get(['id', 'kode_voucher']) as $voucher) {
            $kode = mb_strtoupper(trim($voucher->kode_voucher));
            if ($kode === $voucher->kode_voucher) {
                continue;
            }

            // "hemat10" dan "HEMAT10" bisa sama-sama ada, sedangkan kodenya harus unik.
            if (DB::table('mitra_vouchers')->where('kode_voucher', $kode)->exists()) {
                $kode .= '-' . $voucher->id;
            }

            DB::table('mitra_vouchers')->where('id', $voucher->id)->update(['kode_voucher' => $kode]);
        }
    }

    private function sehariSetelah(string $kolom): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "{$kolom} + interval '24 hours'",
            'sqlite' => "datetime({$kolom}, '24 hours')",
            default => "DATE_ADD({$kolom}, INTERVAL 24 HOUR)",
        };
    }

    public function down(): void
    {
        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->dropIndex(['transaksi_id']);
            $table->dropIndex(['produk_id']);
        });

        Schema::table('topup_transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn(['snap_token', 'redirect_url', 'batas_bayar', 'dibayar_pada']);
        });

        Schema::table('log_keuangan', function (Blueprint $table) {
            $table->dropIndex(['transaksi_id']);
            $table->dropColumn('keterangan');
        });

        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropIndex(['status_pemesanan', 'batas_bayar']);
            $table->dropIndex(['user_id', 'waktu_pemesanan']);
            $table->dropIndex(['mitra_id', 'status_pemesanan']);
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn([
                'kode_voucher', 'potongan_voucher', 'kode_ambil', 'redirect_url', 'bank', 'kode_biller',
                'batas_bayar', 'dibayar_pada', 'dana_masuk_pada', 'dibatalkan_pada', 'alasan_batal',
            ]);
        });

        Schema::table('mitra_vouchers', function (Blueprint $table) {
            $table->dropColumn('terpakai');
        });
    }
};
