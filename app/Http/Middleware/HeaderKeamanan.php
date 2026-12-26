<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HeaderKeamanan
{
    /**
     * Sumber yang memang dipakai halaman FoodLink. Menambah pustaka dari CDN lain
     * berarti menambahkannya juga di sini.
     */
    private const CSP = [
        "default-src 'self'",
        // Banyak halaman memakai skrip di dalam HTML, karena itu 'unsafe-inline' masih diperlukan.
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.datatables.net https://cdnjs.cloudflare.com https://code.jquery.com https://unpkg.com https://www.googletagmanager.com https://va.vercel-scripts.com",
        "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.datatables.net https://cdnjs.cloudflare.com https://unpkg.com https://fonts.googleapis.com",
        "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://unpkg.com",
        // Foto produk dan logo berasal dari penyimpanan Supabase dan layanan avatar.
        "img-src 'self' data: blob: https:",
        // Google Analytics mengirim datanya ke beberapa domain Google sekaligus. Nominatim mencari alamat toko di peta.
        "connect-src 'self' https://api.github.com https://nominatim.openstreetmap.org https://*.google-analytics.com https://*.googletagmanager.com https://*.google.com https://*.google.co.id https://*.g.doubleclick.net https://vitals.vercel-insights.com",
        "frame-src 'self' https://www.googletagmanager.com https://td.doubleclick.net",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->add([
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self)',
        ]);

        // "npm run dev" memuat skrip dari server Vite, yang akan diblokir aturan ini.
        if (! is_file(public_path('hot')) && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', self::CSP));
        }

        return $response;
    }
}
