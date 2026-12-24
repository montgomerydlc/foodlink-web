<?php
// app/Models/Transaksi.php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaksi extends Model
{
    use HasFactory, WaktuWib;

    public const PENDING = 'Pending';
    public const PAID = 'Paid';
    public const SIAP_DIAMBIL = 'Siap Diambil';
    public const SELESAI = 'Selesai';
    public const BATAL = 'Batal';

    /** Status setelah pesanan lunas. */
    public const LUNAS = [self::PAID, self::SIAP_DIAMBIL, self::SELESAI];

    protected $table = 'transaksi';
    protected $primaryKey = 'transaksi_id';

    const CREATED_AT = 'waktu_pemesanan';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'mitra_id',
        'total_harga',
        'total_harga_poin',
        'kode_unik_pengambilan',
        'kode_pemesanan',
        'kode_ambil',
        'status_pemesanan',
        'biaya_ppn_user',
        'biaya_layanan_user',
        'potongan_pajak_mitra',
        'pendapatan_bersih_mitra',
        'voucher_id',
        'kode_voucher',
        'potongan_voucher',
        'snap_token',
        'redirect_url',
        'payment_type',
        'va_number',
        'bank',
        'kode_biller',
        'metode_pembayaran',
        'batas_bayar',
        'dibayar_pada',
        'dana_masuk_pada',
        'waktu_pengambilan',
        'dibatalkan_pada',
        'alasan_batal',
    ];

    protected $casts = [
        // Rupiah tidak memakai pecahan. Kolomnya decimal, jadi disamakan di sini.
        'total_harga' => 'integer',
        'total_harga_poin' => 'integer',
        'biaya_ppn_user' => 'integer',
        'biaya_layanan_user' => 'integer',
        'potongan_pajak_mitra' => 'integer',
        'pendapatan_bersih_mitra' => 'integer',
        'potongan_voucher' => 'integer',
        'waktu_pengambilan' => 'datetime',
        'batas_bayar' => 'datetime',
        'dibayar_pada' => 'datetime',
        'dana_masuk_pada' => 'datetime',
        'dibatalkan_pada' => 'datetime',
    ];

    public function menungguMidtrans(): bool
    {
        return $this->status_pemesanan === self::PENDING && $this->metode_pembayaran === 'Midtrans';
    }

    public function lewatBatasBayar(int $toleransiMenit = 0): bool
    {
        return $this->batas_bayar !== null
            && $this->batas_bayar->copy()->addMinutes($toleransiMenit)->isPast();
    }

    /**
     * Kode pesanan untuk panel mitra. Selama pesanan belum diambil kodenya disamarkan,
     * karena kode itulah bukti bahwa pembeli benar-benar datang.
     */
    public function kodeUntukMitra(): string
    {
        $kode = (string) $this->kode_unik_pengambilan;

        if (! in_array($this->status_pemesanan, [self::PAID, self::SIAP_DIAMBIL], true)) {
            return $kode;
        }

        return strtok($kode, '-') . '-••••' . substr($kode, -2);
    }

    // --- RELASI ---
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }

    public function detailTransaksi()
    {
        return $this->hasMany(DetailTransaksi::class, 'transaksi_id', 'transaksi_id');
    }

    public function voucher()
    {
        return $this->belongsTo(MitraVoucher::class, 'voucher_id');
    }

    public function ulasan()
    {
        return $this->hasOne(Ulasan::class, 'transaksi_id', 'transaksi_id');
    }

    public function produk()
    {
        return $this->belongsToMany(Produk::class, 'detail_transaksi', 'transaksi_id', 'produk_id')
                    ->withPivot('jumlah', 'harga_saat_transaksi');
    }
}
