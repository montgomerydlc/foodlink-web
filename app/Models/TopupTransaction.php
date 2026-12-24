<?php
// app/Models/TopupTransaction.php
namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TopupTransaction extends Model
{
    use HasFactory, WaktuWib;

    protected $table = 'topup_transactions';
    protected $primaryKey = 'topup_id';
    public $incrementing = false; // <-- Penting
    protected $keyType = 'string'; // <-- Penting

    protected $fillable = [
        'topup_id',
        'user_id',
        'amount',
        'poin_didapat',
        'status',
        'payment_gateway_ref',
        'snap_token',
        'redirect_url',
        'batas_bayar',
        'dibayar_pada',
    ];

    protected $casts = [
        'amount' => 'integer',
        'poin_didapat' => 'integer',
        'batas_bayar' => 'datetime',
        'dibayar_pada' => 'datetime',
    ];

    public function user() {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
