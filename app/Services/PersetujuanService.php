<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\MitraNotifikasi;
use App\Models\Siaran;
use App\Models\Slider;
use Illuminate\Support\Facades\DB;

/**
 * Keputusan SuperAdmin atas kiriman mitra. Hasilnya masuk ke Inbox Pengumuman di dashboard mitra.
 */
class PersetujuanService
{
    /** @param  ?string  $versi  versi() dari isi yang dilihat admin saat memutuskan */
    public function putuskan(Slider|Siaran $pengajuan, bool $disetujui, ?string $catatan, ?string $versi = null): Slider|Siaran
    {
        return DB::transaction(function () use ($pengajuan, $disetujui, $catatan, $versi) {
            $pengajuan = $pengajuan->newQuery()->lockForUpdate()->findOrFail($pengajuan->getKey());

            // Dua admin bisa membuka halaman yang sama. Notifikasi tidak boleh terkirim dua kali.
            if ($pengajuan->status !== $pengajuan::MENUNGGU) {
                throw new AturanBisnisException('Pengajuan ini sudah diputuskan sebelumnya.');
            }
            // Mitra bisa mengganti isinya selagi halaman admin terbuka. Yang belum dilihat tidak boleh lolos.
            if ($versi !== null && $versi !== $pengajuan->versi()) {
                throw new AturanBisnisException('Isi pengajuan ini baru saja diubah mitra. Periksa lagi isinya sebelum memutuskan.');
            }
            // Push yang sudah sampai di ponsel tidak bisa ditarik lagi.
            if ($disetujui && ! $pengajuan->mitra?->bolehBerjualan()) {
                throw new AturanBisnisException('Akun mitra ini sedang tidak aktif, jadi pengajuannya tidak bisa disetujui.');
            }

            $pengajuan->fill([
                'status' => $disetujui ? $pengajuan::DISETUJUI : $pengajuan::DITOLAK,
                'catatan_admin' => $catatan,
                'diputuskan_pada' => now(),
            ]);
            if ($disetujui) {
                // Slider yang dulu disembunyikan ikut tampil lagi, seperti yang dikabarkan ke mitranya.
                $pengajuan->fill($pengajuan instanceof Siaran ? ['terbit_pada' => now()] : ['aktif' => true]);
            }
            $pengajuan->save();

            $this->kabariMitra($pengajuan, $disetujui);

            return $pengajuan;
        });
    }

    private function kabariMitra(Slider|Siaran $pengajuan, bool $disetujui): void
    {
        $sebutan = $pengajuan instanceof Slider ? 'Slider' : 'Notifikasi';
        $hasil = $disetujui
            ? ($pengajuan instanceof Slider ? 'sudah disetujui dan sebentar lagi tampil di beranda aplikasi.' : 'sudah disetujui dan dikirim ke pembeli.')
            : 'belum bisa disetujui.';

        MitraNotifikasi::create([
            'mitra_id' => $pengajuan->mitra_id,
            'judul' => $sebutan . ($disetujui ? ' disetujui' : ' ditolak'),
            'pesan' => "{$sebutan} \"{$pengajuan->judul}\" {$hasil}" . ($pengajuan->catatan_admin ? " Catatan admin: {$pengajuan->catatan_admin}" : ''),
        ]);
    }
}
