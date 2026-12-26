<?php

namespace App\Models;

use App\Models\Concerns\ButuhPersetujuan;
use App\Models\Concerns\WaktuWib;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Notifikasi yang dikirim ke ponsel semua pembeli.
 */
class Siaran extends Model
{
    use ButuhPersetujuan, WaktuWib;

    protected $table = 'siaran';
    protected $primaryKey = 'siaran_id';

    protected $fillable = [
        'mitra_id', // kosong = dari admin
        'admin_id',
        'judul',
        'isi',
        'status',
        'catatan_admin',
        'diputuskan_pada',
        'terbit_pada',
    ];

    protected $casts = [
        'diputuskan_pada' => 'datetime',
        'terbit_pada' => 'datetime',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'admin_id');
    }

    /** Yang dibaca aplikasi: sudah terbit dan belum basi. */
    public function scopeTerbit(Builder $query): Builder
    {
        return $query->dariYangAktif()
            ->where('terbit_pada', '>', now()->subDays(config('foodlink.notifikasi.umur_hari')))
            ->orderByDesc('terbit_pada')
            ->orderByDesc('siaran_id');
    }

    /** Nama yang dilihat pembeli. */
    public function pengirim(): string
    {
        return $this->mitra?->nama_mitra ?? 'FoodLink';
    }

    /** Bentuk yang sama untuk API dan untuk push, supaya aplikasi membacanya dengan satu cara. */
    public function untukAplikasi(): array
    {
        return [
            'id' => $this->siaran_id,
            'judul' => $this->judul,
            'isi' => $this->isi,
            'pengirim' => $this->pengirim(),
            'mitra_id' => $this->mitra_id,
            'waktu' => Waktu::tampil($this->terbit_pada),
        ];
    }
}
