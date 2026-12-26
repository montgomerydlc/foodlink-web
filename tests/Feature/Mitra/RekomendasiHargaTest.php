<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\Produk;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class RekomendasiHargaTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private Produk $contoh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->contoh = Produk::factory()->create();
        $this->actingAs(Mitra::factory()->create(), 'mitra');
    }

    private function saran(int $hargaNormal, ?CarbonInterface $kedaluwarsa = null): array
    {
        return $this->getJson('/mitra/produk/rekomendasi-harga?' . http_build_query([
            'kategori_id' => $this->contoh->kategori_id, 'harga_normal' => $hargaNormal, 'waktu_kadaluarsa' => $kedaluwarsa?->format('Y-m-d\TH:i'),
        ]))->assertOk()->json();
    }

    public function test_makin_dekat_kedaluwarsa_makin_murah(): void
    {
        $harga = array_map(fn (int $jam) => $this->saran(20000, now()->addHours($jam))['harga'], [3, 10, 20, 40, 70, 200]);
        $this->assertSame([6000, 8000, 10000, 12000, 14000, 16000], $harga);

        $saran = $this->saran(20000, now()->addHours(20));
        $this->assertSame([50, ['min' => 8000, 'maks' => 12000]], [$saran['potongan'], $saran['rentang']]);
        $this->assertStringContainsString('Kedaluwarsa', $saran['alasan'][0]);
    }

    public function test_harganya_dibulatkan_dan_tidak_melebihi_harga_normal(): void
    {
        $this->assertSame(0, $this->saran(17300, now()->addHours(20))['harga'] % 500);
        $this->assertSame(100, $this->saran(50)['rentang']['maks'] + 50);
        $this->assertNull($this->saran(0)['harga']);
    }

    public function test_yang_sudah_kedaluwarsa_tidak_diberi_saran_harga(): void
    {
        $saran = $this->saran(20000, now()->subHour());
        $this->assertNull($saran['harga']);
        $this->assertStringContainsString('sudah lewat', $saran['alasan'][0]);
    }

    public function test_mengikuti_potongan_yang_benar_benar_laku_di_kategorinya(): void
    {
        $biasa = $this->saran(20000)['potongan'];
        // Lima penjualan dengan potongan 80%.
        $laku = Produk::factory()->harga(4000, 20000)->stok(50)->create();
        foreach (range(1, 5) as $i) {
            $this->pesananPoin($laku, User::factory()->poin(100000)->create());
        }

        $saran = $this->saran(20000);
        $this->assertGreaterThan($biasa, $saran['potongan']);
        $this->assertStringContainsString('80%', implode(' ', $saran['alasan']));
    }

    public function test_harga_normal_sejenis_membantu_yang_belum_mengisi_harga(): void
    {
        $this->assertNull($this->saran(0)['harga_normal_sejenis']);
        Produk::factory(6)->harga(5000, 15000)->create();
        $this->assertSame(['tengah' => 15000, 'min' => 15000, 'maks' => 20000], $this->saran(0)['harga_normal_sejenis']);
    }

    public function test_kategori_wajib_dan_hanya_untuk_mitra(): void
    {
        $this->getJson('/mitra/produk/rekomendasi-harga')->assertJsonValidationErrors('kategori_id');
        $this->post('/mitra/logout');
        $this->getJson("/mitra/produk/rekomendasi-harga?kategori_id={$this->contoh->kategori_id}")->assertUnauthorized();
    }
}
