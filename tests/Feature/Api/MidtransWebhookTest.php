<?php

namespace Tests\Feature\Api;

use App\Models\MitraVoucher;
use App\Models\Produk;
use App\Models\TopupTransaction;
use App\Models\User;
use App\Services\PesananService;
use App\Services\TopupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Bantuan\BuatPesanan;
use Tests\Bantuan\MidtransPalsu;
use Tests\TestCase;

class MidtransWebhookTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    public const ALAMAT = ['/api/transaksi/midtrans-callback', '/api/payment/webhook'];

    #[DataProvider('tandaTanganPalsu')]
    public function test_notifikasi_palsu_ditolak(?string $tandaTangan): void
    {
        $pesanan = $this->pesananMidtrans();

        foreach (self::ALAMAT as $alamat) {
            $isi = MidtransPalsu::notifikasi($pesanan->kode_pemesanan, 'settlement', 23200);
            $isi['signature_key'] = $tandaTangan;

            $this->postJson($alamat, $isi)->assertForbidden();
        }

        $this->assertSame('Pending', $pesanan->fresh()->status_pemesanan);
    }

    public static function tandaTanganPalsu(): array
    {
        return ['tidak ada' => [null], 'kosong' => [''], 'asal' => [str_repeat('a', 128)]];
    }

    public function test_tanda_tangan_untuk_nominal_lain_ditolak(): void
    {
        $pesanan = $this->pesananMidtrans();
        $isi = MidtransPalsu::notifikasi($pesanan->kode_pemesanan, 'settlement', 1);
        $isi['gross_amount'] = '23200.00';

        $this->postJson(self::ALAMAT[0], $isi)->assertForbidden();
    }

    #[DataProvider('statusLunas')]
    public function test_pembayaran_diterima_dan_stok_berkurang_sekali(string $status, array $tambahan): void
    {
        $produk = Produk::factory()->create();
        $pesanan = $this->pesananMidtrans($produk);

        // Midtrans boleh mengirim ulang notifikasi yang sama.
        foreach (range(1, 3) as $ulang) {
            $this->kirimNotifikasi($pesanan->kode_pemesanan, $status, 23200, $tambahan)->assertOk();
        }

        $pesanan->refresh();
        $this->assertSame('Paid', $pesanan->status_pemesanan);
        $this->assertNotNull($pesanan->dana_masuk_pada);
        $this->assertSame(8, $produk->fresh()->stok_tersisa);
        $this->assertSame(0, $pesanan->user->fresh()->poin_reward);
    }

    public static function statusLunas(): array
    {
        return [
            'settlement' => ['settlement', []],
            'kartu diterima' => ['capture', ['fraud_status' => 'accept']],
        ];
    }

    public function test_kartu_yang_masih_diperiksa_belum_dianggap_lunas(): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'capture', 23200, ['fraud_status' => 'challenge'])->assertOk();

        $this->assertSame('Pending', $pesanan->fresh()->status_pemesanan);
    }

    public function test_pembayaran_yang_terlambat_kembali_sebagai_poin_satu_kali(): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'expire', 23200)->assertOk();
        $this->assertSame('Batal', $pesanan->fresh()->status_pemesanan);

        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'settlement', 23200)->assertOk();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'settlement', 23200)->assertOk();

        $this->assertSame('Batal', $pesanan->fresh()->status_pemesanan);
        $this->assertSame(23200, $pesanan->user->fresh()->poin_reward);
        $this->assertDatabaseCount('mutasi_poin', 1);
    }

    public function test_stok_habis_sebelum_dibayar_mengembalikan_uang(): void
    {
        $produk = Produk::factory()->stok(2)->create();
        $voucher = MitraVoucher::factory()->create(['mitra_id' => $produk->mitra_id, 'nilai_potongan' => 1000]);
        $pertama = $this->pesananMidtrans($produk);
        $kedua = $this->pesananMidtrans($produk, voucher: $voucher->kode_voucher);

        $this->kirimNotifikasi($pertama->kode_pemesanan, 'settlement', 23200)->assertOk();
        $this->kirimNotifikasi($kedua->kode_pemesanan, 'settlement', $kedua->total_harga)->assertOk();

        $kedua->refresh();
        $this->assertSame(0, $produk->fresh()->stok_tersisa);
        $this->assertSame('Paid', $pertama->fresh()->status_pemesanan);
        $this->assertSame('Batal', $kedua->status_pemesanan);
        $this->assertStringContainsString('dikembalikan sebagai poin', $kedua->alasan_batal);
        $this->assertSame($kedua->total_harga, $kedua->user->fresh()->poin_reward);
        $this->assertSame(0, $voucher->fresh()->terpakai);
    }

    public function test_sudah_dibayar_poin_lalu_midtrans_masuk_dikembalikan(): void
    {
        $user = User::factory()->poin(50000)->create();
        $pesanan = $this->pesananMidtrans(user: $user);
        $this->layanan()->bayarDenganPoin($pesanan);

        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'settlement', 23200)->assertOk();

        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);
        $this->assertSame('Poin', $pesanan->fresh()->metode_pembayaran);
        $this->assertSame(50000, $user->fresh()->poin_reward);
    }

    #[DataProvider('statusYangTerlambat')]
    public function test_pesanan_lunas_tidak_dibatalkan_oleh_notifikasi_terlambat(string $status): void
    {
        $pesanan = $this->pesananPoin();

        $this->kirimNotifikasi($pesanan->kode_pemesanan, $status, 23200)->assertOk();

        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);
    }

    public static function statusYangTerlambat(): array
    {
        return [['expire'], ['cancel'], ['deny'], ['pending'], ['failure']];
    }

    public function test_kartu_ditolak_masih_boleh_mencoba_cara_lain(): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'deny', 23200)->assertOk();
        $this->assertSame('Pending', $pesanan->fresh()->status_pemesanan);
    }

    public function test_nominal_yang_tidak_cocok_tidak_melunasi(): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'settlement', 1000)->assertOk();
        $this->assertSame('Pending', $pesanan->fresh()->status_pemesanan);
    }

    #[DataProvider('caraBayar')]
    public function test_petunjuk_bayar_dikirim_lengkap_ke_aplikasi(array $dariMidtrans, array $diharapkan): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'pending', 23200, $dariMidtrans)->assertOk();

        Sanctum::actingAs($pesanan->user);
        $this->getJson("/api/transaksi/{$pesanan->kode_unik_pengambilan}")->assertOk()->assertJson($diharapkan);
    }

    public static function caraBayar(): array
    {
        return [
            'VA bank' => [
                ['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '8123456']]],
                ['payment_type' => 'bank_transfer', 'bank' => 'bca', 'va_number' => '8123456', 'kode_biller' => null],
            ],
            'Permata' => [
                ['payment_type' => 'bank_transfer', 'permata_va_number' => '777888'],
                ['bank' => 'permata', 'va_number' => '777888'],
            ],
            'Mandiri' => [
                ['payment_type' => 'echannel', 'biller_code' => '70012', 'bill_key' => '990011'],
                ['bank' => 'mandiri', 'va_number' => '990011', 'kode_biller' => '70012'],
            ],
            'Minimarket' => [
                ['payment_type' => 'cstore', 'store' => 'indomaret', 'payment_code' => '445566'],
                ['bank' => 'indomaret', 'va_number' => '445566'],
            ],
            'E-wallet' => [
                ['payment_type' => 'gopay'],
                ['payment_type' => 'gopay', 'bank' => null, 'va_number' => null],
            ],
        ];
    }

    public function test_topup_masuk_sekali_lewat_alamat_mana_pun(): void
    {
        $user = User::factory()->create();
        $topup = app(TopupService::class)->buat($user, 50000);

        foreach ([...self::ALAMAT, ...self::ALAMAT] as $alamat) {
            $this->kirimNotifikasi($topup->topup_id, 'settlement', 50000, alamat: $alamat)->assertOk();
        }

        $this->assertSame(50000, $user->fresh()->poin_reward);
        $this->assertSame('success', TopupTransaction::find($topup->topup_id)->status);
    }

    public function test_topup_dengan_nominal_salah_atau_tidak_dikenal_tidak_menambah_poin(): void
    {
        $user = User::factory()->create();
        $topup = app(TopupService::class)->buat($user, 50000);

        $this->kirimNotifikasi($topup->topup_id, 'settlement', 10000)->assertOk();
        $this->kirimNotifikasi('TOPUP-999-1-ABCDEF', 'settlement', 50000)->assertOk();
        $this->kirimNotifikasi('FL-tidak-ada', 'settlement', 50000)->assertOk();

        $this->assertSame(0, $user->fresh()->poin_reward);
    }

    public function test_kesalahan_server_membuat_midtrans_mengirim_ulang(): void
    {
        $pesanan = $this->pesananMidtrans();
        $this->mock(PesananService::class)->shouldReceive('terapkanStatusMidtrans')->andThrow(new RuntimeException('database mati'));

        $this->kirimNotifikasi($pesanan->kode_pemesanan, 'settlement', 23200)
            ->assertStatus(500)
            ->assertDontSee('database mati');
    }

    public function test_tombol_uji_di_dashboard_midtrans_dijawab_ok(): void
    {
        $this->postJson(self::ALAMAT[0], ['order_id' => 'payment_notif_test_G1_1', 'transaction_status' => 'settlement'])->assertOk();
        $this->get(self::ALAMAT[0])->assertOk();
    }
}
