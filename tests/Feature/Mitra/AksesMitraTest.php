<?php

namespace Tests\Feature\Mitra;

use App\Models\KategoriUsaha;
use App\Models\Mitra;
use App\Notifications\MitraResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AksesMitraTest extends TestCase
{
    use RefreshDatabase;

    private const FITUR = ['produk', 'produk/create', 'barter', 'barter/inbox', 'voucher', 'pesanan', 'riwayat-transaksi', 'pemasukan', 'rekening-bank', 'ulasan', 'insight', 'slider', 'siaran'];

    #[DataProvider('belumDisetujui')]
    public function test_fitur_berjualan_tertutup_sebelum_disetujui(string $status): void
    {
        $this->actingAs(Mitra::factory()->create(['status_verifikasi' => $status]), 'mitra');

        foreach (self::FITUR as $halaman) {
            $this->get("/mitra/{$halaman}")->assertRedirect(route('mitra.dashboard'));
        }
        $this->post('/mitra/produk', [])->assertRedirect(route('mitra.dashboard'));
        $this->get('/mitra/dashboard')->assertOk();
        $this->get('/mitra/profile')->assertOk();
    }

    public static function belumDisetujui(): array
    {
        return [['Pending'], ['Rejected']];
    }

    public function test_mitra_terverifikasi_bisa_membuka_semua_fitur(): void
    {
        $this->actingAs(Mitra::factory()->create(), 'mitra');

        foreach (self::FITUR as $halaman) {
            $this->get("/mitra/{$halaman}")->assertOk();
        }
    }

    public function test_mitra_yang_diblokir_dikeluarkan_dengan_alasannya(): void
    {
        $mitra = Mitra::factory()->create();
        $alasan = \App\Models\AlasanBlokirOption::create(['alasan_text' => '<script>alert(1)</script>']);
        $mitra->update(['status_akun' => 'Diblokir', 'alasan_blokir_option_id' => $alasan->alasan_id]);

        $this->actingAs($mitra, 'mitra')->get('/mitra/produk')->assertRedirect(route('mitra.login'));
        $this->assertGuest('mitra');
        $this->get(route('mitra.login'))->assertSee('Laman Penyanggahan')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_daftar_masuk_dan_ingat_saya(): void
    {
        $kategori = KategoriUsaha::create(['nama_kategori' => 'Kafe']);
        $isian = [
            'nama_mitra' => 'Kafe Baru', 'email_bisnis' => 'kafe@contoh.com', 'nomor_telepon' => '0812', 'alamat' => 'Bandung',
            'kategori_usaha_id' => $kategori->kategori_usaha_id, 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
            'status_verifikasi' => 'Verified', 'saldo_pemasukan' => 999999,
        ];
        $this->post('/mitra/register', $isian)->assertSessionHasErrors('latitude')->assertSessionDoesntHaveErrors('longitude');
        // Lintang dan bujur yang tertukar jatuh di luar Indonesia.
        $this->post('/mitra/register', $isian + ['latitude' => '107.6191', 'longitude' => '-6.9175'])->assertSessionHasErrors(['latitude', 'longitude']);
        $this->post('/mitra/register', $isian + ['latitude' => '-6.9175', 'longitude' => '107.6191'])->assertRedirect(route('mitra.dashboard'));

        $mitra = Mitra::where('email_bisnis', 'kafe@contoh.com')->firstOrFail();
        $this->assertSame(['Pending', 0, -6.9175, 107.6191], [$mitra->status_verifikasi, (int) $mitra->saldo_pemasukan, $mitra->latitude, $mitra->longitude]);

        $this->post('/mitra/logout');
        $this->post('/mitra/login', ['email_bisnis' => 'kafe@contoh.com', 'password' => 'rahasia-123', 'remember' => 'on'])->assertRedirect(route('mitra.dashboard'));
        $this->assertNotNull($mitra->fresh()->remember_token);
    }

    public function test_percobaan_masuk_dibatasi(): void
    {
        $mitra = Mitra::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->post('/mitra/login', ['email_bisnis' => $mitra->email_bisnis, 'password' => 'salah'])->assertSessionHasErrors();
        }
        $this->post('/mitra/login', ['email_bisnis' => $mitra->email_bisnis, 'password' => UserFactory::SANDI])->assertSessionHas('error');
        $this->assertGuest('mitra');
    }

    public function test_email_reset_yang_gagal_terkirim_bisa_langsung_diulang(): void
    {
        $isi = ['email_bisnis' => Mitra::factory()->create()->email_bisnis];

        config(['mail.from.address' => '']);
        $this->post('/mitra/forgot-password', $isi)->assertSessionHasErrors('email_bisnis');

        config(['mail.from.address' => 'noreply@contoh.test']);
        Mail::forgetMailers();
        $this->post('/mitra/forgot-password', $isi)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_lupa_password_tidak_membocorkan_email_terdaftar(): void
    {
        Notification::fake();
        $mitra = Mitra::factory()->create();

        $ada = $this->post('/mitra/forgot-password', ['email_bisnis' => $mitra->email_bisnis])->assertSessionHas('status');
        $pesan = session('status');
        $this->post('/mitra/forgot-password', ['email_bisnis' => 'tidak-ada@contoh.com'])->assertSessionHas('status', $pesan);

        $token = null;
        Notification::assertSentTo($mitra, MitraResetPasswordNotification::class, function ($n) use (&$token, $mitra) {
            $token = basename(parse_url($n->toMail($mitra)->actionUrl, PHP_URL_PATH));

            return true;
        });

        $isi = ['email_bisnis' => $mitra->email_bisnis, 'password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1'];
        $this->get("/mitra/reset-password/{$token}?email=" . urlencode($mitra->email_bisnis))->assertOk();
        $this->post('/mitra/reset-password', ['token' => 'salah'] + $isi)->assertSessionHasErrors('email_bisnis');
        $this->post('/mitra/reset-password', ['token' => $token] + $isi)->assertRedirect(route('mitra.login'));
        $this->assertTrue(Hash::check('sandi-baru-1', $mitra->fresh()->password_hash));
    }
}
