<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Models\AiChatSession;
use App\Models\Mitra;
use App\Models\User;
use App\Services\AsistenAiService;
use App\Services\InsightMitraService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Chat AI untuk halaman web (sesi login biasa) dan aplikasi Android (token Sanctum).
 */
class AIChatController extends Controller
{
    private const MAKS_KARAKTER_TAMU = 500;

    // Potongan percakapan sebelumnya yang ikut dikirim ke AI. Setiap karakternya dibayar.
    private const MAKS_RIWAYAT = 6;
    private const MAKS_KARAKTER_RIWAYAT = 4000;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if (Auth::guard('mitra')->attempt(['email_bisnis' => $data['email'], 'password' => $data['password']])) {
            $mitra = Auth::guard('mitra')->user();
            if ($mitra->status_akun === 'Diblokir') {
                Auth::guard('mitra')->logout();

                return response()->json(['success' => false, 'message' => $this->pesanMitraDiblokir()], 403);
            }
        } else {
            $user = User::cariDenganSandi($data['email'], $data['password']);
            if (! $user) {
                return response()->json(['success' => false, 'message' => 'Email atau password salah.'], 401);
            }
            if (! $user->akunAktif()) {
                return response()->json(['success' => false, 'message' => $user->pesanTidakAktif()], 403);
            }
            Auth::guard('web')->login($user);
        }

        $request->session()->regenerate();

