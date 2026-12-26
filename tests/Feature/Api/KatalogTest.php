<?php

namespace Tests\Feature\Api;

use App\Models\Mitra;
use App\Models\MitraVoucher;
use App\Models\Produk;
use App\Models\Ulasan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Bantuan\BuatPesanan;
use Tests\TestCase;

class KatalogTest extends TestCase
{
    use BuatPesanan, RefreshDatabase;

    private function namaProduk(string $alamat): array
    {
        $isi = $this->getJson($alamat)->assertOk()->json();

        return collect($isi['data'] ?? $isi)->pluck('nama_produk')->sort()->values()->all();
    }

    public function test_hanya_produk_yang_bisa_dibeli_yang_tampil(): void
    {
        $toko = Mitra::factory()->create();
        Produk::factory()->create(['nama_produk' => 'Roti', 'mitra_id' => $toko->mitra_id]);
        Produk::factory()->donasi()->create(['nama_produk' => 'Donasi', 'mitra_id' => $toko->mitra_id]);
        Produk::factory()->kedaluwarsa()->create(['mitra_id' => $toko->mitra_id]);
        Produk::factory()->create(['waktu_ambil_selesai' => now()->subMinute()]);
        Produk::factory()->create(['status_produk' => 'Ditarik']);
        Produk::factory()->stok(0)->create();
        Produk::factory()->for(Mitra::factory()->diblokir())->create();
        Produk::factory()->for(Mitra::factory()->menunggu())->create();
        Produk::factory()->create()->delete();

        $this->assertSame(['Donasi', 'Roti'], $this->namaProduk('/api/produk'));
        $this->assertSame(['Donasi'], $this->namaProduk('/api/produk/donasi'));
        $this->assertSame(['Roti'], $this->namaProduk('/api/produk/flashsale'));

        Sanctum::actingAs(User::factory()->create());
        $this->assertSame(['Donasi', 'Roti'], $this->namaProduk("/api/mitra/{$toko->mitra_id}/produk"));
    }

    public function test_produk_tanpa_deskripsi_tidak_mengirim_null(): void
    {
        Produk::factory()->create(['deskripsi' => null]);
        $isi = $this->getJson('/api/produk')->json();

        $this->assertSame('', ($isi['data'] ?? $isi)[0]['deskripsi']);
    }

    public function test_harga_dikirim_sebagai_bilangan_bulat(): void
    {
        Produk::factory()->create(['harga_normal' => 12500.50, 'harga_diskon' => 9999.99]);
        $isi = $this->getJson('/api/produk')->json();
        $produk = ($isi['data'] ?? $isi)[0];

        foreach (['harga_normal', 'harga_diskon', 'harga_jual', 'stok_tersisa'] as $kolom) {
            $this->assertIsInt($produk[$kolom], $kolom);
        }
    }

    public function test_daftar_toko_hanya_yang_aktif_dan_terverifikasi(): void
    {
        Mitra::factory()->create(['nama_mitra' => 'Toko Baik', 'nomor_telepon' => '0811']);
        Mitra::factory()->ditolak()->create();
        Mitra::factory()->menunggu()->create();
        Mitra::factory()->diblokir()->create();
        Sanctum::actingAs(User::factory()->create());

        $isi = $this->getJson('/api/mitra')->assertOk()->json();
        $toko = $isi['data'] ?? $isi;

        $this->assertCount(1, $toko);
        $this->assertSame('Toko Baik', $toko[0]['nama_mitra']);
        $this->assertSame('0811', $toko[0]['telepon']);
        $this->assertNull($toko[0]['rating'], 'Toko tanpa ulasan tidak boleh punya rating karangan.');
        $this->assertArrayNotHasKey('saldo_pemasukan', $toko[0]);
        $this->assertArrayNotHasKey('email_bisnis', $toko[0]);
    }

