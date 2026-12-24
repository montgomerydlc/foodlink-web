<?php
// app/Models/User.php
namespace App\Models;

use App\Models\Concerns\WaktuWib;
use App\Notifications\UserResetPasswordNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, WaktuWib;

    protected $primaryKey = 'user_id';

    protected $fillable = [
        'nama_lengkap',
        'jenis_kelamin',
        'email',
        'password_hash',
        'nomor_telepon',
        'poin_reward',
        'status_akun',
        'alasan_blokir',
    ];

    protected $hidden = [ 'password_hash', 'remember_token', ];
    protected $casts = [ 'email_verified_at' => 'datetime', 'poin_reward' => 'integer', ];

    public function getAuthPassword() {
        return $this->password_hash;
    }

    /** Akun yang diblokir admin atau sudah dihapus pemiliknya tidak boleh dipakai. */
    public function akunAktif(): bool
    {
        return strtolower((string) ($this->status_akun ?? 'aktif')) === 'aktif';
    }

    /** Alasan yang ditampilkan ke pemilik akun saat aksesnya ditolak. */
    public function pesanTidakAktif(): string
    {
        return 'Akun Anda diblokir.'
            . ($this->alasan_blokir ? " Alasan: {$this->alasan_blokir}." : '')
            . ' Silakan hubungi admin FoodLink.';
    }

    /** Email disimpan huruf kecil sejak versi ini, tetapi akun lama bisa berisi huruf besar. */
    public static function cariDenganSandi(string $email, string $sandi): ?self
    {
        return self::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
            ->get()
            ->first(fn (self $user) => Hash::check($sandi, $user->password_hash));
    }

    /** Akun yang sudah dihapus pemiliknya tidak bisa dibuka atau diaktifkan lagi dari panel admin. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->where('status_akun', '!=', 'Dihapus');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new UserResetPasswordNotification($token));
    }

    public function mutasiPoin()
    {
        return $this->hasMany(MutasiPoin::class, 'user_id', 'user_id');
    }

    // Relasi Transaksi (Pembelian)
    public function transaksi() {
        return $this->hasMany(Transaksi::class, 'user_id', 'user_id');
    }

    // Relasi Barter (Sudah ada)
    public function barterDiajukan() {
        return $this->hasMany(Barter::class, 'pengaju_user_id', 'user_id');
    }

    // --- RELASI BARU ---
    /**
     * Satu User memiliki banyak riwayat Top-Up.
     */
    public function topups()
    {
        return $this->hasMany(TopupTransaction::class, 'user_id', 'user_id');
    }
}
