<?php

namespace Tests\Feature\Mitra;

use App\Models\Barter;
use App\Models\Mitra;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BarterTest extends TestCase
{
    use RefreshDatabase;

    private Mitra $a;
    private Mitra $b;
    private Produk $milikA;
    private Produk $milikB;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = Mitra::factory(2)->create()->all();
        $this->milikA = Produk::factory()->create(['mitra_id' => $this->a->mitra_id, 'nama_produk' => 'Roti A']);
        $this->milikB = Produk::factory()->create(['mitra_id' => $this->b->mitra_id, 'nama_produk' => 'Kue B']);
    }

    private function ajukan(array $isi = [])
    {
        return $this->actingAs($this->a, 'mitra')->post("/mitra/barter/ajukan/{$this->milikB->produk_id}", $isi + [
            'tipe_tawaran' => 'existing', 'produk_ditawarkan_id' => $this->milikA->produk_id, 'jumlah_ditawarkan' => 4,
        ]);
    }

    private function terima(Barter $barter)
    {
        return $this->actingAs($this->b, 'mitra')->patch("/mitra/barter/{$barter->barter_id}/accept");
    }

    public function test_barter_diterima_memindahkan_produk_dan_stok(): void
    {
        $this->ajukan()->assertSessionHas('success');
        $barter = Barter::firstOrFail();
        $this->terima($barter)->assertSessionHas('success');

        $this->assertSame('Selesai', $barter->fresh()->status_barter);
        $this->assertSame($this->a->mitra_id, $this->milikB->fresh()->mitra_id);
        $this->assertSame(6, $this->milikA->fresh()->stok_tersisa);
        $this->assertDatabaseHas('produk', ['mitra_id' => $this->b->mitra_id, 'nama_produk' => 'Roti A', 'stok_tersisa' => 4, 'status_produk' => 'Ditarik']);

        // Klik kedua, pembatalan, dan penolakan sesudahnya tidak mengubah apa pun.
        $this->terima($barter)->assertSessionHas('error');
        $this->patch("/mitra/barter/{$barter->barter_id}/reject")->assertSessionHas('error');
        $this->actingAs($this->a, 'mitra')->patch("/mitra/barter/{$barter->barter_id}/cancel")->assertSessionHas('error');
        $this->assertSame('Selesai', $barter->fresh()->status_barter);
        $this->assertDatabaseCount('produk', 3);
    }

    public function test_barter_ditolak_bila_stok_yang_ditawarkan_sudah_berkurang(): void
    {
        $this->ajukan();
        $this->milikA->update(['stok_tersisa' => 3]);

        $this->terima(Barter::first())->assertSessionHas('error');
        $this->assertSame($this->b->mitra_id, $this->milikB->fresh()->mitra_id);
        $this->assertSame('Diajukan', Barter::first()->status_barter);
    }

    public function test_barter_ditolak_bila_produk_yang_ditawarkan_sudah_pindah_toko(): void
    {
        $this->ajukan();
        $this->milikA->update(['mitra_id' => Mitra::factory()->create()->mitra_id]);

        $this->terima(Barter::first())->assertSessionHas('error');
        $this->assertSame(10, $this->milikA->fresh()->stok_tersisa);
    }

    public function test_pengajuan_yang_tidak_wajar_ditolak(): void
    {
        $this->ajukan(['jumlah_ditawarkan' => 11])->assertSessionHasErrors('jumlah_ditawarkan');
        $this->ajukan(['produk_ditawarkan_id' => $this->milikB->produk_id])->assertSessionHasErrors('produk_ditawarkan_id');
        $this->post("/mitra/barter/ajukan/{$this->milikA->produk_id}", ['tipe_tawaran' => 'existing'])->assertSessionHas('error');
        $this->milikB->update(['waktu_kadaluarsa' => now()->subHour()]);
        $this->ajukan()->assertSessionHas('error');

        $this->assertDatabaseCount('barter', 0);
    }

    public function test_barang_manual_bisa_diajukan_dan_diterima(): void
    {
        $this->ajukan([
            'tipe_tawaran' => 'manual', 'nama_barang_manual' => 'Tepung 5 kg', 'deskripsi_barang_manual' => 'Baru', 'harga_perkiraan' => 50000,
            'kategori_id' => $this->milikA->kategori_id, 'foto_barang_manual' => UploadedFile::fake()->image('tepung.jpg'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->terima(Barter::first())->assertSessionHas('success');
        $this->assertDatabaseHas('produk', ['mitra_id' => $this->b->mitra_id, 'nama_produk' => 'Tepung 5 kg', 'harga_normal' => 50000]);
    }

    public function test_formulir_barang_manual_mengirim_kategori_yang_benar(): void
    {
        $this->actingAs($this->a, 'mitra')->get("/mitra/barter/ajukan/{$this->milikB->produk_id}")
            ->assertOk()
            ->assertSee('value="' . $this->milikA->kategori_id . '"', false);
    }

    public function test_pihak_ketiga_tidak_bisa_ikut_campur(): void
    {
        $this->ajukan();
        $id = Barter::first()->barter_id;
        $this->actingAs(Mitra::factory()->create(), 'mitra');

        foreach (['accept', 'reject', 'cancel'] as $aksi) {
            $this->patch("/mitra/barter/{$id}/{$aksi}")->assertForbidden();
        }
    }
}
