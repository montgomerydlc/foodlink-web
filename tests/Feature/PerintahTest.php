<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Produk;
use App\Models\Setting;
use App\Models\Transaksi;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerintahTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_mengisi_data_wajib_tanpa_menimpa(): void
    {
        config(['foodlink.superadmin_password' => 'dari-env-123']);
        $this->seed(DatabaseSeeder::class);

        $admin = Admin::where('username', 'superadmin')->firstOrFail();
        $this->assertTrue(Hash::check('dari-env-123', $admin->password_hash));
        Setting::where('key', 'biaya_layanan_user')->update(['value' => '2500']);
        config(['foodlink.superadmin_password' => 'yang-lain-123']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('admins', 1);
        $this->assertTrue(Hash::check('dari-env-123', $admin->fresh()->password_hash));
        $this->assertSame('2500', Setting::where('key', 'biaya_layanan_user')->value('value'));
        foreach (['kategori_usaha', 'kategori_produk', 'alasan_blokir_options'] as $tabel) {
            $this->assertGreaterThan(0, DB::table($tabel)->count(), $tabel);
        }
    }

    public function test_password_superadmin_tidak_pernah_bawaan(): void
    {
        config(['foodlink.superadmin_password' => null]);
        Artisan::call('db:seed', ['--force' => true]);

        $this->assertFalse(Hash::check('password12345', Admin::first()->password_hash));
        $this->assertStringContainsString('superadmin', Artisan::output());
    }

    public function test_data_contoh_bisa_langsung_dibelanjakan(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $token = $this->postJson('/api/login', ['email' => 'pembeli@contoh.test', 'password' => 'rahasia-123'])->assertOk()->json('token');
        $produk = Produk::where('nama_produk', 'Roti Tawar Gandum')->firstOrFail();
        $this->withToken($token)->postJson('/api/transaksi/checkout-poin', ['items' => [['produk_id' => $produk->produk_id, 'jumlah' => 1]]])
            ->assertOk()->assertJsonPath('status', Transaksi::PAID);
    }

    public function test_data_contoh_ditolak_di_database_jauh(): void
    {
        config(['database.connections.sqlite.driver' => 'pgsql', 'database.connections.sqlite.host' => 'db.contoh.com']);
        DB::connection()->setReconnector(fn () => null);
        $koneksi = new \Illuminate\Database\PostgresConnection(fn () => $this->fail('Tidak boleh menyentuh database.'), 'x', '', ['driver' => 'pgsql', 'host' => 'db.contoh.com']);
        DB::shouldReceive('connection')->andReturn($koneksi);

        $this->expectExceptionMessage('hanya boleh diisi ke database di komputer sendiri');
        (new DemoSeeder)->run();
    }

    public function test_perintah_harian_membersihkan_token_lama(): void
    {
        $user = User::factory()->create();
        $user->createToken('baru');
        $lama = $user->createToken('lama')->accessToken;
        $lama->forceFill(['created_at' => now()->subMinutes(config('sanctum.expiration') + 10)])->save();

        $this->artisan('foodlink:harian')->assertSuccessful();

        $this->assertSame(['baru'], $user->tokens()->pluck('name')->all());
    }

    public function test_migrasi_menyensor_kata_sandi_di_log_lama(): void
    {
        $obrolan = str_repeat('Resep nasi goreng. ', 40);
        $isi = ['username' => 'budi', 'password_hash' => 'KataSandiAsli', 'pengguna' => ['password_baru' => 'KataSandiAsli', 'umur' => 20], 'history' => [['content' => $obrolan]]];
        AuditLog::create(['user_type' => 'Admin', 'action' => 'x', 'method' => 'PUT', 'route_url' => 'x', 'payload' => $isi, 'ip_address' => '1.1.1.1']);

        (require database_path('migrations/2026_12_24_000006_hapus_kata_sandi_dari_audit_logs.php'))->up();

        $log = AuditLog::first()->payload;
        $this->assertStringNotContainsString('KataSandiAsli', json_encode($log));
        $this->assertSame(['budi', 20], [$log['username'], $log['pengguna']['umur']]);
        $this->assertSame($obrolan, $log['history'][0]['content'], 'Isi lama yang bukan rahasia tidak boleh ikut dipotong.');
    }

    public function test_migrasi_waktu_bisa_digeser_dan_dikembalikan(): void
    {
        $user = User::factory()->create();
        // updated_at ditulis versi baru, yang sudah memakai WIB sebelum migrasinya dijalankan.
        DB::table('users')->update(['created_at' => '2026-08-01 20:30:00', 'updated_at' => '2026-12-24 07:15:00', 'email_verified_at' => null]);
        $migrasi = require database_path('migrations/2026_12_24_000001_geser_waktu_sistem_ke_wib.php');

        $migrasi->up();
        $this->assertSame('2026-08-02 03:30:00', DB::table('users')->value('created_at'));
        $this->assertSame('2026-12-24 07:15:00', DB::table('users')->value('updated_at'));
        $this->assertNull(DB::table('users')->value('email_verified_at'));
        $migrasi->down();
        $this->assertSame('2026-08-01 20:30:00', DB::table('users')->where('user_id', $user->user_id)->value('created_at'));
    }
}
