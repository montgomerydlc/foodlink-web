<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\UserResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class AkunTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private function masuk(User $user, string $nama = 'hp'): static
    {
        return $this->withToken($user->createToken($nama)->plainTextToken);
    }

    /** Setiap permintaan memakai pengguna dari tokennya sendiri, bukan sisa permintaan sebelumnya. */
    private function gantiToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_daftar_lalu_langsung_bisa_dipakai(): void
    {
        $jawaban = $this->postJson('/api/register', [
            'nama_lengkap' => 'Budi', 'email' => 'Budi@Contoh.com',
            'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
            'nomor_telepon' => '081234567890', 'jenis_kelamin' => 'Laki-laki',
        ])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'budi@contoh.com', 'nomor_telepon' => '081234567890', 'poin_reward' => 0]);
        $this->withToken($jawaban->json('token'))->getJson('/api/profile')->assertOk()->assertJsonPath('user.nama_lengkap', 'Budi');
    }

    public function test_aplikasi_lama_masih_bisa_mendaftar_dengan_empat_isian(): void
    {
        $this->postJson('/api/register', [
            'nama_lengkap' => 'Budi', 'email' => 'budi@contoh.com',
            'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
        ])->assertCreated();
    }

    public function test_pendaftaran_yang_salah_ditolak(): void
    {
        User::factory()->create(['email' => 'budi@contoh.com', 'nomor_telepon' => '081234567890']);
        $benar = ['nama_lengkap' => 'Budi', 'email' => 'baru@contoh.com', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'];

        foreach ([
            ['email' => 'bukan-email'], ['email' => 'budi@gmail'], ['email' => 'BUDI@contoh.com'], ['password' => 'pendek', 'password_confirmation' => 'pendek'],
            ['password_confirmation' => 'beda-sandi'], ['nomor_telepon' => 'abc'], ['nomor_telepon' => '081234567890'], ['jenis_kelamin' => 'x'],
        ] as $ubahan) {
            $this->postJson('/api/register', $ubahan + $benar)->assertStatus(422);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_masuk_tidak_membedakan_huruf_besar_pada_email(): void
    {
        User::factory()->create(['email' => 'Budi@Contoh.com']);

        $this->postJson('/api/login', ['email' => 'budi@contoh.COM', 'password' => UserFactory::SANDI])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', ['email' => 'budi@contoh.com', 'password' => 'salah'])->assertUnauthorized();
    }

    public function test_percobaan_masuk_dibatasi(): void
    {
        User::factory()->create(['email' => 'budi@contoh.com']);

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/login', ['email' => 'budi@contoh.com', 'password' => 'salah'])->assertUnauthorized();
        }
        $this->postJson('/api/login', ['email' => 'BUDI@contoh.com', 'password' => UserFactory::SANDI])
            ->assertStatus(429)
            ->assertJsonPath('success', false);

        // Akun lain dari jaringan yang sama tidak ikut terblokir.
        User::factory()->create(['email' => 'siti@contoh.com']);
        $this->postJson('/api/login', ['email' => 'siti@contoh.com', 'password' => UserFactory::SANDI])->assertOk();
    }

    public function test_akun_diblokir_tidak_bisa_masuk_dan_tokennya_dicabut(): void
    {
        $user = User::factory()->create();
        $this->masuk($user)->getJson('/api/profile')->assertOk();

        $user->update(['status_akun' => 'Diblokir', 'alasan_blokir' => 'Spam']);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/profile')->assertForbidden()->assertJsonPath('message', 'Akun Anda diblokir. Alasan: Spam. Silakan hubungi admin FoodLink.');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => UserFactory::SANDI])->assertForbidden();
    }

    public function test_tanpa_token_mendapat_json_401(): void
    {
        $this->get('/api/profile')->assertUnauthorized()->assertJsonPath('message', 'Sesi Anda sudah berakhir. Silakan masuk kembali.');
    }

    public function test_keluar_mencabut_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('hp')->plainTextToken;
        $lain = $user->createToken('tablet')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->gantiToken($token)->getJson('/api/profile')->assertUnauthorized();
        $this->gantiToken($lain)->getJson('/api/profile')->assertOk();
    }

    public function test_token_kedaluwarsa_setelah_batas_yang_diatur(): void
    {
        $this->assertNotNull(config('sanctum.expiration'));
        $token = User::factory()->create()->createToken('hp')->plainTextToken;

        $this->travel(config('sanctum.expiration') + 1)->minutes();
        $this->withToken($token)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_ganti_kata_sandi_butuh_yang_lama_dan_mengeluarkan_perangkat_lain(): void
    {
        $user = User::factory()->create();
        $lain = $user->createToken('perangkat lain')->plainTextToken;
        $token = $user->createToken('hp')->plainTextToken;
        $baru = ['password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1'];

        $this->gantiToken($token)->putJson('/api/profile/update', $baru)->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile/update', $baru + ['current_password' => 'salah'])->assertStatus(422);
        $this->putJson('/api/profile/update', $baru + ['current_password' => UserFactory::SANDI])->assertOk();

        $this->assertTrue(Hash::check('sandi-baru-1', $user->fresh()->password_hash));
        $this->gantiToken($token)->getJson('/api/profile')->assertOk();
        $this->gantiToken($lain)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_ganti_email_butuh_kata_sandi_tetapi_nama_tidak(): void
    {
        $user = User::factory()->create(['email' => 'lama@contoh.com']);

        $this->masuk($user)->putJson('/api/profile/update', ['nama_lengkap' => 'Nama Baru', 'email' => 'LAMA@contoh.com'])->assertOk();
        $this->putJson('/api/profile/update', ['email' => 'baru@contoh.com'])->assertStatus(422);
        $this->putJson('/api/profile/update', ['email' => 'baru@contoh.com', 'current_password' => UserFactory::SANDI])->assertOk();

        $this->assertSame(['Nama Baru', 'baru@contoh.com'], [$user->fresh()->nama_lengkap, $user->fresh()->email]);
    }

    public function test_poin_dan_status_tidak_bisa_diubah_lewat_profil(): void
    {
        $user = User::factory()->create();
        $this->masuk($user)->putJson('/api/profile/update', ['nama_lengkap' => 'X', 'poin_reward' => 999999, 'status_akun' => 'Admin'])->assertOk();

        $this->assertSame(0, $user->fresh()->poin_reward);
        $this->assertSame('Aktif', $user->fresh()->status_akun);
    }

    public function test_email_reset_yang_gagal_terkirim_bisa_langsung_diulang(): void
    {
        $user = User::factory()->create();

        config(['mail.from.address' => '']);
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(503);

        config(['mail.from.address' => 'noreply@contoh.test']);
        Mail::forgetMailers();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_lupa_kata_sandi_dari_aplikasi_sampai_selesai(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'Budi@contoh.com']);
        $tokenLama = $user->createToken('hp')->plainTextToken;

        $terdaftar = $this->postJson('/api/forgot-password', ['email' => 'budi@contoh.com'])->assertOk()->json('message');
        $tidak = $this->postJson('/api/forgot-password', ['email' => 'tidak-ada@contoh.com'])->assertOk()->json('message');
        $this->assertSame($terdaftar, $tidak);

        $tautan = null;
        Notification::assertSentTo($user, UserResetPasswordNotification::class, function ($notifikasi) use ($user, &$tautan) {
            $tautan = $notifikasi->toMail($user)->actionUrl;

            return true;
        });

        $this->get($tautan)->assertOk()->assertSee('Buat Kata Sandi Baru');
        $token = basename(parse_url($tautan, PHP_URL_PATH));
        $isi = ['token' => $token, 'email' => $user->email, 'password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1'];

        $this->post('/user/reset-password', $isi)->assertRedirect(route('user.password.selesai'));
        $this->get(route('user.password.selesai'))->assertOk();

        $this->assertTrue(Hash::check('sandi-baru-1', $user->fresh()->password_hash));
        $this->gantiToken($tokenLama)->getJson('/api/profile')->assertUnauthorized();
        // Tautan yang sama tidak bisa dipakai dua kali.
        $this->from($tautan)->post('/user/reset-password', $isi)->assertRedirect($tautan)->assertSessionHasErrors('email');
    }

    public function test_hapus_akun_menghapus_data_pribadi_tetapi_menyimpan_riwayat(): void
    {
        $user = User::factory()->poin(100000)->create(['email' => 'budi@contoh.com']);
        $pesanan = $this->pesananPoin(user: $user);

        $this->masuk($user)->postJson('/api/profile/hapus', ['password' => 'salah'])->assertStatus(422);
        $this->postJson('/api/profile/hapus', ['password' => UserFactory::SANDI])->assertStatus(409);

        $pesanan->update(['status_pemesanan' => 'Selesai']);
        $this->postJson('/api/profile/hapus', ['password' => UserFactory::SANDI])->assertOk();

        $user->refresh();
        $this->assertSame(['Pengguna Dihapus', null, 'Dihapus', 0], [$user->nama_lengkap, $user->nomor_telepon, $user->status_akun, $user->poin_reward]);
        $this->assertDatabaseMissing('users', ['email' => 'budi@contoh.com']);
        $this->assertDatabaseHas('transaksi', ['transaksi_id' => $pesanan->transaksi_id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/login', ['email' => 'budi@contoh.com', 'password' => UserFactory::SANDI])->assertUnauthorized();

        // Emailnya boleh dipakai mendaftar lagi.
        $this->postJson('/api/register', ['nama_lengkap' => 'Budi', 'email' => 'budi@contoh.com', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'])->assertCreated();
    }
}
