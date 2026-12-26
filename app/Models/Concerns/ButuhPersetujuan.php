<?php

namespace App\Models\Concerns;

use App\Models\Mitra;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kiriman yang baru tampil ke pembeli setelah disetujui SuperAdmin (slider dan notifikasi).
 * Tanpa mitra_id berarti dibuat admin sendiri, jadi langsung disetujui.
 */
trait ButuhPersetujuan
{
    public const MENUNGGU = 'Menunggu';
    public const DISETUJUI = 'Disetujui';
    public const DITOLAK = 'Ditolak';

    /** Batas pengajuan yang boleh menunggu sekaligus, supaya satu mitra tidak memenuhi antrean. */
    public const MAKS_MENUNGGU = 3;

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id', 'mitra_id');
    }

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', self::MENUNGGU);
    }

    /** Kiriman mitra ikut hilang selama akunnya diblokir. */
    public function scopeDariYangAktif(Builder $query): Builder
    {
        return $query->where('status', self::DISETUJUI)->where(fn (Builder $q) => $q
            ->whereNull('mitra_id')
            ->orWhereHas('mitra', fn (Builder $mitra) => $mitra->aktifDanTerverifikasi()));
    }

    /** Berubah setiap kali isinya disimpan. */
    public function versi(): string
    {
        return (string) $this->updated_at?->getTimestamp();
    }

    public static function antreanPenuh(Mitra $mitra): bool
    {
        return self::menunggu()->where('mitra_id', $mitra->mitra_id)->count() >= self::MAKS_MENUNGGU;
    }
}
