<?php

namespace Tests\Feature\Mitra;

use App\Models\Admin;
use App\Models\Mitra;
use App\Models\PenarikanDana;
use App\Models\RekeningBank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PemasukanTest extends TestCase
{
    use RefreshDatabase;

    private Mitra $mitra;
    private RekeningBank $rekening;
    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = Admin::factory()->superAdmin()->create();
        $this->mitra = Mitra::factory()->create(['saldo_pemasukan' => 60000]);
        $this->rekening = $this->mitra->rekeningBanks()->create(['nama_bank' => 'BCA', 'nomor_rekening' => '123', 'nama_pemilik' => 'Budi']);
    }

    private function tarik(int $jumlah, ?int $rekening = null)
    {
        return $this->actingAs($this->mitra->fresh(), 'mitra')
            ->post('/mitra/pemasukan/tarik', ['jumlah' => $jumlah, 'rekening_bank_id' => $rekening ?? $this->rekening->rekening_id]);
    }

    private function review(PenarikanDana $penarikan, string $aksi)
    {
        return $this->actingAs($this->superAdmin->fresh(), 'admin')
            ->patch("/admin/review-penarikan/{$penarikan->penarikan_id}", ['action' => $aksi]);
    }

    public function test_penarikan_tidak_bisa_melebihi_saldo(): void
    {
        $this->tarik(50000)->assertSessionHas('success');
        $this->tarik(50000)->assertSessionHasErrors('jumlah');

        $this->assertSame(10000, (int) $this->mitra->fresh()->saldo_pemasukan);
        $this->assertDatabaseCount('penarikan_dana', 1);
    }

    public function test_rekening_mitra_lain_ditolak(): void
    {
        $lain = Mitra::factory()->create()->rekeningBanks()->create(['nama_bank' => 'BNI', 'nomor_rekening' => '9', 'nama_pemilik' => 'X']);

        $this->tarik(20000, $lain->rekening_id)->assertSessionHasErrors('rekening_bank_id');
        $this->patch("/mitra/rekening-bank/{$lain->rekening_id}", ['nama_bank' => 'A', 'nomor_rekening' => '1', 'nama_pemilik' => 'B'])->assertForbidden();
        $this->delete("/mitra/rekening-bank/{$lain->rekening_id}")->assertForbidden();
    }

    public function test_penolakan_mengembalikan_saldo_hanya_sekali(): void
    {
        $this->tarik(50000);
        $penarikan = PenarikanDana::first();

        $this->review($penarikan, 'reject')->assertSessionHas('success');
        $this->review($penarikan, 'reject')->assertSessionHas('error');
        $this->review($penarikan, 'approve')->assertSessionHas('error');

        $this->assertSame(60000, (int) $this->mitra->fresh()->saldo_pemasukan);
        $this->assertSame('Ditolak', $penarikan->fresh()->status);
    }

    public function test_persetujuan_memotong_pajak_dan_tercatat_sekali(): void
    {
        $this->tarik(50000);
        $penarikan = PenarikanDana::first();

        $this->review($penarikan, 'approve')->assertSessionHas('success');
        $this->review($penarikan, 'approve')->assertSessionHas('error');

        $this->assertSame(1250, $penarikan->fresh()->potongan_pajak);
        $this->assertSame(1250, (int) $this->superAdmin->fresh()->saldo_pemasukan);
        $this->assertDatabaseHas('log_keuangan', ['tipe' => 'pajak_penarikan_mitra', 'jumlah' => 1250, 'penarikan_id' => $penarikan->penarikan_id]);
        $this->assertDatabaseCount('log_keuangan', 1);
    }

    public function test_superadmin_juga_tidak_bisa_menarik_melebihi_saldo(): void
    {
        $this->superAdmin->update(['saldo_pemasukan' => 30000]);
        $rekening = $this->superAdmin->rekeningBanks()->create(['nama_bank' => 'BCA', 'nomor_rekening' => '1', 'nama_pemilik' => 'FoodLink']);
        $tarik = fn () => $this->actingAs($this->superAdmin->fresh(), 'admin')
            ->post('/admin/pemasukan/tarik', ['jumlah' => 20000, 'rekening_bank_id' => $rekening->rekening_id]);

        $tarik()->assertSessionHas('success');
        $tarik()->assertSessionHasErrors('jumlah');

        $this->assertSame(10000, (int) $this->superAdmin->fresh()->saldo_pemasukan);
        $this->assertDatabaseHas('log_keuangan', ['tipe' => 'penarikan_saldo', 'jumlah' => -20000]);
    }

    public function test_rekening_yang_sudah_dipakai_tidak_bisa_dihapus(): void
    {
        $this->tarik(20000);

        $this->delete("/mitra/rekening-bank/{$this->rekening->rekening_id}")->assertSessionHas('error');
        $this->assertDatabaseHas('rekening_bank', ['rekening_id' => $this->rekening->rekening_id]);
    }
}
