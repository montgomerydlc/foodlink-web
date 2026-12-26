<?php

namespace App\Models;

use App\Models\Concerns\WaktuWib;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Notifications\MitraResetPasswordNotification;
use App\Support\Berkas;

class Mitra extends Authenticatable
{
    // Tambahkan HasApiTokens di sini
    use HasApiTokens, HasFactory, Notifiable, CanResetPassword, WaktuWib;

    /**
     * Tentukan tabel dan primary key.
     */
    protected $table = 'mitra'; // <-- Ini dari kode Anda (Bagus!)
    protected $primaryKey = 'mitra_id';

    /**
     * Tentukan guard untuk model ini.
     */
    protected $guard = 'mitra';

    /**
     * Atribut yang dapat diisi.
     */
    protected $fillable = [
        'nama_mitra',
        'email_bisnis',
        'nomor_telepon',
        'alamat',
        'deskripsi',
        'password_hash',
        'status_verifikasi', // <-- Saya tambahkan ini dari kode saya sebelumnya
        'status_akun',
        'alasan_blokir_option_id',
        'kategori_usaha_id', // <-- Tambahkan ini untuk relasi kategori usaha
        'saldo_pemasukan',
        'logo_mitra',
        'latitude',
        'longitude',
        'foto_header',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    /**
     * Atribut yang disembunyikan.
     */
    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /**
     * Beri tahu Laravel nama kolom password Anda adalah 'password_hash'.
     */
    public function getAuthPassword()
    {
        return $this->password_hash;
    }

    public function getEmailForPasswordReset()
    {
        return $this->email_bisnis;
    }

    public function sendPasswordResetNotification($token)
    {
        // Gunakan Class Notifikasi Custom kita
        $this->notify(new MitraResetPasswordNotification($token));
    }

    // Masukkan ini di dalam class Mitra
    public function routeNotificationForMail($notification)
    {
        // Beritahu Laravel bahwa alamat email ada di kolom 'email_bisnis'
        return $this->email_bisnis;
    }

    public function scopeAktifDanTerverifikasi(Builder $query): Builder
    {
        return $query->where('status_verifikasi', 'Verified')->where('status_akun', 'Aktif');
    }

    public function bolehBerjualan(): bool
    {
        return $this->status_verifikasi === 'Verified' && $this->status_akun === 'Aktif';
    }

    /** Postgres mengembalikan jam beserta detiknya: "08:00:00". */
    protected function jamBuka(): Attribute
    {
        return Attribute::get(fn (?string $jam) => $jam === null ? null : substr($jam, 0, 5));
    }

    protected function jamTutup(): Attribute
    {
        return $this->jamBuka();
    }

    /** URL logo yang bisa langsung dibuka aplikasi. */
    public function urlLogo(): ?string
    {
        $logo = $this->logo_mitra;
        if (! $logo) {
            return null;
        }

        if (str_starts_with($logo, 'data:image')) {
            return url('/mitra/' . $this->mitra_id . '/logo');
        }

        return Berkas::url($logo);
    }

    public function urlHeader(): ?string
    {
        return Berkas::url($this->foto_header);
    }

    public function punyaLokasi(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** Alamat Google Maps ke titik toko, atau ke teks alamatnya bila titiknya belum diatur. */
    public function urlPeta(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='
            . rawurlencode($this->punyaLokasi() ? "{$this->latitude},{$this->longitude}" : (string) $this->alamat);
    }

    // --- RELASI-RELASI YANG SUDAH ANDA BUAT ---

    public function ulasan()
    {
        return $this->hasMany(Ulasan::class, 'mitra_id', 'mitra_id');
    }

    public function produk()
    {
        return $this->hasMany(Produk::class, 'mitra_id', 'mitra_id');
    }

    public function transaksi()
    {
        return $this->hasMany(Transaksi::class, 'mitra_id', 'mitra_id');
    }

    public function barterDiajukan()
    {
        return $this->hasMany(Barter::class, 'pengaju_mitra_id', 'mitra_id');
    }

    public function barterDiterima()
    {
        return $this->hasMany(Barter::class, 'penerima_mitra_id', 'mitra_id');
    }

    public function kategoriUsaha()
    {
        return $this->belongsTo(KategoriUsaha::class, 'kategori_usaha_id', 'kategori_usaha_id');
    }

    public function alasanBlokir() {
        return $this->belongsTo(AlasanBlokirOption::class, 'alasan_blokir_option_id', 'alasan_id');
    }

    // Relasi: 1 Mitra bisa punya banyak rekening
    public function rekeningBanks() {
        return $this->morphMany(RekeningBank::class, 'rekeningable');
    }
    // Relasi: 1 Mitra bisa punya banyak request penarikan
    public function penarikanDana() {
        return $this->morphMany(PenarikanDana::class, 'penarikanable');
    }
    // Relasi: 1 Mitra bisa punya banyak log pemasukan
    public function logKeuangan() {
        return $this->morphMany(LogKeuangan::class, 'penerima');
    }

    public function vouchers()
    {
        return $this->hasMany(MitraVoucher::class, 'mitra_id', 'mitra_id');
    }
}
