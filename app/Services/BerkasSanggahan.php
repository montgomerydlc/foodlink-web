<?php

namespace App\Services;

use App\Models\PenyanggahanMitra;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bukti sanggahan bisa berisi KTP atau surat usaha, sedangkan penyimpanan Supabase kita
 * bersifat publik: siapa pun yang tahu alamat berkasnya bisa membukanya. Karena itu isinya
 * dienkripsi dulu, dan hanya bisa dibuka admin lewat panel.
 *
 * Isi kolom "bukti_files": array {path, nama, mime} untuk berkas terenkripsi, atau teks
 * alamat berkas saja untuk sanggahan lama yang belum dienkripsi.
 */
class BerkasSanggahan
{
    private const MIME = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
    ];

    /** @return array{path: string, nama: string, mime: string} */
    public function simpan(UploadedFile $berkas): array
    {
        return $this->enkripsi($berkas->get(), $berkas->getClientOriginalName(), $berkas->getMimeType());
    }

    /** @return array{isi: string, nama: string, mime: string}|null */
    public function baca(PenyanggahanMitra $sanggahan, int $urutan): ?array
    {
        $berkas = $sanggahan->bukti_files[$urutan] ?? null;

        if (is_string($berkas)) {
            $isi = $this->isi($berkas);

            return $isi === null ? null : ['isi' => $isi, 'nama' => basename($berkas), 'mime' => $this->mimeDari($berkas)];
        }

        $isi = is_array($berkas) ? $this->isi($berkas['path']) : null;

        return $isi === null ? null : [
            'isi' => Crypt::decryptString($isi),
            'nama' => $berkas['nama'],
            'mime' => $berkas['mime'],
        ];
    }

    /**
     * Enkripsi bukti dari versi lama yang masih terbuka.
     *
     * Hanya untuk dijalankan di server, lewat /api/cron/harian. Kuncinya APP_KEY dan berkas aslinya
     * dihapus, jadi bila dijalankan dari laptop dengan APP_KEY lain, server tidak bisa membukanya lagi.
     *
     * @return int jumlah berkas yang dienkripsi
     */
    public function amankanYangLama(int $maks): int
    {
        $jumlah = 0;

        PenyanggahanMitra::whereNotNull('bukti_files')->eachById(function (PenyanggahanMitra $sanggahan) use (&$jumlah, $maks) {
            try {
                $jumlah += $this->amankan($sanggahan);
            } catch (Throwable $e) {
                report($e); // Satu berkas yang bermasalah tidak boleh menghalangi yang lain.
            }

            return $jumlah < $maks;
        }, column: 'sanggahan_id');

        return $jumlah;
    }

    private function amankan(PenyanggahanMitra $sanggahan): int
    {
        $lama = [];
        $daftar = $sanggahan->bukti_files ?? [];

        foreach ($daftar as $urutan => $berkas) {
            if (! is_string($berkas)) {
                continue;
            }

            $isi = $this->isi($berkas);
            if ($isi === null) {
                continue; // Berkasnya sudah tidak ada, biarkan catatannya apa adanya.
            }

            $daftar[$urutan] = $this->enkripsi($isi, basename($berkas), $this->mimeDari($berkas));
            $lama[] = $berkas;
        }

        if ($lama !== []) {
            $sanggahan->update(['bukti_files' => $daftar]);
            // Berkas asli baru dihapus setelah catatannya menunjuk ke versi terenkripsi.
            Storage::delete($lama);
        }

        return count($lama);
    }

    /** Null bila berkasnya sudah tidak ada. Tanpa pemeriksaan ini penyimpanan di server melempar kesalahan. */
    private function isi(string $path): ?string
    {
        return Storage::exists($path) ? Storage::get($path) : null;
    }

    /** @return array{path: string, nama: string, mime: string} */
    private function enkripsi(string $isi, string $nama, string $mime): array
    {
        $path = 'sanggahan/' . Str::uuid() . '.enc';
        Storage::put($path, Crypt::encryptString($isi));

        return ['path' => $path, 'nama' => $nama, 'mime' => $mime];
    }

    private function mimeDari(string $path): string
    {
        return self::MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}
