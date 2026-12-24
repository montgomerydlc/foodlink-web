<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = [];

    public static function ambil($key, $default = null)
    {
        $setting = self::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    /**
     * Semua biaya yang berlaku. Baris yang belum ada di database memakai nilai awal
     * dari config/foodlink.php.
     *
     * @return array<string, float>
     */
    public static function biaya(): array
    {
        $awal = config('foodlink.biaya');
        $tersimpan = self::whereIn('key', array_keys($awal))->pluck('value', 'key');

        $hasil = [];
        foreach ($awal as $key => $info) {
            $hasil[$key] = (float) ($tersimpan[$key] ?? $info['nilai']);
        }

        return $hasil;
    }

    /** Pastikan semua biaya punya baris di database supaya bisa diatur dari panel admin. */
    public static function lengkapiBiaya(): void
    {
        foreach (config('foodlink.biaya') as $key => $info) {
            self::firstOrCreate(['key' => $key], ['label' => $info['label'], 'value' => $info['nilai']]);
        }
    }
}
