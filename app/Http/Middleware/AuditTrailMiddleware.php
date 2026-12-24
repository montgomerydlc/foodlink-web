<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Support\PenyensorData;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditTrailMiddleware
{
    /** Pratinjau biaya tidak mengubah data apa pun, dan isi chat sudah tersimpan di tabelnya sendiri. */
    private const TIDAK_DICATAT = ['api.transaksi.hitung', 'api.chat'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Hanya catat metode yang mengubah data
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && ! in_array($request->route()?->getName(), self::TIDAK_DICATAT, true)) {
            try {
                $this->catat($request);
            } catch (Throwable $e) {
                // Pekerjaan pengguna sudah selesai. Gagal mencatat tidak boleh membuatnya tampak gagal.
                Log::error('Log aktivitas gagal disimpan: ' . $e->getMessage());
            }
        }

        return $response;
    }

    private function catat(Request $request): void
    {
        [$jenis, $id, $nama] = $this->pelaku();

        AuditLog::create([
            'user_type' => $jenis,
            'user_id' => $id,
            'user_name' => $nama,
            'action' => $this->namaAksi($request),
            'method' => $request->method(),
            // Tanpa query string, karena di situ bisa ada token.
            'route_url' => Str::limit($request->url(), 250, ''),
            'payload' => PenyensorData::sensor($this->isi($request)),
            'ip_address' => $request->ip(),
        ]);
    }

    /** @return array{0: string, 1: ?int, 2: ?string} */
    private function pelaku(): array
    {
        if ($admin = Auth::guard('admin')->user()) {
            return ['Admin', $admin->admin_id, "{$admin->nama_lengkap} ({$admin->role})"];
        }
        if ($mitra = Auth::guard('mitra')->user()) {
            return ['Mitra', $mitra->mitra_id, $mitra->nama_mitra];
        }
        if ($user = Auth::guard('web')->user()) {
            return ['User', $user->user_id, $user->nama_lengkap];
        }
        if ($user = Auth::guard('sanctum')->user()) {
            return ['User (API)', $user->user_id, $user->nama_lengkap];
        }

        return ['Guest/System', null, null];
    }

    /** Isi permintaan, dengan berkas unggahan diganti namanya saja. */
    private function isi(Request $request): array
    {
        $isi = $request->except(['_token', '_method']);

        array_walk_recursive($isi, function (&$nilai) {
            if ($nilai instanceof UploadedFile) {
                $nilai = '[BERKAS: ' . $nilai->getClientOriginalName() . ']';
            }
        });

        return $isi;
    }

    private function namaAksi(Request $request): string
    {
        $nama = $request->route()?->getName();

        return $nama ? 'Aksi: ' . $nama : 'Mengakses URL';
    }
}
