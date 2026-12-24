<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\MitraVoucher;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class ProdukDanVoucherTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private Mitra $mitra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->mitra = Mitra::factory()->create(), 'mitra');
    }

    private function produk(array $isi = []): Produk
    {
        return Produk::factory()->create($isi + ['mitra_id' => $this->mitra->mitra_id]);
    }

    private function isianProduk(Produk $produk, array $ubahan = []): array
    {
        return $ubahan + [
            'kategori_id' => $produk->kategori_id, 'nama_produk' => $produk->nama_produk, 'deskripsi' => 'Baru',
            'tipe_penawaran' => 'Jual-Cepat', 'harga_normal' => 20000, 'harga_diskon' => 10000,
            'stok_awal' => 10, 'stok_tersisa' => 10, 'stok_semula' => $produk->stok_tersisa, 'status_produk' => 'Tersedia',
            'waktu_kadaluarsa' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'waktu_ambil_mulai' => now()->addMinute()->format('Y-m-d\TH:i'),
            'waktu_ambil_selesai' => now()->addDay()->format('Y-m-d\TH:i'),
        ];
    }

    public function test_tambah_produk_dengan_foto_lalu_terbitkan_dan_tarik(): void
    {
        $contoh = $this->produk();
        $this->post('/mitra/produk', $this->isianProduk($contoh, ['nama_produk' => 'Roti Baru', 'foto_produk' => UploadedFile::fake()->image('roti.jpg')]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('mitra.produk.index'));

        $produk = Produk::where('nama_produk', 'Roti Baru')->firstOrFail();
        $this->assertSame(['Ditarik', 10], [$produk->status_produk, $produk->stok_tersisa]);
        Storage::disk('local')->assertExists($produk->foto_produk);

        $this->patch("/mitra/produk/{$produk->produk_id}/publish")->assertSessionHas('success');
        $this->assertSame('Tersedia', $produk->fresh()->status_produk);
        $this->patch("/mitra/produk/{$produk->produk_id}/unpublish")->assertSessionHas('success');
        $this->assertSame('Ditarik', $produk->fresh()->status_produk);
    }

    public function test_foto_lama_hanya_dihapus_bila_penggantinya_tersimpan(): void
    {
        $lama = UploadedFile::fake()->image('lama.jpg')->store('produk');
        $produk = $this->produk(['foto_produk' => $lama]);
        $ganti = fn (array $isi = []) => $this->put("/mitra/produk/{$produk->produk_id}", $this->isianProduk($produk, $isi + ['foto_produk' => UploadedFile::fake()->image('baru.jpg')]));

        // Ditolak karena waktu ambilnya sudah lewat, jadi produknya masih memakai foto lama.
        $ganti(['waktu_ambil_mulai' => now()->subDays(2)->format('Y-m-d\TH:i'), 'waktu_ambil_selesai' => now()->subDay()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('status_produk');
        $this->assertSame($lama, $produk->fresh()->foto_produk);
        Storage::assertExists($lama);

        $ganti()->assertSessionHasNoErrors();
        Storage::assertMissing($lama);
        Storage::assertExists($produk->fresh()->foto_produk);
    }

    public function test_menghapus_produk_tidak_menghapus_foto_yang_masih_dipakai_produk_lain(): void
    {
        $foto = UploadedFile::fake()->image('roti.jpg')->store('produk');
        [$asal, $hasilBarter] = [$this->produk(['foto_produk' => $foto]), $this->produk(['foto_produk' => $foto])];

        $this->delete("/mitra/produk/{$asal->produk_id}")->assertSessionHas('success');
        Storage::assertExists($foto);

        $this->delete("/mitra/produk/{$hasilBarter->produk_id}")->assertSessionHas('success');
        Storage::assertMissing($foto);
        $this->assertDatabaseCount('produk', 0);
    }

    public function test_isian_yang_tidak_masuk_akal_ditolak(): void
    {
        $contoh = $this->produk();

        foreach ([
            'harga_diskon' => 30000, 'stok_awal' => 0, 'waktu_kadaluarsa' => now()->subDay()->format('Y-m-d\TH:i'),
            'waktu_ambil_selesai' => now()->subDay()->format('Y-m-d\TH:i'), 'tipe_penawaran' => 'Gratisan', 'harga_normal' => -1,
        ] as $kolom => $nilai) {
            $this->post('/mitra/produk', $this->isianProduk($contoh, [$kolom => $nilai]))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('produk', 1);
    }

    public function test_harga_donasi_selalu_nol(): void
    {
        $produk = $this->produk();
        $this->put("/mitra/produk/{$produk->produk_id}", $this->isianProduk($produk, ['tipe_penawaran' => 'Donasi']))->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$produk->fresh()->harga_normal, $produk->fresh()->harga_diskon]);
    }

    public function test_stok_yang_terjual_saat_mengedit_tidak_muncul_lagi(): void
    {
        $produk = $this->produk();
        $isian = $this->isianProduk($produk);
        $this->pesananPoin($produk, jumlah: 3);

        $this->put("/mitra/produk/{$produk->produk_id}", $isian)->assertSessionHasErrors('stok_tersisa');
        $this->assertSame(7, $produk->fresh()->stok_tersisa);
    }

    public function test_produk_kedaluwarsa_tidak_bisa_diterbitkan(): void
    {
        $produk = $this->produk(['status_produk' => 'Ditarik', 'waktu_kadaluarsa' => now()->subDay()]);

        $this->patch("/mitra/produk/{$produk->produk_id}/publish")->assertSessionHas('error');
        $this->assertSame('Ditarik', $produk->fresh()->status_produk);
    }

    public function test_menghapus_produk_tidak_menghapus_riwayat_pesanan(): void
    {
        $terjual = $this->produk();
        $pesanan = $this->pesananPoin($terjual);
        $baru = $this->produk();

        $this->delete("/mitra/produk/{$terjual->produk_id}")->assertSessionHas('success');
        $this->delete("/mitra/produk/{$baru->produk_id}")->assertSessionHas('success');

        $this->assertSoftDeleted($terjual);
        $this->assertModelMissing($baru);
        $this->assertSame($terjual->nama_produk, $pesanan->fresh()->detailTransaksi->first()->produk->nama_produk);
        $this->get('/mitra/pesanan')->assertOk()->assertSee($terjual->nama_produk);
    }

    public function test_produk_mitra_lain_tidak_bisa_diubah(): void
    {
        $lain = Produk::factory()->create();

        $this->get("/mitra/produk/{$lain->produk_id}/edit")->assertForbidden();
        $this->put("/mitra/produk/{$lain->produk_id}", $this->isianProduk($lain))->assertForbidden();
        $this->patch("/mitra/produk/{$lain->produk_id}/unpublish")->assertForbidden();
        $this->delete("/mitra/produk/{$lain->produk_id}")->assertForbidden();
    }

    private function isianVoucher(array $ubahan = []): array
    {
        return $ubahan + [
            'nama_voucher' => 'Hemat', 'kode_voucher' => 'hemat10', 'tipe_potongan' => 'persentase', 'nilai_potongan' => '12.5',
            'alokasi' => 'semua_menu', 'minimal_belanja' => 0, 'kuota' => 10, 'status' => 'aktif',
            'tanggal_mulai' => now()->format('Y-m-d'), 'tanggal_selesai' => now()->addWeek()->format('Y-m-d'),
        ];
    }

    public function test_voucher_disimpan_untuk_toko_sendiri_dengan_kode_seragam(): void
    {
        $lain = Mitra::factory()->create();
        $this->post('/mitra/voucher', $this->isianVoucher(['mitra_id' => $lain->mitra_id, 'terpakai' => 5]))->assertSessionHasNoErrors();

        $voucher = MitraVoucher::firstOrFail();
        $this->assertSame([$this->mitra->mitra_id, 'HEMAT10', 12.5, 0], [$voucher->mitra_id, $voucher->kode_voucher, $voucher->nilai_potongan, (int) $voucher->terpakai]);

        $this->get("/mitra/voucher/{$voucher->id}/edit")->assertOk()->assertSee('12.5');
        $this->put("/mitra/voucher/{$voucher->id}", $this->isianVoucher(['mitra_id' => $lain->mitra_id]))->assertSessionHasNoErrors();
        $this->assertSame($this->mitra->mitra_id, $voucher->fresh()->mitra_id);

        $this->post('/mitra/voucher', $this->isianVoucher(['kode_voucher' => 'Hemat10']))->assertSessionHasErrors('kode_voucher');
    }

    public function test_voucher_yang_salah_ditolak(): void
    {
        $produkLain = Produk::factory()->create();

        foreach ([
            ['nilai_potongan' => 101], ['nilai_potongan' => 0], ['tanggal_selesai' => now()->subWeek()->format('Y-m-d')],
            ['alokasi' => 'menu_tertentu'], ['alokasi' => 'menu_tertentu', 'produk_id' => $produkLain->produk_id], ['kode_voucher' => 'ADA SPASI'],
        ] as $ubahan) {
            $this->post('/mitra/voucher', $this->isianVoucher($ubahan))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('mitra_vouchers', 0);
    }

    public function test_voucher_mitra_lain_tidak_bisa_disentuh(): void
    {
        $lain = MitraVoucher::factory()->create();

        $this->get("/mitra/voucher/{$lain->id}/edit")->assertNotFound();
        $this->put("/mitra/voucher/{$lain->id}", $this->isianVoucher())->assertNotFound();
        $this->delete("/mitra/voucher/{$lain->id}")->assertNotFound();
    }
}