        return response()->json(['success' => true, 'message' => 'Login berhasil.']);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('mitra')->logout();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true]);
    }

    public function getSessions(Request $request): JsonResponse
    {
        $pengguna = $this->pengguna($request);
        if (! $pengguna) {
            return response()->json(['success' => false, 'sessions' => []]);
        }

        return response()->json([
            'success' => true,
            'sessions' => $this->sesiMilik($pengguna)->orderByDesc('updated_at')->limit(100)->get(),
        ]);
    }

    public function createSession(Request $request): JsonResponse
    {
        $pengguna = $this->pengguna($request);
        if (! $pengguna) {
            return response()->json(['success' => false, 'message' => 'Harus login.']);
        }

        // Pakai lagi sesi yang masih kosong supaya daftarnya tidak penuh sesi tanpa isi.
        $sesi = $this->sesiMilik($pengguna)->doesntHave('messages')->latest('id')->first()
            ?? $this->buatSesi($pengguna, 'Sesi Chat Baru');

        return response()->json(['success' => true, 'session' => $sesi]);
    }

    public function getHistory(Request $request): JsonResponse
    {
        $pengguna = $this->pengguna($request);
        $sesi = $pengguna ? $this->sesiMilik($pengguna)->find((int) $request->query('session_id')) : null;
        if (! $sesi) {
            return response()->json(['success' => false, 'history' => []]);
        }

        return response()->json([
            'success' => true,
            'history' => $sesi->messages()->latest('id')->limit(200)->get()->reverse()->values(),
        ]);
    }

    public function getLimitStatus(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'limit' => $this->sisaJatah($request, $this->pengguna($request))]);
    }

    public function chat(Request $request, AsistenAiService $asisten, InsightMitraService $insight): JsonResponse
    {
        $data = $request->validate([
            'message' => 'required|string|max:1000',
            'session_id' => 'nullable|integer',
            'history' => 'nullable|array',
            'model' => ['nullable', 'string', 'in:' . implode(',', AsistenAiService::MODEL)],
            // Dari halaman Insight: asisten ikut membaca data toko mitra yang sedang masuk.
            'konteks' => 'nullable|in:insight',
        ]);

        $pengguna = $this->pengguna($request);
        $pesan = $data['message'];

        // Sesi mitra habis selagi halaman Insight terbuka: jangan dijawab umum seolah hasil analisis tokonya.
        if (! $pengguna && isset($data['konteks'])) {
            throw new AuthenticationException();
        }

        if (! $pengguna && mb_strlen($pesan) > self::MAKS_KARAKTER_TAMU) {
            return $this->tolak('Tanpa login, satu pesan maksimal ' . self::MAKS_KARAKTER_TAMU . ' karakter. Silakan login untuk mengirim pesan lebih panjang.', 422);
        }

        if ($alasan = $this->pakaiJatah($request, $pengguna)) {
            return $this->tolak($alasan, 429, $this->sisaJatah($request, $pengguna));
        }

        $sesi = $this->cariSesi($request, $pengguna, $data['session_id'] ?? null);
        $riwayat = $data['history'] ?? $this->percakapanTersimpan($sesi);

        // Tamu selalu memakai model bawaan.
        $petunjuk = isset($data['konteks']) && $pengguna instanceof Mitra && $pengguna->bolehBerjualan()
            ? $insight->petunjukAi($pengguna)
            : null;
        $jawaban = $asisten->jawab($pesan, $this->riwayat($riwayat), $pengguna ? ($data['model'] ?? null) : null, $petunjuk);

        if ($jawaban === null) {
            $this->kembalikanJatah($request, $pengguna);

            return $this->tolak('Maaf, asisten AI sedang tidak bisa menjawab. Silakan coba beberapa saat lagi.', 503);
        }

        $sesi = $this->catat($request, $pengguna, $sesi, $pesan, $jawaban);

        return response()->json([
            'success' => true,
            'reply' => $jawaban,
            'session_id' => $sesi->id,
            'limit' => $this->sisaJatah($request, $pengguna),
        ]);
    }

    /** Pembeli atau mitra yang sedang masuk. Null berarti tamu. */
    private function pengguna(Request $request): User|Mitra|null
    {
        $pengguna = Auth::guard('mitra')->user() ?? Auth::guard('sanctum')->user();

        // Aplikasi mengirim token yang sudah tidak berlaku: minta masuk lagi, jangan diam-diam dianggap tamu.
        if ($pengguna === null && $request->bearerToken()) {
            throw new AuthenticationException();
        }
        if ($pengguna instanceof User && ! $pengguna->akunAktif()) {
            throw new AturanBisnisException($pengguna->pesanTidakAktif(), 403);
        }
        if ($pengguna instanceof Mitra && $pengguna->status_akun === 'Diblokir') {
            throw new AturanBisnisException($this->pesanMitraDiblokir(), 403);
        }

        return $pengguna;
    }

    private function pesanMitraDiblokir(): string
    {
        return 'Akun mitra Anda sedang diblokir. Silakan ajukan sanggahan atau hubungi admin FoodLink.';
    }

    private function jenis(User|Mitra $pengguna): string
    {
        return $pengguna instanceof Mitra ? 'mitra' : 'user';
    }

    private function sesiMilik(User|Mitra $pengguna): Builder
    {
        return AiChatSession::where('user_id', $pengguna->getKey())->where('user_type', $this->jenis($pengguna));
    }

    private function buatSesi(User|Mitra $pengguna, string $judul): AiChatSession
    {
        return AiChatSession::create([
            'user_id' => $pengguna->getKey(),
            'user_type' => $this->jenis($pengguna),
            'title' => $judul,
        ]);
    }

    /** @return array<string, string|null> ciri sesi tamu; pemiliknya hanya bisa dikenali dari alamat IP */
    private function ciriTamu(Request $request): array
    {
        return ['user_type' => 'guest', 'user_id' => null, 'title' => $request->ip()];
    }

    /** Nomor sesi milik orang lain diperlakukan seperti sesi baru. */
    private function cariSesi(Request $request, User|Mitra|null $pengguna, ?int $sesiId): ?AiChatSession
    {
        if (! $sesiId) {
            return null;
        }

        return ($pengguna ? $this->sesiMilik($pengguna) : AiChatSession::where($this->ciriTamu($request)))->find($sesiId);
    }

    private function catat(Request $request, User|Mitra|null $pengguna, ?AiChatSession $sesi, string $pesan, string $jawaban): AiChatSession
    {
        if ($pengguna) {
            $judul = Str::limit($pesan, 30);
            $sesi ??= $this->buatSesi($pengguna, $judul);
            if ($sesi->messages()->doesntExist()) {
                $sesi->update(['title' => $judul]);
            }
        } else {
            $sesi ??= AiChatSession::create($this->ciriTamu($request));
        }

        $sesi->messages()->create(['role' => 'user', 'content' => $pesan]);
        $sesi->messages()->create(['role' => 'assistant', 'content' => $jawaban]);
        $sesi->touch(); // Naik ke urutan teratas di daftar riwayat.

        return $sesi;
    }

    /**
     * Dipakai bila pengirim hanya menyebut nomor sesinya. Tidak berlaku untuk tamu: beberapa
     * orang bisa memakai alamat IP yang sama, dan isi percakapannya tidak boleh saling terbaca.
     */
    private function percakapanTersimpan(?AiChatSession $sesi): array
    {
        if (! $sesi || $sesi->user_type === 'guest') {
            return [];
        }

        return $sesi->messages()->latest('id')->limit(self::MAKS_RIWAYAT)->get(['role', 'content'])->reverse()->toArray();
    }

    /** @return array<int, array{role: string, content: string}> */
    private function riwayat(array $kiriman): array
    {
        return collect($kiriman)
            ->filter(fn ($p) => is_array($p)
                && in_array($p['role'] ?? null, ['user', 'assistant'], true)
                && is_string($p['content'] ?? null))
            ->map(fn (array $p) => ['role' => $p['role'], 'content' => mb_substr($p['content'], 0, self::MAKS_KARAKTER_RIWAYAT)])
            ->take(-self::MAKS_RIWAYAT)
            ->values()
            ->all();
    }

    /**
     * Penghitung harian yang berlaku untuk pengirim ini, beserta batasnya. Tamu dihitung per
     * browser, ditambah batas per IP karena menghapus cookie akan memulai hitungan dari nol.
     *
     * @return array<string, int>
     */
    private function jatahHarian(Request $request, User|Mitra|null $pengguna): array
    {
        $hari = now()->toDateString();

        return $pengguna
            ? ["ai|{$hari}|{$this->jenis($pengguna)}|{$pengguna->getKey()}" => config('foodlink.ai.pesan_harian_member')]
            : [
                "ai|{$hari}|tamu|{$request->session()->getId()}" => config('foodlink.ai.pesan_harian_tamu'),
                "ai|{$hari}|ip|{$request->ip()}" => config('foodlink.ai.pesan_harian_ip'),
            ];
    }

    /** @return string|null alasan penolakan, atau null bila pesan boleh diproses */
    private function pakaiJatah(Request $request, User|Mitra|null $pengguna): ?string
    {
        $harian = $this->jatahHarian($request, $pengguna);
        $menit = 'ai|menit|' . array_key_first($harian);

        if (RateLimiter::tooManyAttempts($menit, config('foodlink.ai.pesan_per_menit'))) {
            return 'Anda mengirim pesan terlalu cepat. Silakan tunggu sebentar.';
        }
        RateLimiter::hit($menit);

        $sisaDetik = (int) now()->diffInSeconds(now()->endOfDay()) + 1;
        $melebihi = false;
        foreach ($harian as $kunci => $batas) {
            $melebihi = RateLimiter::hit($kunci, $sisaDetik) > $batas || $melebihi;
        }
        if (! $melebihi) {
            return null;
        }
        $this->kembalikanJatah($request, $pengguna);

        return $pengguna
            ? 'Batas pesan Anda hari ini sudah tercapai. Silakan coba lagi besok.'
            : 'Batas pesan tanpa login hari ini sudah tercapai. Silakan login untuk melanjutkan.';
    }

    private function kembalikanJatah(Request $request, User|Mitra|null $pengguna): void
    {
        foreach ($this->jatahHarian($request, $pengguna) as $kunci => $batas) {
            RateLimiter::decrement($kunci);
        }
    }

    /** @return array{max: int, used: int, remaining: int} */
    private function sisaJatah(Request $request, User|Mitra|null $pengguna): array
    {
        $harian = $this->jatahHarian($request, $pengguna);
        $batas = reset($harian);
        $terpakai = min($batas, (int) RateLimiter::attempts(array_key_first($harian)));

        $sisa = $batas;
        foreach ($harian as $kunci => $maks) {
            $sisa = min($sisa, RateLimiter::remaining($kunci, $maks));
        }

        return ['max' => $batas, 'used' => $terpakai, 'remaining' => max(0, $sisa)];
    }

    private function tolak(string $alasan, int $status, ?array $jatah = null): JsonResponse
    {
        // Halaman web membaca "reply", aplikasi membaca "message".
        return response()->json(
            ['success' => false, 'reply' => $alasan, 'message' => $alasan] + ($jatah ? ['limit' => $jatah] : []),
            $status
        );
    }
}
