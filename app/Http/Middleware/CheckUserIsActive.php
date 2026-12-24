<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak pembeli yang akunnya diblokir atau sudah dihapus, walaupun tokennya masih ada.
 */
class CheckUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->akunAktif()) {
            $user->tokens()->delete();

            return response()->json(['message' => $user->pesanTidakAktif()], 403);
        }

        return $next($request);
    }
}
