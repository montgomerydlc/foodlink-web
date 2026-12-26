<?php

namespace App\Providers;

use App\Models\Laporan;
use App\Models\Siaran;
use App\Models\Slider;
use App\Services\MidtransService;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MidtransService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Semua panel memakai Bootstrap 5, bukan Tailwind bawaan Laravel.
        Paginator::useBootstrapFive();

        // .env di laptop pengembang pernah menunjuk ke database sungguhan. Perintah seperti
        // "migrate:fresh" ditolak kecuali databasenya memang ada di komputer ini.
        DB::prohibitDestructiveCommands(! $this->databaseLokal());

        $this->aturPembatas();

        // Jumlah yang menunggu keputusan, untuk angka di menu samping admin. Gagal menghitungnya
        // tidak boleh membuat seluruh panel admin ikut gagal terbuka.
        View::composer('admin.layouts.app', fn ($view) => $view->with('menunggu', rescue(fn () => DB::query()
            ->selectSub(Laporan::menunggu()->selectRaw('count(*)'), 'laporan')
            ->selectSub(Siaran::menunggu()->selectRaw('count(*)'), 'siaran')
            ->selectSub(Slider::menunggu()->selectRaw('count(*)'), 'slider')
            ->first())));
    }

    private function databaseLokal(): bool
    {
        $koneksi = config('database.connections.' . config('database.default'), []);

        if (($koneksi['driver'] ?? null) === 'sqlite') {
            return true;
        }

        $host = empty($koneksi['url']) ? ($koneksi['host'] ?? null) : parse_url($koneksi['url'], PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Batas per IP sengaja longgar: satu kampus atau satu operator seluler bisa berbagi satu IP.
     * Yang ketat adalah batas per akun.
     */
    private function aturPembatas(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('akun|' . $this->akun($request) . '|' . $request->ip())->response($this->tolak()),
            Limit::perMinute(60)->by('ip|' . $request->ip())->response($this->tolak()),
        ]);

        RateLimiter::for('daftar', fn (Request $request) =>
            Limit::perMinutes(10, 30)->by($request->ip())->response($this->tolak()));

        // Mengirim email ke alamat orang lain, jadi per alamatnya sangat dibatasi.
        RateLimiter::for('lupa-sandi', fn (Request $request) => [
            Limit::perMinutes(10, 3)->by('akun|' . $this->akun($request))->response($this->tolak()),
            Limit::perMinutes(10, 30)->by('ip|' . $request->ip())->response($this->tolak()),
        ]);

        RateLimiter::for('sanggahan', fn (Request $request) =>
            Limit::perHour(5)->by($this->akun($request) . '|' . $request->ip())->response($this->tolak()));

        // Kata sandi diminta ulang di sini, jadi pencuri token pun tidak bisa menebaknya terus-menerus.
        RateLimiter::for('ubah-akun', fn (Request $request) =>
            Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip())->response($this->tolak()));

        RateLimiter::for('laporan', fn (Request $request) =>
            Limit::perHour(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip())->response($this->tolak()));

        // Setiap checkout membuat tagihan di Midtrans.
        RateLimiter::for('checkout', fn (Request $request) =>
            Limit::perMinute(15)->by($request->user()?->getAuthIdentifier() ?? $request->ip())->response($this->tolak()));
    }

    private function akun(Request $request): string
    {
        foreach (['email', 'email_bisnis', 'username'] as $field) {
            if (is_string($request->input($field))) {
                return mb_strtolower(trim($request->input($field)));
            }
        }

        return '';
    }

    private function tolak(): Closure
    {
        return function (Request $request, array $headers) {
            $detik = (int) ($headers['Retry-After'] ?? 60);
            $lama = $detik < 60 ? "{$detik} detik" : (int) ceil($detik / 60) . ' menit';
            $pesan = "Terlalu banyak percobaan. Silakan coba lagi dalam {$lama}.";

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $pesan], 429, $headers);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', $pesan);
        };
    }
}
