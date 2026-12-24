<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AlasanBlokirOption;
use App\Models\AuditLog;
use App\Models\KategoriUsaha;
use App\Models\Mitra;
use App\Models\Produk;
use App\Models\Setting;
use App\Models\User;
use App\Services\AkunService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superAdmin = Admin::factory()->superAdmin()->create(), 'admin');
    }

    public function test_masuk_ingat_saya_dan_batas_percobaan(): void
    {
        $this->post('/admin/logout')->assertRedirect(route('admin.login'));

        $this->post('/admin/login', ['username' => $this->superAdmin->username, 'password' => UserFactory::SANDI, 'remember' => 'on'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($this->superAdmin->fresh()->remember_token);
        $this->post('/admin/logout');

        foreach (range(1, 5) as $i) {
            $this->post('/admin/login', ['username' => $this->superAdmin->username, 'password' => 'salah']);
        }
        $this->post('/admin/login', ['username' => $this->superAdmin->username, 'password' => UserFactory::SANDI])->assertSessionHas('error');
        $this->assertGuest('admin');
    }

    public function test_admin_biasa_tidak_bisa_membuka_menu_superadmin(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        foreach (['pengaturan', 'admins', 'alasan-blokir', 'pemasukan', 'rekening-bank', 'review-penarikan', 'anggota-tim', 'audit-logs'] as $menu) {
            $this->get("/admin/{$menu}")->assertForbidden();
        }
        $this->put('/admin/pengaturan', ['settings' => ['biaya_layanan_user' => 0]])->assertForbidden();
        $this->get('/admin/users')->assertOk();
    }

    public function test_poin_yang_dibelanjakan_saat_formulir_terbuka_tidak_muncul_lagi(): void
    {
        $user = User::factory()->poin(50000)->create();
        $isian = [
            'nama_lengkap' => $user->nama_lengkap, 'email' => $user->email, 'nomor_telepon' => $user->nomor_telepon,
            'jenis_kelamin' => $user->jenis_kelamin, 'poin_reward' => 60000, 'poin_semula' => 50000,
        ];
        $this->pesananPoin(user: $user); // 23.200

        $this->put("/admin/users/{$user->user_id}", $isian)->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $this->assertSame(36800, $user->fresh()->poin_reward);
        $this->assertDatabaseHas('mutasi_poin', ['user_id' => $user->user_id, 'tipe' => 'penyesuaian', 'jumlah' => 10000]);
    }

    public function test_user_tanpa_telepon_bisa_disunting_dan_sandi_barunya_mengeluarkan_perangkat(): void
    {
        $user = User::factory()->create(['nomor_telepon' => null, 'jenis_kelamin' => null]);
        $user->createToken('hp');

        $this->put("/admin/users/{$user->user_id}", [
            'nama_lengkap' => 'Baru', 'email' => $user->email, 'poin_reward' => 0, 'poin_semula' => 0, 'password_hash' => 'sandi-baru-1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('sandi-baru-1', $user->fresh()->password_hash));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_blokir_dan_buka_blokir_user(): void
    {
        $alasan = AlasanBlokirOption::create(['alasan_text' => 'Spam']);
        $user = User::factory()->create();
        $user->createToken('hp');

        $this->patch("/admin/users/{$user->user_id}/block")->assertSessionHasErrors('alasan_blokir_id');
        $this->patch("/admin/users/{$user->user_id}/block", ['alasan_blokir_id' => $alasan->alasan_id])->assertSessionHas('success');
        $this->assertSame(['Diblokir', 'Spam'], [$user->fresh()->status_akun, $user->fresh()->alasan_blokir]);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->patch("/admin/users/{$user->user_id}/unblock")->assertSessionHas('success');
        $this->assertTrue($user->fresh()->akunAktif());
    }

    public function test_akun_yang_dihapus_pemiliknya_tidak_bisa_dihidupkan_lagi(): void
    {
        $user = User::factory()->create();
        app(AkunService::class)->hapus($user);

        $this->patch("/admin/users/{$user->user_id}/unblock")->assertNotFound();
        $this->get("/admin/users/{$user->user_id}/edit")->assertNotFound();
        $this->get('/admin/users')->assertOk()->assertDontSee('Pengguna Dihapus');
    }

    public function test_verifikasi_tolak_dan_blokir_mitra(): void
    {
        $mitra = Mitra::factory()->menunggu()->create();
        $alasan = AlasanBlokirOption::create(['alasan_text' => 'Makanan basi']);

        $this->patch("/admin/mitra/{$mitra->mitra_id}/reject")->assertSessionHas('success');
        $this->get('/admin/mitra')->assertSee(route('admin.mitra.verify', $mitra), false);
        $this->patch("/admin/mitra/{$mitra->mitra_id}/verify")->assertSessionHas('success');
        $this->assertSame('Verified', $mitra->fresh()->status_verifikasi);

        $this->patch("/admin/mitra/{$mitra->mitra_id}/block", ['alasan_blokir_option_id' => $alasan->alasan_id])->assertSessionHas('success');
        $this->get("/admin/mitra/{$mitra->mitra_id}")->assertOk()->assertSee('Makanan basi');
        $this->patch("/admin/mitra/{$mitra->mitra_id}/unblock")->assertSessionHas('success');
        $this->assertSame(['Aktif', null], [$mitra->fresh()->status_akun, $mitra->fresh()->alasan_blokir_option_id]);
    }

    public function test_kata_sandi_mitra_bisa_diganti_dari_formulir_edit(): void
    {
        $mitra = Mitra::factory()->create();
        $this->get("/admin/mitra/{$mitra->mitra_id}/edit")->assertOk()->assertSee('name="password_baru"', false)->assertSee('name="password_baru_confirmation"', false);

        $isian = $mitra->only(['nama_mitra', 'email_bisnis', 'nomor_telepon', 'alamat', 'kategori_usaha_id']);
        $this->put("/admin/mitra/{$mitra->mitra_id}", $isian + ['password_baru' => 'sandi-baru-1', 'password_baru_confirmation' => 'beda'])->assertSessionHasErrors('password_baru');
        $this->put("/admin/mitra/{$mitra->mitra_id}", $isian + ['password_baru' => 'sandi-baru-1', 'password_baru_confirmation' => 'sandi-baru-1', 'saldo_pemasukan' => 999])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.mitra.index'));

        $this->assertTrue(Hash::check('sandi-baru-1', $mitra->fresh()->password_hash));
        $this->assertSame(0, (int) $mitra->fresh()->saldo_pemasukan);
    }

    public function test_hanya_mitra_tanpa_transaksi_yang_bisa_dihapus(): void
    {
        $produk = Produk::factory()->create();
        $this->pesananPoin($produk);
        $berkas = [UploadedFile::fake()->image('roti.jpg')->store('produk'), UploadedFile::fake()->image('logo.png')->store('mitra/logo')];
        $baru = Produk::factory()->create(['foto_produk' => $berkas[0]])->mitra;
        $baru->update(['logo_mitra' => $berkas[1]]);

        $this->delete("/admin/mitra/{$produk->mitra_id}")->assertSessionHas('error');
        $this->assertModelExists($produk->mitra);

        $this->delete("/admin/mitra/{$baru->mitra_id}")->assertSessionHas('success');
        $this->assertModelMissing($baru);
        Storage::assertMissing($berkas);
        $this->assertDatabaseCount('transaksi', 1);
    }

    public function test_pengaturan_biaya_divalidasi_dan_mitra_diberi_tahu(): void
    {
        $mitra = Mitra::factory(3)->create();
        $benar = ['biaya_layanan_user' => 1500, 'biaya_ppn_persen' => 12, 'biaya_mitra_persen' => 2.5, 'batas_bayar_menit' => 60];
        $kirim = fn (array $ubahan = [], string $ket = 'Penyesuaian tarif pajak') => $this->put('/admin/pengaturan', ['settings' => $ubahan + $benar, 'keterangan_perubahan' => $ket]);

        foreach ([['biaya_ppn_persen' => 101], ['biaya_layanan_user' => -1], ['batas_bayar_menit' => 2], ['biaya_mitra_persen' => 'abc']] as $salah) {
            $kirim($salah)->assertSessionHasErrors();
        }
        $kirim(ket: 'pendek')->assertSessionHasErrors('keterangan_perubahan');
        $this->assertDatabaseCount('mitra_notifikasi', 0);

        $kirim(['kunci_asing' => 'x'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('12', Setting::where('key', 'biaya_ppn_persen')->value('value'));
        $this->assertDatabaseMissing('settings', ['key' => 'kunci_asing']);
        $this->assertDatabaseCount('mitra_notifikasi', 3);

        $this->actingAs($mitra->first(), 'mitra')->get('/mitra/dashboard')->assertOk()->assertSee('Penyesuaian tarif pajak');
    }

    public function test_superadmin_tidak_bisa_mengunci_dirinya_sendiri(): void
    {
        $id = $this->superAdmin->admin_id;
        $isian = ['nama_lengkap' => 'Bos', 'username' => $this->superAdmin->username];

        $this->put("/admin/admins/{$id}", $isian + ['role' => 'Admin'])->assertSessionHasErrors('role');
        $this->delete("/admin/admins/{$id}")->assertSessionHas('error');
        $this->put("/admin/admins/{$id}", $isian + ['role' => 'SuperAdmin'])->assertSessionHasNoErrors();
        $this->assertSame(['Bos', 'SuperAdmin'], [$this->superAdmin->fresh()->nama_lengkap, $this->superAdmin->fresh()->role]);

        $this->post('/admin/admins', ['nama_lengkap' => 'Baru', 'username' => 'baru', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123', 'role' => 'Admin'])->assertSessionHasNoErrors();
        $this->delete('/admin/admins/' . Admin::where('username', 'baru')->value('admin_id'))->assertSessionHas('success');
    }

    public function test_kategori_dan_alasan_yang_masih_dipakai_tidak_bisa_dihapus(): void
    {
        $alasan = AlasanBlokirOption::create(['alasan_text' => 'Spam']);
        $mitra = Mitra::factory()->create(['alasan_blokir_option_id' => $alasan->alasan_id, 'status_akun' => 'Diblokir']);
        $kosong = KategoriUsaha::create(['nama_kategori' => 'Belum dipakai']);

        $this->delete("/admin/kategori-usaha/{$mitra->kategori_usaha_id}")->assertSessionHas('error');
        $this->delete("/admin/alasan-blokir/{$alasan->alasan_id}")->assertSessionHas('error');
        $this->delete("/admin/kategori-usaha/{$kosong->kategori_usaha_id}")->assertSessionHas('success');
        $this->assertModelExists($alasan);
    }

    public function test_log_aktivitas_tidak_menyimpan_kata_sandi(): void
    {
        $this->post('/admin/logout');
        $this->post('/admin/login', ['username' => $this->superAdmin->username, 'password' => 'KataSandiAsli9']);
        $this->postJson('/api/login', ['email' => 'x@contoh.com', 'password' => 'KataSandiAsli9']);
        $this->postJson('/api/register', ['nama_lengkap' => 'A', 'email' => 'a@contoh.com', 'password' => 'KataSandiAsli9', 'password_confirmation' => 'KataSandiAsli9'])->assertCreated();

        $log = AuditLog::all();
        $this->assertGreaterThanOrEqual(3, $log->count());
        $this->assertStringNotContainsString('KataSandiAsli9', $log->toJson());
        $this->assertStringContainsString('a@contoh.com', $log->toJson());
    }

    public function test_saringan_log_aktivitas_memuat_edit_dan_pembeli_dari_aplikasi(): void
    {
        foreach ([['User (API)', 'PATCH', 'Budi'], ['Admin', 'PUT', 'Siti'], ['Mitra', 'POST', 'Kafe']] as [$jenis, $metode, $nama]) {
            AuditLog::create(['user_type' => $jenis, 'user_name' => $nama, 'action' => 'x', 'method' => $metode, 'route_url' => 'http://x', 'payload' => ['a' => 1], 'ip_address' => '1.1.1.1']);
        }

        $this->get('/admin/audit-logs?method=PUT')->assertOk()->assertSee('Budi')->assertSee('Siti')->assertDontSee('Kafe');
        $this->get('/admin/audit-logs?user_type=User')->assertOk()->assertSee('Budi')->assertDontSee('Siti');
        $this->get('/admin/audit-logs?search=kaf')->assertOk()->assertSee('Kafe')->assertDontSee('Budi');
    }
}
