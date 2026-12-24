<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Tentukan guard untuk model ini.
     */
    protected $guard = 'admin';

    /**
     * Tentukan primary key kustom.
     */
    protected $primaryKey = 'admin_id';

    /**
     * Atribut yang dapat diisi.
     */
    protected $fillable = [
        'nama_lengkap',
        'username',
        'password_hash',
        'role',
        'saldo_pemasukan',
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

    /**
     * Check if the admin has a specific role
     */
    public function hasRole($role)
    {
        return trim($this->role) === $role;
    }

    /**
     * Check if the admin is a super admin
     */
    public function isSuperAdmin()
    {
        return $this->hasRole('SuperAdmin');
    }
    // -----------------------------------------------------------------

    // Relasi: 1 Admin (SuperAdmin) bisa punya banyak rekening
    public function rekeningBanks() {
        return $this->morphMany(RekeningBank::class, 'rekeningable');
    }
    // Relasi: 1 Admin bisa punya banyak request penarikan
    public function penarikanDana() {
        return $this->morphMany(PenarikanDana::class, 'penarikanable');
    }
    // Relasi: 1 Admin bisa punya banyak log pemasukan
    public function logKeuangan() {
        return $this->morphMany(LogKeuangan::class, 'penerima');
    }
    
}
