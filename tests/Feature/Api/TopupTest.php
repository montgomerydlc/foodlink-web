<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\PemeliharaanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Bantuan\MidtransPalsu;
use Tests\TestCase;

class TopupTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->user = User::factory()->create());
    }

    public function test_topup_dibuat_lalu_dibayar_dan_tercatat(): void
    {
        $topup = $this->postJson('/api/wallet/topup', ['amount' => 50000])
            ->assertOk()
            ->assertJson(['jumlah' => 50000, 'poin_didapat' => 50000, 'status' => 'pending'])
            ->json();

        $this->assertSame($topup['snap_token'], $topup['payment_token']);
        $this->assertSame(0, $this->user->fresh()->poin_reward);

        // Notifikasinya tidak pernah sampai, tetapi aplikasi menanyakan statusnya.
        $this->midtrans->statusTersimpan[$topup['topup_id']] = MidtransPalsu::notifikasi($topup['topup_id'], 'settlement', 50000);
        foreach (range(1, 2) as $i) {
            $this->getJson("/api/wallet/topup/{$topup['topup_id']}")
                ->assertOk()
                ->assertJson(['status' => 'success', 'poin_sekarang' => 50000, 'snap_token' => null]);
        }

        $this->getJson('/api/wallet/topup')->assertOk()->assertJsonPath('data.0.status', 'success');
        $this->getJson('/api/wallet/mutasi')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.jumlah', 50000)
            ->assertJsonPath('data.0.saldo_sesudah', 50000);
    }

    public function test_nominal_di_luar_batas_ditolak(): void
    {
        foreach ([null, 0, -50000, 9999, 10000001, 'abc', 10000.5] as $nominal) {
            $this->postJson('/api/wallet/topup', ['amount' => $nominal])->assertStatus(422);
        }
        $this->assertDatabaseCount('topup_transactions', 0);
    }

    public function test_midtrans_mati_tidak_meninggalkan_catatan(): void
    {
        $this->midtrans->mati = true;
        $this->postJson('/api/wallet/topup', ['amount' => 50000])->assertStatus(503);
        $this->assertDatabaseCount('topup_transactions', 0);
    }

    public function test_topup_orang_lain_tidak_bisa_dilihat(): void
    {
        $id = $this->postJson('/api/wallet/topup', ['amount' => 50000])->json('topup_id');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/wallet/topup/{$id}")->assertNotFound();
        $this->getJson('/api/wallet/topup')->assertJsonPath('total', 0);
    }

    public function test_topup_yang_tidak_dibayar_ditutup_tetapi_uang_terlambat_tetap_masuk(): void
    {
        $id = $this->postJson('/api/wallet/topup', ['amount' => 50000])->json('topup_id');
        $this->travel(25)->hours();

        $this->assertSame(1, app(PemeliharaanService::class)->jalankan()['topup_ditutup']);
        $this->getJson("/api/wallet/topup/{$id}")->assertJsonPath('status', 'failed');

        $this->postJson('/api/payment/webhook', MidtransPalsu::notifikasi($id, 'settlement', 50000))->assertOk();
        $this->assertSame(50000, $this->user->fresh()->poin_reward);
    }
}
