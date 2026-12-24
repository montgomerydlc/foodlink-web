<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilMitraTest extends TestCase
{
    use RefreshDatabase;

    private Mitra $mitra;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mitra = Mitra::factory()->create();
        $this->actingAs($this->mitra, 'mitra');
    }

    private function simpan(array $isi)
    {
        return $this->patch('/mitra/profile', $isi + $this->mitra->only('nama_mitra', 'nomor_telepon', 'alamat', 'kategori_usaha_id'));
    }

    public function test_jam_operasional_yang_diisi_mitra_sampai_ke_aplikasi(): void
    {
        $this->simpan(['jam_buka' => '08:00', 'jam_tutup' => '21:30'])->assertSessionHasNoErrors();

        $this->get('/mitra/profile')->assertSee('value="08:00"', false)->assertSee('value="21:30"', false);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/mitra')
            ->assertJsonPath('0.jam_buka', '08:00')->assertJsonPath('0.jam_tutup', '21:30');

        $this->simpan(['jam_buka' => '', 'jam_tutup' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->mitra->fresh()->jam_buka);
    }

    public function test_jam_operasional_harus_lengkap_dan_berupa_jam(): void
    {
        $this->simpan(['jam_buka' => '08:00', 'jam_tutup' => ''])->assertSessionHasErrors('jam_tutup');
        $this->simpan(['jam_buka' => '25:00', 'jam_tutup' => '21:00'])->assertSessionHasErrors('jam_buka');
        $this->assertNull($this->mitra->fresh()->jam_tutup);
    }

    public function test_logo_lama_tidak_hilang_bila_logo_baru_gagal_disimpan(): void
    {
        $lama = UploadedFile::fake()->image('lama.png')->store('logo-lama');
        $this->mitra->update(['logo_mitra' => $lama]);
        $ganti = fn () => $this->simpan(['logo_mitra' => UploadedFile::fake()->image('baru.png')]);

        Storage::put('mitra', 'berkas ini membuat folder mitra/logo tidak bisa dibuat');
        $ganti()->assertServerError();
        $this->assertSame($lama, $this->mitra->fresh()->logo_mitra);
        Storage::assertExists($lama);

        Storage::delete('mitra');
        $ganti()->assertSessionHasNoErrors();
        Storage::assertMissing($lama);
        Storage::assertExists($this->mitra->fresh()->logo_mitra);
    }
}
