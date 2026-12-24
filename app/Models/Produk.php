<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Produk extends Model
{
    use HasFactory, SoftDeletes, WaktuWib;

    protected $table = 'produk';
    protected $primaryKey = 'produk_id';

    protected $fillable = [
        'mitra_id',
        'kategori_id',
        'nama_produk',
        'deskripsi',
        'foto_produk',
        'harga_normal',
        'harga_diskon',
        'tipe_penawaran', // 'Jual-Cepat', 'Donasi'
        'stok_awal',
        'stok_tersisa',
        'waktu_kadaluarsa',
        'waktu_ambil_mulai',
        'waktu_ambil_selesai',
        'status_produk', // 'Tersedia', 'Habis', 'Ditarik'
    ];

    protected $casts = [
        // Rupiah tidak memakai pecahan. Kolomnya decimal, jadi disamakan di sini.
        'harga_normal' => 'integer',
        'harga_diskon' => 'integer',
        'stok_awal' => 'integer',
        'stok_tersisa' => 'integer',
        'waktu_kadaluarsa' => 'datetime',
        'waktu_ambil_mulai' => 'datetime',
        'waktu_ambil_selesai' => 'datetime',
    ];

    /**
     * Produk yang benar-benar masih bisa dibeli pembeli saat ini.
     */
    public function scopeBisaDibeli(Builder $query): Builder
    {
        return $query->where('status_produk', 'Tersedia')
            ->where('stok_tersisa', '>', 0)
            ->where('waktu_kadaluarsa', '>', now())
            ->where('waktu_ambil_selesai', '>', now())
            ->whereHas('mitra', fn (Builder $mitra) => $mitra->aktifDanTerverifikasi());
    }

    /** Harga yang dibayar pembeli: harga diskon bila ada, selain itu harga normal. */
    public function hargaJual(): int
    {
        return $this->harga_diskon > 0 ? $this->harga_diskon : (int) $this->harga_normal;
    }

    public function sudahKedaluwarsa(): bool
    {
        return $this->waktu_kadaluarsa->isPast();
    }

    public function waktuAmbilLewat(): bool
    {
        return $this->waktu_ambil_selesai->isPast();
    }

    /** URL foto yang bisa langsung dibuka aplikasi. */
    public function urlFoto(): ?string
    {
        $foto = $this->foto_produk;
        if (! $foto) {
            return null;
        }

        if (str_starts_with($foto, 'data:image')) {
            return url('/mitra/produk/' . $this->produk_id . '/image');
        }

        $url = Storage::url($foto);

        return str_starts_with($url, 'http') ? $url : url($url);
    }

    /**
     * Hapus berkas foto yang tidak lagi dipakai produk mana pun (produk hasil barter berbagi
     * berkas foto dengan produk asalnya).
     *
     * Berkas tidak bisa dikembalikan seperti isi database, jadi di dalam transaksi penghapusannya
     * menunggu sampai perubahannya benar-benar tersimpan.
     */
    public function hapusBerkasFoto(): void
    {
        $foto = $this->foto_produk;
        if (! $foto || str_starts_with($foto, 'data:image')) {
            return;
        }

        DB::afterCommit(function () use ($foto) {
            if (! self::withTrashed()->where('foto_produk', $foto)->exists()) {
                rescue(fn () => Storage::delete($foto));
            }
        });
    }

    // --- RELASI ---
    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriProduk::class, 'kategori_id', 'kategori_id');
    }

    public function detailTransaksi()
    {
        return $this->hasMany(DetailTransaksi::class, 'produk_id', 'produk_id');
    }

    public function barterDiminta()
    {
        return $this->hasMany(Barter::class, 'produk_diminta_id', 'produk_id');
    }

    public function transaksi()
    {
        return $this->belongsToMany(Transaksi::class, 'detail_transaksi', 'produk_id', 'transaksi_id')
                    ->withPivot('jumlah', 'harga_saat_transaksi');
    }
}
