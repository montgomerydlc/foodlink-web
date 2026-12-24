<?php

use App\Exceptions\AturanBisnisException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // Di Vercel semua permintaan lewat proxy. Tanpa ini semua pengunjung terlihat berasal
        // dari satu IP, sehingga pembatas percobaan login akan memblokir semuanya sekaligus.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        // --- Middleware Groups ---
        $middleware->append(\App\Http\Middleware\HeaderKeamanan::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\AuditTrailMiddleware::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\AuditTrailMiddleware::class);

        // --- Redirect Logic ---
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin', 'admin/*')) { return route('admin.login'); }
            if ($request->is('mitra', 'mitra/*')) { return route('mitra.login'); }
            return '/';
        });

        $middleware->redirectUsersTo(function (Request $request) {
            if ($request->is('admin/*') && Auth::guard('admin')->check()) { return route('admin.dashboard'); }
            if ($request->is('mitra/*') && Auth::guard('mitra')->check()) { return route('mitra.dashboard'); }
            return '/';
        });
        // --- End Redirect Logic ---

        // --- Pendaftaran Alias Middleware ---
        $middleware->alias([
            'role.admin' => \App\Http\Middleware\RoleMiddleware::class,
            'mitra.active' => \App\Http\Middleware\EnsureMitraIsActive::class,
            'mitra.verified' => \App\Http\Middleware\EnsureMitraIsVerified::class,
            'user.active' => \App\Http\Middleware\CheckUserIsActive::class,
            'audit' => \App\Http\Middleware\AuditTrailMiddleware::class,
        ]);
        // ------------------------------------

        // --- Validasi CSRF ---
        // Webhook Midtrans dan aplikasi Android tidak memakai cookie sesi.
        $middleware->validateCsrfTokens(except: ['api/*']);
    })
    ->withExceptions(function (Exceptions $exceptions) {

        // Aplikasi Android selalu mendapat JSON, tidak pernah halaman HTML atau pengalihan.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Penolakan yang wajar (stok habis, poin kurang) bukan kesalahan sistem.
        $exceptions->dontReport(AturanBisnisException::class);
        $exceptions->render(function (AturanBisnisException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Sesi Anda sudah berakhir. Silakan masuk kembali.'], 401);
            }
        });

        // Pesan bawaan Laravel menyebut nama kelas model, jadi tidak pantas dilihat pengguna.
        $exceptions->render(function (NotFoundHttpException|MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Data tidak ditemukan.'], $e->getStatusCode());
            }
        });

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->is('api/*')
                && $response->getStatusCode() >= 500
                && ! $e instanceof AturanBisnisException
                && ! config('app.debug')) {
                return response()->json(
                    ['message' => 'Terjadi gangguan di server. Silakan coba lagi beberapa saat lagi.'],
                    $response->getStatusCode()
                );
            }

            return $response;
        });
    })->create();
