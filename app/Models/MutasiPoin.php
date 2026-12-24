<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Model;

class MutasiPoin extends Model
{
    use WaktuWib;

    public const TOPUP = 'topup';
    public const BELANJA = 'belanja';
    /** Pesanan yang sudah dibayar lalu dibatalkan. */
    public const REFUND_BATAL = 'refund_batal';
    /** Uang Midtrans yang masuk untuk pesanan yang sudah batal, sudah lunas, atau stoknya habis. */
    public const REFUND_BAYAR = 'refund_bayar';
    public const PENYESUAIAN = 'penyesuaian';

    protected $table = 'mutasi_poin';
    protected $primaryKey = 'mutasi_id';

    protected $fillable = ['user_id', 'tipe', 'jumlah', 'saldo_sesudah', 'referensi', 'keterangan'];

    protected $casts = ['jumlah' => 'integer', 'saldo_sesudah' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
