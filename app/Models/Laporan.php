<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Laporan pembeli tentang toko atau produk, diperiksa admin.
 */
class Laporan extends Model
{
    use WaktuWib;

    public const MENUNGGU = 'Menunggu';
    public const DITINDAK = 'Ditindak';
    public const DIABAIKAN = 'Diabaikan';
    public const STATUS = [self::MENUNGGU, self::DITINDAK, self::DIABAIKAN];

    protected $table = 'laporan';
    protected $primaryKey = 'laporan_id';

    protected $fillable = [
        'user_id',
        'mitra_id',
        'produk_id', // kosong = melaporkan tokonya
        'nama_produk',
        'alasan',
        'keterangan',
        'status',
        'catatan_admin',
        'admin_id',
        'diputuskan_pada',
    ];

    protected $casts = ['diputuskan_pada' => 'datetime'];

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', self::MENUNGGU);
    }

    public function teksAlasan(): string
    {
        return config("foodlink.alasan_laporan.{$this->alasan}", $this->alasan);
    }

    /** nama_produk ikut terisi hanya bila yang dilaporkan sebuah produk. */
    public function tentangProduk(): bool
    {
        return $this->nama_produk !== null;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'produk_id')->withTrashed();
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'admin_id');
    }
}
