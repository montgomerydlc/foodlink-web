<?php

namespace Tests\Feature\Api;

use App\Models\Mitra;
use App\Models\MitraVoucher;
use App\Models\Produk;
use App\Models\Setting;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->poin(100000)->create();
        $this->produk = Produk::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function keranjang(int $jumlah = 2, ?string $voucher = null, ?Produk $produk = null): array
    {
        return array_filter([
            'items' => [['produk_id' => ($produk ?? $this->produk)->produk_id, 'jumlah' => $jumlah]],
            'kode_voucher' => $voucher,
        ]);
    }

    public function test_pratinjau_menampilkan_semua_biaya(): void
    {
        $this->postJson('/api/transaksi/hitung', $this->keranjang())
            ->assertOk()
            ->assertJson([
                'rincian_biaya' => [
                    'total_produk' => 20000,
                    'potongan_voucher' => 0,
                    'biaya_ppn' => 2200,
                    'biaya_layanan' => 1000,
                    'total_bayar' => 23200,
                ],
                'poin_saya' => 100000,
            ]);
    }

    public function test_bayar_poin_memotong_sesuai_pratinjau_dan_mengurangi_stok(): void
    {
        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())
            ->assertOk()
            ->assertJson(['status' => 'Paid', 'total_bayar' => 23200, 'snap_token' => null]);

        $this->assertSame(76800, $this->user->fresh()->poin_reward);
        $this->assertSame(8, $this->produk->fresh()->stok_tersisa);
        $this->assertDatabaseHas('mutasi_poin', ['user_id' => $this->user->user_id, 'jumlah' => -23200, 'saldo_sesudah' => 76800]);
        $this->assertDatabaseHas('transaksi', ['total_harga' => 23200, 'biaya_ppn_user' => 2200, 'potongan_pajak_mitra' => 1000, 'pendapatan_bersih_mitra' => 19000]);
    }

    public function test_poin_kurang_ditolak_tanpa_mengubah_apa_pun(): void
    {
        $this->user->forceFill(['poin_reward' => 23199])->save();

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())
            ->assertStatus(400)
            ->assertJsonPath('message', 'Poin tidak cukup. Dibutuhkan 23.200, dimiliki 23.199.');

        $this->assertSame(23199, $this->user->fresh()->poin_reward);
        $this->assertSame(10, $this->produk->fresh()->stok_tersisa);
        $this->assertDatabaseCount('transaksi', 0);
    }

    public function test_checkout_midtrans_menunggu_bayar_dan_belum_mengurangi_stok(): void
    {
        $jawaban = $this->postJson('/api/transaksi/checkout', $this->keranjang())
            ->assertOk()
            ->assertJson(['status' => 'Pending', 'total_bayar' => 23200, 'midtrans' => ['client_key' => 'kunci-klien-uji', 'is_production' => false]]);

        $kode = $jawaban->json('kode_transaksi');
        $this->assertSame($kode, $jawaban->json('transaksi_id'), 'Aplikasi lama membaca kode dari transaksi_id.');
        $this->assertSame("token-{$kode}", $jawaban->json('snap_token'));
        $this->assertEqualsWithDelta(86400, $jawaban->json('sisa_detik'), 5);
        $this->assertSame(10, $this->produk->fresh()->stok_tersisa);

        $tagihan = $this->midtrans->tagihan[$kode];
        $this->assertSame(23200, $tagihan['transaction_details']['gross_amount']);
        $this->assertSame(23200, array_sum(array_map(fn ($b) => $b['price'] * $b['quantity'], $tagihan['item_details'])));
        $this->assertEqualsWithDelta(1440, $tagihan['expiry']['duration'], 1);
    }

    public function test_batas_bayar_mengikuti_waktu_ambil_yang_lebih_dulu_habis(): void
    {
        $this->produk->update(['waktu_ambil_selesai' => now()->addMinutes(30)]);

        $jawaban = $this->postJson('/api/transaksi/checkout', $this->keranjang())->assertOk();

        $this->assertEqualsWithDelta(1800, $jawaban->json('sisa_detik'), 5);
        $this->assertLessThanOrEqual(30, $this->midtrans->tagihan[$jawaban->json('kode_transaksi')]['expiry']['duration']);
    }

    public function test_midtrans_mati_tidak_meninggalkan_pesanan_yang_tidak_bisa_dibayar(): void
    {
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $this->produk->mitra_id, 'kuota' => 1]);
        $this->midtrans->mati = true;

        $this->postJson('/api/transaksi/checkout', $this->keranjang(voucher: $voucher->kode_voucher))
            ->assertStatus(503)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('transaksi', 0);
        $this->assertDatabaseCount('detail_transaksi', 0);
        $this->assertSame(0, $voucher->fresh()->terpakai);
    }

    public function test_voucher_persen_dipotong_sebelum_ppn_dan_ditanggung_mitra(): void
    {
        $voucher = MitraVoucher::factory()->persen(10)->create(['mitra_id' => $this->produk->mitra_id]);

        // 20.000 - 2.000 = 18.000; PPN 1.980; layanan 1.000
        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang(voucher: strtolower($voucher->kode_voucher)))
            ->assertOk()
            ->assertJsonPath('total_bayar', 20980);

        $this->assertDatabaseHas('transaksi', [
            'potongan_voucher' => 2000, 'kode_voucher' => $voucher->kode_voucher, 'voucher_id' => $voucher->id,
            'potongan_pajak_mitra' => 900, 'pendapatan_bersih_mitra' => 17100,
        ]);
        $this->assertSame(1, $voucher->fresh()->terpakai);
    }

    public function test_voucher_menu_tertentu_hanya_memotong_menu_itu(): void
    {
        $lain = Produk::factory()->harga(30000)->create(['mitra_id' => $this->produk->mitra_id]);
        $voucher = MitraVoucher::factory()->persen(50)->create([
            'mitra_id' => $this->produk->mitra_id, 'alokasi' => 'menu_tertentu', 'produk_id' => $this->produk->produk_id,
        ]);

        $this->postJson('/api/transaksi/hitung', [
            'items' => [
                ['produk_id' => $this->produk->produk_id, 'jumlah' => 1],
                ['produk_id' => $lain->produk_id, 'jumlah' => 1],
            ],
            'kode_voucher' => $voucher->kode_voucher,
        ])->assertOk()->assertJsonPath('rincian_biaya.potongan_voucher', 5000);

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang(1, $voucher->kode_voucher, $lain))
            ->assertStatus(400);
    }

    public function test_voucher_yang_memotong_habis_membuat_pesanan_gratis(): void
    {
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $this->produk->mitra_id, 'nilai_potongan' => 50000]);

        $this->postJson('/api/transaksi/checkout', $this->keranjang(voucher: $voucher->kode_voucher))
            ->assertOk()
            ->assertJson(['status' => 'Paid', 'total_bayar' => 0]);

        $this->assertDatabaseHas('transaksi', ['potongan_voucher' => 20000, 'metode_pembayaran' => 'Gratis']);
        $this->assertSame([], $this->midtrans->tagihan);
    }

    #[DataProvider('voucherYangDitolak')]
    public function test_voucher_yang_tidak_berlaku_ditolak(array $ubahan, int $status): void
    {
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $this->produk->mitra_id]);
        $voucher->forceFill($ubahan)->save();

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang(voucher: $voucher->kode_voucher))
            ->assertStatus($status);

        $this->assertDatabaseCount('transaksi', 0);
        $this->assertSame(100000, $this->user->fresh()->poin_reward);
    }

    public static function voucherYangDitolak(): array
    {
        return [
            'kuota habis' => [['kuota' => 2, 'terpakai' => 2], 400],
            'belum mulai' => [['tanggal_mulai' => '2099-01-01 00:00:00', 'tanggal_selesai' => '2099-02-01 00:00:00'], 400],
            'sudah lewat' => [['tanggal_mulai' => '2020-01-01 00:00:00', 'tanggal_selesai' => '2020-02-01 00:00:00'], 400],
            'nonaktif' => [['status' => 'nonaktif'], 404],
            'belanja kurang' => [['minimal_belanja' => 20001], 400],
        ];
    }

    public function test_voucher_toko_lain_ditolak(): void
    {
        $voucher = MitraVoucher::factory()->create();

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang(voucher: $voucher->kode_voucher))->assertNotFound();
    }

    public function test_kuota_voucher_tidak_bisa_terlampaui(): void
    {
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $this->produk->mitra_id, 'kuota' => 1]);

        $this->postJson('/api/transaksi/checkout', $this->keranjang(voucher: $voucher->kode_voucher))->assertOk();
        $this->postJson('/api/transaksi/checkout', $this->keranjang(voucher: $voucher->kode_voucher))->assertStatus(400);
    }

    public function test_pratinjau_dengan_voucher_salah_tetap_memberi_total(): void
    {
        $this->postJson('/api/transaksi/hitung', $this->keranjang(voucher: 'NGAWUR'))
            ->assertOk()
            ->assertJsonPath('rincian_biaya.total_bayar', 23200)
            ->assertJsonPath('kode_voucher', null)
            ->assertJsonPath('pesan_voucher', 'Kode voucher tidak valid atau tidak tersedia untuk toko ini.');
    }

    public function test_produk_donasi_benar_benar_gratis(): void
    {
        $donasi = Produk::factory()->donasi()->create();
        $this->user->forceFill(['poin_reward' => 0])->save();

        foreach (['checkout', 'checkout-poin'] as $cara) {
            $this->postJson("/api/transaksi/{$cara}", $this->keranjang(1, produk: $donasi))
                ->assertOk()
                ->assertJson(['status' => 'Paid', 'total_bayar' => 0, 'snap_token' => null]);
        }

        $this->assertSame(8, $donasi->fresh()->stok_tersisa);
        $this->assertSame([], $this->midtrans->tagihan);
        $this->assertDatabaseHas('transaksi', ['metode_pembayaran' => 'Gratis', 'total_harga' => 0, 'biaya_layanan_user' => 0]);
    }

    public function test_produk_yang_sama_di_dua_baris_tidak_melewati_stok(): void
    {
        $this->produk->update(['stok_tersisa' => 3]);

        $this->postJson('/api/transaksi/checkout-poin', ['items' => [
            ['produk_id' => $this->produk->produk_id, 'jumlah' => 2],
            ['produk_id' => $this->produk->produk_id, 'jumlah' => 2],
        ]])->assertStatus(400);

        $this->assertSame(3, $this->produk->fresh()->stok_tersisa);
    }

    #[DataProvider('produkYangTidakBisaDibeli')]
    public function test_produk_yang_tidak_layak_dijual_ditolak(array $ubahan): void
    {
        $this->produk->update($ubahan);

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())->assertStatus(400);
        $this->assertDatabaseCount('transaksi', 0);
    }

    public static function produkYangTidakBisaDibeli(): array
    {
        return [
            'kedaluwarsa' => [['waktu_kadaluarsa' => '2020-01-01 00:00:00']],
            'waktu ambil lewat' => [['waktu_ambil_selesai' => '2020-01-01 00:00:00']],
            'ditarik' => [['status_produk' => 'Ditarik']],
            'stok kurang' => [['stok_tersisa' => 1]],
        ];
    }

    #[DataProvider('mitraYangTidakBolehBerjualan')]
    public function test_toko_yang_tidak_aktif_tidak_menerima_pesanan(array $ubahan): void
    {
        $this->produk->mitra->update($ubahan);

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())->assertStatus(400);
    }

    public static function mitraYangTidakBolehBerjualan(): array
    {
        return [
            'diblokir' => [['status_akun' => 'Diblokir']],
            'belum diverifikasi' => [['status_verifikasi' => 'Pending']],
            'ditolak' => [['status_verifikasi' => 'Rejected']],
        ];
    }

    public function test_produk_dari_dua_toko_ditolak(): void
    {
        $lain = Produk::factory()->create();

        $this->postJson('/api/transaksi/checkout-poin', ['items' => [
            ['produk_id' => $this->produk->produk_id, 'jumlah' => 1],
            ['produk_id' => $lain->produk_id, 'jumlah' => 1],
        ]])->assertStatus(400)->assertJsonPath('message', 'Produk harus dari satu toko yang sama.');
    }

    public function test_biaya_mengikuti_pengaturan_superadmin(): void
    {
        Setting::lengkapiBiaya();
        Setting::where('key', 'biaya_ppn_persen')->update(['value' => '12']);
        Setting::where('key', 'biaya_layanan_user')->update(['value' => '500']);
        Setting::where('key', 'biaya_mitra_persen')->update(['value' => '0.5']);

        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())->assertJsonPath('total_bayar', 22900);
        $this->assertDatabaseHas('transaksi', ['potongan_pajak_mitra' => 100, 'pendapatan_bersih_mitra' => 19900]);
    }

    public function test_keranjang_yang_tidak_wajar_ditolak(): void
    {
        foreach ([[], ['items' => []], ['items' => [['produk_id' => 1, 'jumlah' => 0]]], ['items' => [['produk_id' => 1, 'jumlah' => -5]]]] as $isi) {
            $this->postJson('/api/transaksi/checkout-poin', $isi)->assertStatus(422);
        }
    }

    public function test_kode_ambil_mudah_dibaca_dan_berbeda_dari_kode_pesanan(): void
    {
        $this->postJson('/api/transaksi/checkout-poin', $this->keranjang())->assertOk();
        $pesanan = Transaksi::first();

        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{6}$/', $pesanan->kode_ambil);
        $this->assertNotSame($pesanan->kode_unik_pengambilan, $pesanan->kode_ambil);
        $this->assertInstanceOf(Mitra::class, $pesanan->mitra);
    }
}
