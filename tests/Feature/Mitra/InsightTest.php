<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Models\Ulasan;
use App\Models\User;
use App\Services\InsightMitraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class InsightTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private Mitra $mitra;
    private Produk $roti;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setTime(12, 0));
        $this->mitra = Mitra::factory()->create(['nama_mitra' => 'Toko Roti']);
        $this->roti = $this->produk(['nama_produk' => 'Roti Sobek', 'stok_awal' => 100, 'stok_tersisa' => 100]);
        $this->actingAs($this->mitra, 'mitra');
    }

    private function produk(array $isi = []): Produk
    {
        return Produk::factory()->create($isi + ['mitra_id' => $this->mitra->mitra_id]);
    }

    /** Pesanan 2 x Rp10.000: bagian mitra Rp19.000. */
    private function pesanan(int $hariLalu, int $jam = 17, ?User $pembeli = null, ?Produk $produk = null): Transaksi
    {
        $pesanan = $this->pesananPoin($produk ?? $this->roti, $pembeli);
        $pesanan->forceFill(['waktu_pemesanan' => now()->subDays($hariLalu)->setTime($jam, 30)])->save();

        return $pesanan;
    }

    private function ringkasan(int $hari = 30): array
    {
        return app(InsightMitraService::class)->ringkasan($this->mitra, $hari);
    }

    public function test_angkanya_hanya_dari_pesanan_lunas_toko_sendiri(): void
    {
        $langganan = User::factory()->poin(1000000)->create();
        foreach ([1, 1, 2, 3] as $hari) {
            $this->pesanan($hari, pembeli: $langganan);
        }
        $this->pesanan(5, jam: 9);
        $this->pesanan(40); // periode sebelumnya
        $this->pesanan(41);
        $this->pesanan(2, produk: Produk::factory()->create()); // toko lain
        $this->pesananMidtrans($this->roti); // belum dibayar
        $batal = $this->pesanan(2);
        $this->layanan()->batalkanOlehMitra($batal->transaksi_id, $this->mitra->mitra_id, 'Habis');

        $r = $this->ringkasan();

        $this->assertSame([95000, 5, 10, 19000], [$r['pendapatan'], $r['pesanan'], $r['porsi'], $r['rata_rata_pesanan']]);
        $this->assertSame([150, 150, 150], [$r['pendapatan_naik'], $r['pesanan_naik'], $r['porsi_naik']]);
        $this->assertSame([2, 1, 1], [$r['pembeli'], $r['pembeli_kembali'], $r['batal']]);
        $this->assertSame([['nama' => 'Roti Sobek', 'porsi' => 10, 'penjualan' => 100000]], $r['terlaris']);
        $this->assertSame([5, 4, 1], [array_sum($r['jam']), $r['jam'][17], $r['jam'][9]]);
        $this->assertSame('17.00–19.00', $r['jam_ramai']);
        $this->assertSame([30, 95000], [count($r['grafik']['nilai']), array_sum($r['grafik']['nilai'])]);
        $this->assertSame([0, 38000, 19000], [$r['grafik']['nilai'][29], $r['grafik']['nilai'][28], $r['grafik']['nilai'][27]]);

        // Periode 90 hari digambar per minggu, dan tidak punya pembanding.
        $tiga = $this->ringkasan(90);
        $this->assertSame([133000, 133000, null], [$tiga['pendapatan'], array_sum($tiga['grafik']['nilai']), $tiga['pendapatan_naik']]);
        $this->assertCount(13, $tiga['grafik']['nilai']);
    }

    public function test_saran_mengikuti_keadaan_toko(): void
    {
        $judul = fn () => collect(app(InsightMitraService::class)->saran($this->mitra->fresh(), $this->ringkasan()))->pluck('judul')->implode('|');

        $this->roti->update(['waktu_kadaluarsa' => now()->addHours(10), 'stok_tersisa' => 7]);
        $this->assertStringContainsString('7 porsi kedaluwarsa dalam 2 hari', $judul());
        $this->assertStringContainsString('Lokasi toko belum ditandai', $judul());

        $this->mitra->update(['latitude' => -6.9, 'longitude' => 107.6]);
        $this->roti->update(['status_produk' => 'Ditarik']);
        $this->assertStringNotContainsString('Lokasi', $judul());
        $this->assertStringContainsString('Tidak ada produk yang tampil', $judul());

        $lama = $this->produk(['nama_produk' => 'Kue Kering', 'created_at' => now()->subDays(10)]);
        $this->pesanan(1, produk: $this->produk());
        $this->assertStringContainsString('Ada produk yang belum terjual', $judul());
        $this->assertSame([$lama->produk_id], $this->ringkasan()['belum_laku']->pluck('produk_id')->all());
    }

    public function test_semua_yang_hampir_kedaluwarsa_dihitung_dan_donasi_tidak_disuruh_turun_harga(): void
    {
        $isi = ['waktu_kadaluarsa' => now()->addHours(20)];
        foreach (range(1, 12) as $i) {
            $this->produk($isi + ['stok_tersisa' => 2]);
        }
        $this->produk($isi + ['stok_tersisa' => 5, 'nama_produk' => 'Nasi Gratis', 'tipe_penawaran' => 'Donasi', 'harga_diskon' => 0]);

        $saran = collect(app(InsightMitraService::class)->saran($this->mitra, $this->ringkasan()))->pluck('isi', 'judul');
        $this->assertStringNotContainsString('Nasi Gratis', $saran['24 porsi kedaluwarsa dalam 2 hari']);
        $this->assertStringContainsString('Nasi Gratis', $saran['5 porsi donasi belum diambil']);
        $this->get('/mitra/insight')->assertOk()->assertSee('dan 3 produk lain');
    }

    public function test_halaman_insight_menolak_periode_ngawur(): void
    {
        foreach (range(1, 5) as $i) {
            $this->pesanan($i);
        }
        Ulasan::create(['transaksi_id' => Transaksi::first()->transaksi_id, 'user_id' => User::first()->user_id, 'mitra_id' => $this->mitra->mitra_id, 'rating' => 5]);

        $this->get('/mitra/insight?hari=7')->assertOk()->assertSee('Rp 95.000')->assertViewHas('r', fn (array $r) => $r['hari'] === 7 && $r['rating'] === 5.0);
        foreach (['99999', 'abc', '-1'] as $hari) {
            $this->get("/mitra/insight?hari={$hari}")->assertOk()->assertViewHas('r', fn (array $r) => $r['hari'] === 30);
        }
    }

    public function test_asisten_membaca_data_toko_hanya_untuk_mitranya(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Baik']]]])]);
        $petunjuk = function (): string {
            [$permintaan] = Http::recorded()->last();

            return $permintaan['messages'][0]['content'];
        };
        $this->pesanan(1);

        $this->postJson('/api/chat', ['message' => 'Analisis toko saya', 'konteks' => 'insight'])->assertOk();
        $this->assertStringContainsString('Toko Roti', $petunjuk());
        $this->assertStringContainsString('"pendapatan_bersih_rp":19000', $petunjuk());

        $this->postJson('/api/chat', ['message' => 'Halo'])->assertOk();
        $this->assertStringNotContainsString('DATA TOKO', $petunjuk());
        $this->postJson('/api/chat', ['message' => 'Halo', 'konteks' => 'rahasia'])->assertUnprocessable();

        // Sesi habis selagi halamannya terbuka: diminta masuk lagi, bukan dijawab umum seolah hasil analisis tokonya.
        $this->post('/mitra/logout');
        $this->postJson('/api/chat', ['message' => 'Halo', 'konteks' => 'insight'])->assertUnauthorized();
        $this->withToken(User::factory()->create()->createToken('hp')->plainTextToken)
            ->postJson('/api/chat', ['message' => 'Halo', 'konteks' => 'insight'])->assertOk();
        $this->assertStringNotContainsString('DATA TOKO', $petunjuk());
    }

    public function test_mitra_yang_belum_disetujui_tidak_mendapat_data_insight(): void
    {
        Http::fake(['*/chat/completions' => fn (Request $r) => Http::response(['choices' => [['message' => ['content' => str_contains($r['messages'][0]['content'], 'DATA TOKO') ? 'bocor' : 'aman']]]])]);

        $this->actingAs(Mitra::factory()->menunggu()->create(), 'mitra')
            ->postJson('/api/chat', ['message' => 'Halo', 'konteks' => 'insight'])->assertOk()->assertJsonPath('reply', 'aman');
    }
}
