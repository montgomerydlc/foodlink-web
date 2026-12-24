<?php

namespace Tests\Feature;

use App\Models\Mitra;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

class KeamananTest extends TestCase
{
    use RefreshDatabase;

    public function test_setiap_rute_punya_method_controller(): void
    {
        foreach (Route::getRoutes() as $rute) {
            $aksi = $rute->getActionName();
            if ($aksi === 'Closure') {
                continue;
            }

            [$kelas, $metode] = str_contains($aksi, '@') ? explode('@', $aksi) : [$aksi, '__invoke'];
            $this->assertTrue(method_exists($kelas, $metode), "{$rute->uri()} menuju {$aksi} yang tidak ada.");
            $this->assertTrue((new ReflectionClass($kelas))->getMethod($metode)->isPublic(), $aksi);
        }
    }

    public function test_header_keamanan_ada_di_semua_jawaban(): void
    {
        foreach (['/', '/admin/login', '/api/produk', '/alamat-yang-tidak-ada'] as $alamat) {
            $jawaban = $this->get($alamat);
            $jawaban->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString("object-src 'none'", $jawaban->headers->get('Content-Security-Policy'), $alamat);
        }
    }

    public function test_cookie_sesi_aman_di_produksi(): void
    {
        $berkas = fn () => (require config_path('session.php'))['secure'];
        $lama = $_SERVER['APP_ENV'] ?? null;

        try {
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
            $this->assertTrue($berkas());
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'local';
            $this->assertFalse((bool) $berkas(), 'Di komputer sendiri (http) cookie "Secure" membuat login gagal.');
        } finally {
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $lama ?? 'testing';
        }
    }

    public function test_setiap_pengunjung_dikenali_dari_ip_nya_sendiri(): void
    {
        foreach (range(1, 6) as $i) {
            $terakhir = $this->withHeader('X-Forwarded-For', '10.0.0.1')->postJson('/api/login', ['email' => 'a@contoh.com', 'password' => 'salah']);
        }
        $terakhir->assertStatus(429);

        $this->withHeader('X-Forwarded-For', '10.0.0.2')->postJson('/api/login', ['email' => 'a@contoh.com', 'password' => 'salah'])->assertUnauthorized();
    }

    public function test_csrf_hanya_dilewati_untuk_api(): void
    {
        $this->app['env'] = 'local'; // pemeriksaan CSRF dimatikan Laravel selama tes
        $this->post('/mitra/login', ['email_bisnis' => 'a@contoh.com', 'password' => 'x'])->assertStatus(419);
        $this->postJson('/api/login', ['email' => 'a@contoh.com', 'password' => 'x'])->assertUnauthorized();
    }

    public function test_logo_svg_lama_tidak_disajikan(): void
    {
        $svg = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $png = 'data:image/png;base64,' . base64_encode('png');
        $jahat = Mitra::factory()->create(['logo_mitra' => $svg]);
        $biasa = Mitra::factory()->create(['logo_mitra' => $png]);
        $produk = Produk::factory()->create(['foto_produk' => $svg]);

        $this->get("/mitra/{$jahat->mitra_id}/logo")->assertNotFound();
        $this->get("/mitra/produk/{$produk->produk_id}/image")->assertNotFound();
        $this->get("/mitra/{$biasa->mitra_id}/logo")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_pekerjaan_harian_butuh_kunci_rahasia(): void
    {
        $this->getJson('/api/cron/harian')->assertNotFound();
        $this->withToken('salah')->getJson('/api/cron/harian')->assertNotFound();
        $this->withToken('rahasia-cron-uji')->getJson('/api/cron/harian')->assertOk()->assertJsonStructure(['pesanan_dibatalkan', 'topup_ditutup', 'token_dihapus', 'cache_dihapus']);

        config(['foodlink.cron_secret' => null]);
        $this->withToken('')->getJson('/api/cron/harian')->assertNotFound();
    }

    public function test_beranda_tidak_menampilkan_kesalahan_database(): void
    {
        $this->app['db']->connection()->getSchemaBuilder()->drop('anggota_tims');

        $this->get('/')->assertOk()->assertDontSee('SQLSTATE')->assertDontSee('anggota_tims');
    }

    public function test_beranda_menghitung_yang_benar_benar_aktif(): void
    {
        Mitra::factory(2)->create();
        Mitra::factory()->menunggu()->create();
        User::factory()->create();
        User::factory()->diblokir()->create();

        $this->get('/')->assertOk()->assertViewHas('mitraCount', 2)->assertViewHas('userCount', 1);
    }

    public function test_pendaftaran_lewat_web(): void
    {
        $isi = ['nama_lengkap' => 'Budi', 'email' => 'Budi@Contoh.com', 'nomor_telepon' => '0812345678', 'jenis_kelamin' => 'Laki-laki', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'];
        $this->post('/user/register', $isi + ['poin_reward' => 999999])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'budi@contoh.com', 'poin_reward' => 0]);
        $this->app['auth']->guard('web')->logout();
        $this->post('/user/register', ['email' => 'BUDI@contoh.com', 'nomor_telepon' => '0899999999'] + $isi)->assertSessionHasErrors('email');
    }
}
