<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Laporan;
use App\Models\Mitra;
use App\Models\MitraNotifikasi;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private Produk $produk;
    private User $pembeli;

    protected function setUp(): void
    {
        parent::setUp();

        $this->produk = Produk::factory()->create(['nama_produk' => 'Roti Basi']);
        $this->pembeli = User::factory()->create(['nama_lengkap' => 'Pelapor Rahasia']);
        Sanctum::actingAs($this->pembeli);
    }

    private function lapor(array $isi)
    {
        return $this->postJson('/api/laporan', $isi + ['alasan' => 'tidak_layak']);
    }

    private function putuskan(Laporan $laporan, array $isi)
    {
        return $this->actingAs(Admin::factory()->create(), 'admin')->put("/admin/laporan/{$laporan->laporan_id}", $isi);
    }

    public function test_pembeli_melaporkan_produk_dan_tokonya(): void
    {
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertCreated();
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertConflict();
        $this->lapor(['mitra_id' => $this->produk->mitra_id, 'alasan' => 'lainnya', 'keterangan' => 'Selalu tutup'])->assertCreated();

        $this->assertDatabaseHas('laporan', ['produk_id' => $this->produk->produk_id, 'mitra_id' => $this->produk->mitra_id, 'nama_produk' => 'Roti Basi', 'status' => 'Menunggu']);
        $this->assertDatabaseHas('laporan', ['produk_id' => null, 'nama_produk' => null, 'keterangan' => 'Selalu tutup']);

        // Produk yang baru ditarik mitra tetap bisa dilaporkan.
        $dihapus = Produk::factory()->create();
        $dihapus->delete();
        $this->lapor(['produk_id' => $dihapus->produk_id])->assertCreated();
    }

    public function test_laporan_yang_tidak_lengkap_ditolak(): void
    {
        $this->lapor([])->assertUnprocessable()->assertJsonValidationErrors(['produk_id', 'mitra_id']);
        $this->lapor(['produk_id' => $this->produk->produk_id, 'alasan' => 'asal'])->assertJsonValidationErrors('alasan');
        $this->lapor(['produk_id' => $this->produk->produk_id, 'alasan' => 'lainnya'])->assertJsonValidationErrors('keterangan');
        $this->lapor(['produk_id' => 999, 'mitra_id' => $this->produk->mitra_id])->assertNotFound();
        $this->lapor(['mitra_id' => 999])->assertNotFound();
        $this->assertDatabaseCount('laporan', 0);
    }

    public function test_laporan_beruntun_dibatasi(): void
    {
        foreach (Mitra::factory(10)->create() as $mitra) {
            $this->lapor(['mitra_id' => $mitra->mitra_id])->assertCreated();
        }
        $this->lapor(['mitra_id' => Mitra::factory()->create()->mitra_id])->assertTooManyRequests();
    }

    public function test_admin_menindak_laporan_tanpa_membocorkan_pelapornya(): void
    {
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertCreated();
        $laporan = Laporan::firstOrFail();

        $this->putuskan($laporan, ['keputusan' => 'tindak', 'tarik_produk' => '1', 'catatan_admin' => 'Buang stoknya'])->assertSessionHas('success');

        $this->assertSame('Ditarik', $this->produk->fresh()->status_produk);
        $this->assertSame('Ditindak', $laporan->fresh()->status);
        $kabar = MitraNotifikasi::where('mitra_id', $this->produk->mitra_id)->firstOrFail();
        $this->assertStringContainsString('Roti Basi', $kabar->pesan);
        $this->assertStringContainsString('Buang stoknya', $kabar->pesan);
        $this->assertStringNotContainsString('Pelapor', $kabar->judul . $kabar->pesan);

        $this->putuskan($laporan, ['keputusan' => 'abaikan'])->assertSessionHas('error');
        $this->assertSame('Ditindak', $laporan->fresh()->status);
    }

    /** Lewat barter, produk yang dilaporkan bisa sudah menjadi milik toko lain. */
    public function test_penarikan_produk_dikabarkan_ke_pemiliknya_yang_sekarang(): void
    {
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertCreated();
        $laporan = Laporan::firstOrFail();
        $pemilikBaru = Mitra::factory()->create(['nama_mitra' => 'Toko Baru']);
        $this->produk->update(['mitra_id' => $pemilikBaru->mitra_id]);

        $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin/laporan')->assertSee('Kini milik Toko Baru');
        $this->putuskan($laporan, ['keputusan' => 'tindak', 'tarik_produk' => '1'])->assertSessionHas('success');

        $pesan = MitraNotifikasi::pluck('pesan', 'mitra_id');
        $this->assertStringNotContainsString('ditarik', $pesan[$laporan->mitra_id]);
        $this->assertStringContainsString('ditarik', $pesan[$pemilikBaru->mitra_id]);
    }

    public function test_laporan_yang_diabaikan_tidak_mengganggu_mitra(): void
    {
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertCreated();
        $this->putuskan(Laporan::firstOrFail(), ['keputusan' => 'abaikan', 'tarik_produk' => '1'])->assertSessionHas('success');

        $this->assertSame('Tersedia', $this->produk->fresh()->status_produk);
        $this->assertDatabaseCount('mitra_notifikasi', 0);
        $this->lapor(['produk_id' => $this->produk->produk_id])->assertCreated();
    }
}