    public function test_voucher_yang_tampil_hanya_yang_masih_berlaku(): void
    {
        $toko = Mitra::factory()->create();
        $berlaku = MitraVoucher::factory()->create(['mitra_id' => $toko->mitra_id, 'kuota' => 5]);
        MitraVoucher::factory()->create(['mitra_id' => $toko->mitra_id, 'status' => 'nonaktif']);
        MitraVoucher::factory()->create(['mitra_id' => $toko->mitra_id, 'tanggal_selesai' => now()->subHour()]);
        MitraVoucher::factory()->create(['mitra_id' => $toko->mitra_id, 'kuota' => 1])->forceFill(['terpakai' => 1])->save();
        Sanctum::actingAs(User::factory()->create());

        $isi = $this->getJson('/api/vouchers')->assertOk()->json();
        $daftar = $isi['data'] ?? $isi;

        $this->assertSame([$berlaku->kode_voucher], array_column($daftar, 'kode_voucher'));
        $this->assertSame(5, $daftar[0]['sisa_kuota']);
        $this->assertIsString($daftar[0]['nilai_potongan'], 'Aplikasi yang sudah terpasang membacanya sebagai teks.');
    }

    public function test_jumlah_terjual_hanya_dari_pesanan_lunas(): void
    {
        $toko = Mitra::factory()->create(['latitude' => -6.9, 'longitude' => 107.6]);
        [$roti, $kue] = Produk::factory(2)->stok(50)->create(['mitra_id' => $toko->mitra_id])->all();
        $this->pesananPoin($roti, jumlah: 3);
        $this->pesananPoin($kue, jumlah: 1);
        $this->pesananMidtrans($roti, jumlah: 4); // belum dibayar
        $batal = $this->pesananPoin($roti, jumlah: 2);
        $this->layanan()->batalkanOlehMitra($batal->transaksi_id, $toko->mitra_id, 'Habis');

        $this->getJson("/api/produk/{$roti->produk_id}")->assertOk()->assertJson(['terjual' => 3, 'latitude' => -6.9, 'longitude' => 107.6, 'kategori' => 'Roti & Kue']);
        $this->assertSame([3, 1], collect($this->getJson('/api/produk')->json())->sortBy('produk_id')->pluck('terjual')->all());

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/mitra/{$toko->mitra_id}")->assertOk()->assertJson(['nama_mitra' => $toko->nama_mitra, 'terjual' => 4, 'latitude' => -6.9, 'kategori' => 'Restoran', 'foto_header' => null]);
        $this->getJson('/api/mitra')->assertJsonPath('0.terjual', 4);
        $this->getJson('/api/mitra/' . Mitra::factory()->diblokir()->create()->mitra_id)->assertNotFound();
    }

    public function test_ulasan_produk_diambil_dari_pesanan_yang_berisi_produk_itu(): void
    {
        [$roti, $kue] = Produk::factory(2)->stok(50)->create(['mitra_id' => Mitra::factory()->create()->mitra_id])->all();
        foreach ([[$roti, 5, 'Rotinya enak'], [$roti, 4, null], [$kue, 1, 'Kuenya keras']] as [$produk, $rating, $komentar]) {
            $pesanan = $this->pesananPoin($produk);
            Ulasan::create($pesanan->only('transaksi_id', 'user_id', 'mitra_id') + compact('rating', 'komentar'));
        }

        $this->getJson("/api/produk/{$roti->produk_id}/ulasan")->assertOk()
            ->assertJson(['rating' => 4.5, 'jumlah_ulasan' => 2])
            ->assertJsonCount(2, 'ulasan.data')->assertJsonPath('ulasan.data.1.komentar', 'Rotinya enak');
        $this->getJson('/api/produk/999/ulasan')->assertOk()->assertJson(['rating' => null, 'jumlah_ulasan' => 0]);
    }

    public function test_produk_yang_tidak_ada_dijawab_tanpa_nama_kelas(): void
    {
        $this->getJson('/api/produk/999')->assertNotFound()->assertDontSee('App\\\\Models', false);
    }
}
