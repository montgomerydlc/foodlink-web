<?php

namespace App\Services;

use App\Models\Siaran;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Mengirim siaran langsung ke ponsel lewat Firebase Cloud Messaging. Semua ponsel berlangganan
 * satu topik, jadi satu permintaan cukup untuk berapa pun jumlah pembeli.
 *
 * Tanpa FIREBASE_CREDENTIALS layanan ini diam: aplikasi tetap mengambil siaran saat memeriksa berkala.
 */
class PushService
{
    private const LINGKUP = 'https://www.googleapis.com/auth/firebase.messaging';
    private const ALAMAT_TOKEN = 'https://oauth2.googleapis.com/token';
    /** Sama dengan topik yang dilanggani aplikasi. */
    private const TOPIK = 'siaran';

    public function aktif(): bool
    {
        return (string) config('services.firebase.credentials') !== '';
    }

    /** Kegagalan push tidak membatalkan siaran yang sudah terbit. */
    public function kirim(Siaran $siaran): bool
    {
        if (! $this->aktif()) {
            return false;
        }

        try {
            $kunci = $this->kunci();

            Http::withToken($this->token($kunci))->timeout(15)->post(
                "https://fcm.googleapis.com/v1/projects/{$kunci['project_id']}/messages:send",
                ['message' => [
                    'topic' => self::TOPIK,
                    // Hanya "data", tanpa "notification": aplikasinya sendiri yang menampilkan, supaya
                    // siaran yang sama tidak muncul dua kali bila pemeriksaan berkala lebih dulu.
                    'data' => array_map(strval(...), $siaran->untukAplikasi()),
                    'android' => ['priority' => 'HIGH'],
                ]]
            )->throw();

            return true;
        } catch (Throwable $e) {
            Log::error('Push Firebase gagal: ' . Str::limit($e->getMessage(), 500));

            return false;
        }
    }

    /** @return array{project_id: string, client_email: string, private_key: string} */
    private function kunci(): array
    {
        $isi = trim((string) config('services.firebase.credentials'));
        $kunci = json_decode(str_starts_with($isi, '{') ? $isi : (string) base64_decode($isi), true);

        foreach (['project_id', 'client_email', 'private_key'] as $wajib) {
            if (empty($kunci[$wajib])) {
                throw new RuntimeException("FIREBASE_CREDENTIALS tidak berisi {$wajib}.");
            }
        }

        return $kunci;
    }

    /** Token akses sementara dari Google, ditukar dengan surat bertanda tangan kunci kita. */
    private function token(array $kunci): string
    {
        $sekarang = now()->getTimestamp();
        $surat = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            . '.' . $this->base64Url(json_encode([
                'iss' => $kunci['client_email'],
                'scope' => self::LINGKUP,
                'aud' => self::ALAMAT_TOKEN,
                'iat' => $sekarang,
                'exp' => $sekarang + 3600,
            ], JSON_UNESCAPED_SLASHES));

        // Baris baru di dalam env sering tersimpan sebagai dua karakter "\n".
        $rahasia = openssl_pkey_get_private(str_replace('\n', "\n", $kunci['private_key']));
        if ($rahasia === false || ! openssl_sign($surat, $tandaTangan, $rahasia, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('private_key di FIREBASE_CREDENTIALS tidak bisa dibaca.');
        }

        return (string) Http::asForm()->timeout(15)->post(self::ALAMAT_TOKEN, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $surat . '.' . $this->base64Url($tandaTangan),
        ])->throw()->json('access_token');
    }

    private function base64Url(string $isi): string
    {
        return rtrim(strtr(base64_encode($isi), '+/', '-_'), '=');
    }
}
