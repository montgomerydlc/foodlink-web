<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MitraVoucher extends Model
{
    use HasFactory, WaktuWib;

    protected $fillable = [
        'mitra_id',
        'nama_voucher',
        'kode_voucher',
        'tipe_potongan',
        'nilai_potongan',
        'alokasi',
        'produk_id',
        'minimal_belanja',
        'kuota',
        'tanggal_mulai',
        'tanggal_selesai',
        'status',
    ];

    protected $casts = [
        'nilai_potongan' => 'float',
        'minimal_belanja' => 'integer',
        'kuota' => 'integer',
        'terpakai' => 'integer',
        'tanggal_mulai' => 'datetime',
        'tanggal_selesai' => 'datetime',
    ];

    /** Kode selalu huruf besar, sama seperti yang terlihat di form. */
    protected function kodeVoucher(): Attribute
    {
        return Attribute::set(fn (string $kode) => mb_strtoupper(trim($kode)));
    }

    public function scopeBerlaku(Builder $query): Builder
    {
        return $query->where('status', 'aktif')
            ->where('tanggal_mulai', '<=', now())
            ->where('tanggal_selesai', '>=', now())
            ->where(fn (Builder $q) => $q->where('kuota', 0)->orWhereColumn('terpakai', '<', 'kuota'));
    }

    /** Kuota 0 berarti tanpa batas. */
    public function kuotaHabis(): bool
    {
        return $this->kuota > 0 && $this->terpakai >= $this->kuota;
    }

    /** null berarti tanpa batas. */
    public function sisaKuota(): ?int
    {
        return $this->kuota > 0 ? max(0, $this->kuota - $this->terpakai) : null;
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'produk_id');
    }
}
