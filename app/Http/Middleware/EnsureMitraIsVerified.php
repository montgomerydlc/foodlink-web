<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fitur berjualan hanya untuk mitra yang sudah diverifikasi admin. Menyembunyikan menunya
 * saja tidak cukup, karena alamatnya masih bisa diketik langsung.
 */
class EnsureMitraIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $mitra = Auth::guard('mitra')->user();

        if ($mitra?->status_verifikasi !== 'Verified') {
            $pesan = $mitra?->status_verifikasi === 'Rejected'
                ? 'Pendaftaran Anda ditolak, jadi fitur ini tidak bisa digunakan. Silakan hubungi admin FoodLink.'
                : 'Akun Anda masih menunggu verifikasi admin. Fitur ini terbuka setelah akun disetujui.';

            return redirect()->route('mitra.dashboard')->with('error', $pesan);
        }

        return $next($request);
    }
}
