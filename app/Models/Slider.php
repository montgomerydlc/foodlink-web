<?php

namespace App\Models;

use App\Models\Concerns\ButuhPersetujuan;
use App\Models\Concerns\WaktuWib;
use App\Support\Berkas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Gambar geser di beranda aplikasi.
 */
class Slider extends Model
{
    use ButuhPersetujuan, WaktuWib;

    // Isian formulir yang ditolak dititipkan di cookie sesi, dan browser membuang cookie di atas 4 KB.
    // Deskripsi yang lebih panjang dari ini membuat isian beserta pesan galatnya hilang.
    public const MAKS_DESKRIPSI = 700;

    protected $table = 'slider';
    protected $primaryKey = 'slider_id';

    protected $fillable = [
        'mitra_id', // kosong = dibuat SuperAdmin
        'judul',
        'deskripsi',
        'gambar',
        'status',
        'aktif',
        'urutan',
        'catatan_admin',
        'diputuskan_pada',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'urutan' => 'integer',
        'diputuskan_pada' => 'datetime',
    ];

    /** Yang tampil di beranda aplikasi saat ini. */
    public function scopeTampil(Builder $query): Builder
    {
        return $query->dariYangAktif()->where('aktif', true)->orderBy('urutan')->orderByDesc('slider_id');
    }

    /** Tanpa gambar baru, yang lama tetap dipakai. Gambar yang diganti dihapus oleh PemeliharaanService. */
    public function simpanIsi(array $isi, ?UploadedFile $gambar): void
    {
        unset($isi['gambar']);
        if ($gambar) {
            $isi['gambar'] = $gambar->store('slider');
        }

        DB::transaction(function () use ($isi) {
            // Admin bisa memutuskan slider ini selagi gambarnya diunggah. Tanpa dibaca ulang, status
            // "Menunggu" dianggap tidak berubah, sehingga isi baru ikut disetujui tanpa pernah dilihat.
            if ($this->exists) {
                $this->setRawAttributes(self::lockForUpdate()->findOrFail($this->slider_id)->getAttributes(), true);
            }
            $this->fill($isi)->save();
        });
    }

    public function urlGambar(): ?string
    {
        return Berkas::url($this->gambar);
    }
}
