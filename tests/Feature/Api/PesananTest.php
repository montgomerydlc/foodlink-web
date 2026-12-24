<?php

namespace Tests\Feature\Api;

use App\Models\MitraVoucher;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\PemeliharaanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Bantuan\BuatPesanan;
use Tests\Bantuan\MidtransPalsu;
use Tests\TestCase;

class PesananTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->poin(100000)->create();
        Sanctum::actingAs($this->user);
    }

    public function test_pembeli_bisa_membatalkan_pesanan_yang_belum_dibayar(): void
    {
        $produk = Produk::factory()->create();
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $produk->mitra_id]);
        $pesanan = $this->pesananMidtrans($produk, $this->user, voucher: $voucher->kode_voucher);

        $this->postJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/batal")
            ->assertOk()
            ->assertJsonPath('status', 'Batal');

        $this->assertSame('Batal', $pesanan->fresh()->status_pemesanan);
        $this->assertSame(0, $voucher->fresh()->terpakai);
        $this->assertSame([$pesanan->kode_pemesanan], $this->midtrans->dibatalkan);
        $this->assertSame(100000, $this->user->fresh()->poin_reward);

        // Menekan tombol dua kali tidak berakibat apa-apa.
        $this->postJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/batal")->assertStatus(400);
    }

    public function test_pesanan_lunas_tidak_bisa_dibatalkan_pembeli(): void
    {
        $pesanan = $this->pesananPoin(user: $this->user);

        $this->postJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/batal")->assertStatus(400);
        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);
    }

    public function test_pesanan_orang_lain_tidak_bisa_dilihat_atau_diubah(): void
    {
        $kode = $this->pesananMidtrans()->kode_unik_pengambilan;

        $this->getJson("/api/transaksi/{$kode}")->assertNotFound();
        $this->getJson("/api/transaksi/{$kode}/status")->assertNotFound();
        foreach (['batal', 'bayar-poin'] as $aksi) {
            $this->postJson("/api/transaksi/{$kode}/{$aksi}")->assertNotFound();
        }
        $this->postJson("/api/transaksi/{$kode}/ulasan", ['rating' => 5])->assertNotFound();
    }

    public function test_pindah_ke_poin_hanya_memotong_sekali_dan_mematikan_tagihan_lama(): void
    {
        $produk = Produk::factory()->create();
        $pesanan = $this->pesananMidtrans($produk, $this->user);
        $alamat = "/api/transaksi/{$pesanan->kode_unik_pengambilan}/bayar-poin";

        $this->postJson($alamat)->assertOk()->assertJsonPath('status', 'Paid');
        $this->postJson($alamat)->assertStatus(400);

        $this->assertSame(76800, $this->user->fresh()->poin_reward);
        $this->assertSame(8, $produk->fresh()->stok_tersisa);
        $this->assertSame([$pesanan->kode_pemesanan], $this->midtrans->dibatalkan);
        $this->assertNull($pesanan->fresh()->snap_token);
    }

    public function test_pindah_ke_poin_ditolak_bila_lewat_batas_atau_stok_habis(): void
    {
        $lewat = $this->pesananMidtrans(user: $this->user);
        $lewat->update(['batas_bayar' => now()->subMinute()]);
        $this->postJson("/api/transaksi/{$lewat->kode_unik_pengambilan}/bayar-poin")->assertStatus(400);

        $produk = Produk::factory()->create();
        $habis = $this->pesananMidtrans($produk, $this->user);
        $produk->update(['stok_tersisa' => 1]);
        $this->postJson("/api/transaksi/{$habis->kode_unik_pengambilan}/bayar-poin")->assertStatus(400);

        $this->assertSame(100000, $this->user->fresh()->poin_reward);
        $this->assertSame(1, $produk->fresh()->stok_tersisa);
    }

    public function test_status_ditanyakan_ke_midtrans_bila_notifikasinya_hilang(): void
    {
        $pesanan = $this->pesananMidtrans(user: $this->user);
        $this->midtrans->statusTersimpan[$pesanan->kode_pemesanan] = MidtransPalsu::notifikasi($pesanan->kode_pemesanan, 'settlement', 23200);

        $this->getJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/status")->assertOk()->assertJsonPath('status', 'Paid');
    }

    public function test_status_tetap_terjawab_saat_midtrans_mati(): void
    {
        $pesanan = $this->pesananMidtrans(user: $this->user);
        $this->midtrans->mati = true;

        $this->getJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/status")->assertOk()->assertJsonPath('status', 'Pending');
    }

    public function test_detail_memuat_kode_ambil_hanya_setelah_lunas(): void
    {
        $menunggu = $this->pesananMidtrans(user: $this->user);
        $this->getJson("/api/transaksi/{$menunggu->kode_unik_pengambilan}")
            ->assertOk()
            ->assertJson(['kode_ambil' => null, 'bisa_dibatalkan' => true, 'status' => 'Pending'])
            ->assertJsonPath('snap_token', $menunggu->snap_token);

        $lunas = $this->pesananPoin(user: $this->user);
        $this->getJson("/api/transaksi/{$lunas->kode_unik_pengambilan}")
            ->assertOk()
            ->assertJson(['kode_ambil' => $lunas->kode_ambil, 'bisa_dibatalkan' => false, 'snap_token' => null, 'sisa_detik' => null])
            ->assertJsonPath('rincian_biaya.total_bayar', 23200)
            ->assertJsonStructure(['waktu_ambil_mulai', 'waktu_ambil_selesai', 'items' => [['produk_id', 'gambar', 'waktu_ambil_selesai']]]);
    }

    public function test_foto_produk_dikirim_sebagai_alamat_lengkap(): void
    {
        $produk = Produk::factory()->create(['foto_produk' => 'produk/roti.jpg']);
        $pesanan = $this->pesananPoin($produk, $this->user);

        $gambar = $this->getJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}")->json('items.0.gambar');
        $this->assertStringStartsWith('http', $gambar);
        $this->assertStringEndsWith('produk/roti.jpg', $gambar);
    }

    public function test_riwayat_bisa_dibuka_sampai_halaman_terakhir(): void
    {
        $produk = Produk::factory()->stok(50)->create();
        foreach (range(1, 17) as $i) {
            $this->pesananMidtrans($produk, $this->user, 1);
        }

        $pertama = $this->getJson('/api/transaksi/history')->assertOk();
        $kedua = $this->getJson('/api/transaksi/history?page=2')->assertOk();

        $this->assertSame(17, $pertama->json('total'));
        $this->assertSame(17, count(array_unique([
            ...array_column($pertama->json('data'), 'kode_transaksi'),
            ...array_column($kedua->json('data'), 'kode_transaksi'),
        ])));
    }

    public function test_pesanan_lewat_batas_dibatalkan_otomatis(): void
    {
        $pesanan = $this->pesananMidtrans(user: $this->user);
        $pesanan->update(['batas_bayar' => now()->subMinutes(11)]);
        $masihToleransi = $this->pesananMidtrans(user: $this->user);
        $masihToleransi->update(['batas_bayar' => now()->subMinutes(5)]);

        $this->assertSame(1, app(PemeliharaanService::class)->jalankan()['pesanan_dibatalkan']);

        $this->assertSame('Batal', $pesanan->fresh()->status_pemesanan);
        $this->assertSame('Pending', $masihToleransi->fresh()->status_pemesanan);
    }

    public function test_pesanan_yang_ternyata_sudah_dibayar_tidak_ikut_dibatalkan(): void
    {
        $pesanan = $this->pesananMidtrans(user: $this->user);
        $pesanan->update(['batas_bayar' => now()->subHour()]);
        $this->midtrans->statusTersimpan[$pesanan->kode_pemesanan] = MidtransPalsu::notifikasi($pesanan->kode_pemesanan, 'settlement', 23200);

        app(PemeliharaanService::class)->jalankan();

        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);
    }

    public function test_pembatalan_otomatis_menunggu_bila_midtrans_mati(): void
    {
        $pesanan = $this->pesananMidtrans(user: $this->user);
        $pesanan->update(['batas_bayar' => now()->subHour()]);
        $this->midtrans->mati = true;

        app(PemeliharaanService::class)->jalankan();

        $this->assertSame('Pending', $pesanan->fresh()->status_pemesanan);
    }

    public function test_ulasan_hanya_untuk_pesanan_yang_sudah_diambil_dan_satu_kali(): void
    {
        $pesanan = $this->pesananPoin(user: $this->user);
        $alamat = "/api/transaksi/{$pesanan->kode_unik_pengambilan}/ulasan";

        $this->postJson($alamat, ['rating' => 5])->assertStatus(400);

        $pesanan->update(['status_pemesanan' => Transaksi::SELESAI]);
        $this->getJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}")->assertJsonPath('bisa_diulas', true);

        $this->postJson($alamat, ['rating' => 6])->assertStatus(422);
        $this->postJson($alamat, ['rating' => 4, 'komentar' => 'Enak'])->assertCreated();
        $this->postJson($alamat, ['rating' => 1])->assertStatus(409);

        $this->getJson("/api/mitra/{$pesanan->mitra_id}/ulasan")
            ->assertOk()
            ->assertJsonPath('rating', 4)
            ->assertJsonPath('jumlah_ulasan', 1)
            ->assertJsonPath('ulasan.data.0.komentar', 'Enak');
        $this->getJson('/api/mitra')->assertOk()->assertJsonFragment(['jumlah_ulasan' => 1]);
    }

    public function test_riwayat_bisa_disaring_yang_belum_diulas(): void
    {
        $belumDiulas = $this->pesananPoin(user: $this->user);
        $sudahDiulas = $this->pesananPoin(user: $this->user);
        $belumDiambil = $this->pesananPoin(user: $this->user);
        foreach ([$belumDiulas, $sudahDiulas] as $pesanan) {
            $pesanan->update(['status_pemesanan' => Transaksi::SELESAI]);
        }
        $this->postJson("/api/transaksi/{$sudahDiulas->kode_unik_pengambilan}/ulasan", ['rating' => 5])->assertCreated();

        $this->getJson('/api/transaksi/history')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/transaksi/history?belum_diulas=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.kode_transaksi', $belumDiulas->kode_unik_pengambilan)
            ->assertDontSee($belumDiambil->kode_unik_pengambilan);
    }

    public function test_nama_pengulas_disamarkan(): void
    {
        $this->user->update(['nama_lengkap' => 'Budi Santoso']);
        $pesanan = $this->pesananPoin(user: $this->user);
        $pesanan->update(['status_pemesanan' => Transaksi::SELESAI]);
        $this->postJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}/ulasan", ['rating' => 5])->assertCreated();

        $this->getJson("/api/mitra/{$pesanan->mitra_id}/ulasan")->assertDontSee('Santoso');
    }
}
