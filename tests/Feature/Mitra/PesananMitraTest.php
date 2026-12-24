<?php

namespace Tests\Feature\Mitra;

use App\Exports\RiwayatTransaksiExport;
use App\Models\Admin;
use App\Models\Mitra;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class PesananMitraTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private Mitra $mitra;
    private Produk $produk;
    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = Admin::factory()->superAdmin()->create();
        $this->mitra = Mitra::factory()->create();
        $this->produk = Produk::factory()->create(['mitra_id' => $this->mitra->mitra_id]);
        $this->actingAs($this->mitra, 'mitra');
    }

    public function test_pesanan_selesai_hanya_dengan_kode_dari_pembeli(): void
    {
        $pesanan = $this->pesananPoin($this->produk);
        $alamat = "/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/konfirmasi";

        $this->patch($alamat)->assertSessionHasErrors('kode');
        $this->patch($alamat, ['kode' => 'SALAH1'])->assertSessionHas('error');
        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);

        $this->patch($alamat, ['kode' => strtolower(' ' . substr($pesanan->kode_ambil, 0, 3) . '-' . substr($pesanan->kode_ambil, 3))])
            ->assertSessionHas('success');

        $this->assertSame('Selesai', $pesanan->fresh()->status_pemesanan);
        $this->assertNotNull($pesanan->fresh()->waktu_pengambilan);
    }

    public function test_uang_dibagi_sekali_dan_semuanya_tercatat(): void
    {
        $pesanan = $this->pesananPoin($this->produk);
        $alamat = "/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/konfirmasi";

        $this->patch($alamat, ['kode' => $pesanan->kode_ambil])->assertSessionHas('success');
        $this->patch($alamat, ['kode' => $pesanan->kode_ambil])->assertSessionHas('error');

        $this->assertSame(19000, (int) $this->mitra->fresh()->saldo_pemasukan);
        $this->assertSame(2000, (int) $this->superAdmin->fresh()->saldo_pemasukan);

        // Setiap rupiah dari 23.200 yang dibayar pembeli punya catatannya.
        foreach (['penjualan_bersih' => 19000, 'pajak_mitra' => 1000, 'biaya_layanan' => 1000, 'ppn' => 2200] as $tipe => $jumlah) {
            $this->assertDatabaseHas('log_keuangan', ['transaksi_id' => $pesanan->transaksi_id, 'tipe' => $tipe, 'jumlah' => $jumlah]);
        }
        $this->assertDatabaseCount('log_keuangan', 4);
    }

    public function test_kode_pengambilan_tidak_bisa_ditebak_terus_menerus(): void
    {
        $pesanan = $this->pesananPoin($this->produk);
        $alamat = "/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/konfirmasi";

        foreach (range(1, 5) as $i) {
            $this->patch($alamat, ['kode' => "TEBAK{$i}"]);
        }
        $this->patch($alamat, ['kode' => $pesanan->kode_ambil])->assertSessionHas('error');
        $this->assertSame('Paid', $pesanan->fresh()->status_pemesanan);

        $this->travel(11)->minutes();
        $this->patch($alamat, ['kode' => $pesanan->kode_ambil])->assertSessionHas('success');
    }

    public function test_kode_tidak_bocor_ke_mitra_sebelum_diambil(): void
    {
        $pesanan = $this->pesananPoin($this->produk);

        foreach (['/mitra/pesanan', '/mitra/dashboard', '/mitra/pemasukan', '/mitra/riwayat-transaksi', '/mitra/pesanan?cari=' . $pesanan->kode_unik_pengambilan] as $halaman) {
            $isi = $this->get($halaman)->assertOk()->getContent();
            $isi = str_replace('value="' . $pesanan->kode_unik_pengambilan . '"', '', $isi); // kata kunci yang diketik sendiri

            $this->assertStringNotContainsString($pesanan->kode_unik_pengambilan, $isi, $halaman);
            $this->assertStringNotContainsString($pesanan->kode_ambil, $isi, $halaman);
        }

        $baris = (new RiwayatTransaksiExport($this->mitra->mitra_id))->map($pesanan->fresh(['user', 'detailTransaksi.produk']));
        $this->assertStringNotContainsString($pesanan->kode_unik_pengambilan, implode('|', $baris));
    }

    public function test_pembatalan_oleh_toko_mengembalikan_semuanya_sekali(): void
    {
        $user = User::factory()->poin(100000)->create();
        $pesanan = $this->pesananPoin($this->produk, $user);
        $alamat = "/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/batalkan";

        $this->patch($alamat, ['alasan' => 'Bahan rusak'])->assertSessionHas('success');
        $this->patch($alamat)->assertSessionHas('error');

        $this->assertSame(100000, $user->fresh()->poin_reward);
        $this->assertSame(10, $this->produk->fresh()->stok_tersisa);
        $this->assertSame('Dibatalkan toko: Bahan rusak', $pesanan->fresh()->alasan_batal);
        $this->assertSame(0, (int) $this->mitra->fresh()->saldo_pemasukan);
    }

    public function test_pesanan_toko_lain_atau_belum_dibayar_tidak_bisa_disentuh(): void
    {
        $lain = $this->pesananPoin();
        $belumBayar = $this->pesananMidtrans($this->produk);

        foreach ([$lain, $belumBayar] as $pesanan) {
            $this->patch("/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/batalkan");
            $this->patch("/mitra/riwayat-transaksi/{$pesanan->transaksi_id}/konfirmasi", ['kode' => $pesanan->kode_ambil]);
        }

        $this->assertSame('Paid', $lain->fresh()->status_pemesanan);
        $this->assertSame('Pending', $belumBayar->fresh()->status_pemesanan);
        $this->assertSame(0, $belumBayar->user->fresh()->poin_reward);
    }

    public function test_ekspor_excel_bisa_diunduh(): void
    {
        $this->pesananPoin($this->produk, User::factory()->poin(50000)->create(['nama_lengkap' => '=HYPERLINK("http://jahat")']));

        $this->get('/mitra/riwayat-transaksi/export/excel')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
