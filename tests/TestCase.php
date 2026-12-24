<?php

namespace Tests;

use App\Services\MidtransService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Bantuan\MidtransPalsu;

abstract class TestCase extends BaseTestCase
{
    protected MidtransPalsu $midtrans;

    /**
     * Tes mengosongkan database, jadi sama sekali tidak boleh tersambung ke database sungguhan.
     */
    public function createApplication()
    {
        // Konfigurasi hasil "php artisan config:cache" mengabaikan phpunit.xml dan memakai .env.
        if (file_exists(__DIR__ . '/../bootstrap/cache/config.php')) {
            throw new RuntimeException('Tes dihentikan: jalankan "php artisan config:clear" dulu.');
        }

        // Server sungguhan memakai Postgres. TES_POSTGRES=<port> menjalankan tes yang sama di sana,
        // hanya pada database "foodlink_tes" di komputer ini.
        if ($port = getenv('TES_POSTGRES')) {
            $postgres = ['CONNECTION' => 'pgsql', 'HOST' => '127.0.0.1', 'PORT' => $port, 'DATABASE' => 'foodlink_tes', 'USERNAME' => 'postgres', 'PASSWORD' => 'postgres'];
            foreach ($postgres as $kunci => $nilai) {
                $_ENV["DB_{$kunci}"] = $_SERVER["DB_{$kunci}"] = $nilai;
            }
        }

        $app = parent::createApplication();

        $koneksi = $app['config']->get('database.connections.' . $app['config']->get('database.default'));
        $sqliteDiMemori = $koneksi['driver'] === 'sqlite' && $koneksi['database'] === ':memory:';
        $postgresPercobaan = $koneksi['driver'] === 'pgsql' && $koneksi['host'] === '127.0.0.1' && $koneksi['database'] === 'foodlink_tes';
        if (! $sqliteDiMemori && ! $postgresPercobaan) {
            throw new RuntimeException("Tes dihentikan: \"{$koneksi['database']}\" bukan database tes.");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Tidak ada tes yang boleh menghubungi layanan luar.
        Http::preventStrayRequests();
        // Seperti disk "s3" di server: berkas yang hilang atau gagal disimpan memunculkan kesalahan.
        Storage::fake('local', ['throw' => true]);
        $this->withoutVite();

        $this->midtrans = new MidtransPalsu();
        $this->app->instance(MidtransService::class, $this->midtrans);
    }
}
