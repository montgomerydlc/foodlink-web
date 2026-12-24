<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Model;

class Ulasan extends Model
{
    use WaktuWib;

    protected $table = 'ulasan';
    protected $primaryKey = 'ulasan_id';

    protected $fillable = ['transaksi_id', 'user_id', 'mitra_id', 'rating', 'komentar'];

    protected $casts = ['rating' => 'integer'];

    public function transaksi()
    {
        return $this->belongsTo(Transaksi::class, 'transaksi_id', 'transaksi_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }
}
