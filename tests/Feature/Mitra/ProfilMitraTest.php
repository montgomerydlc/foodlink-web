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

    public function test_lokasi_dan_foto_header_sampai_ke_halaman_toko_di_aplikasi(): void
    {
        $this->simpan(['latitude' => '-6.9175001', 'longitude' => '107.6191002', 'foto_header' => UploadedFile::fake()->image('toko.jpg')])->assertSessionHasNoErrors();
        $lama = $this->mitra->fresh()->foto_header;
        Storage::assertExists($lama);

        $toko = $this->actingAs(User::factory()->create(), 'sanctum')->getJson("/api/mitra/{$this->mitra->mitra_id}")->assertOk()->json();
        $this->assertSame([-6.9175001, 107.6191002], [$toko['latitude'], $toko['longitude']]);
        $this->assertStringStartsWith('http', $toko['foto_header']);

        // Peta yang gagal dimuat mengirim isian kosong. Titik yang sudah ada tidak boleh hilang.
        $this->simpan(['latitude' => '', 'longitude' => '', 'foto_header' => UploadedFile::fake()->image('baru.jpg')])->assertSessionHasNoErrors();
        $this->assertSame(-6.9175001, $this->mitra->fresh()->latitude);
        Storage::assertMissing($lama);

        $this->simpan(['latitude' => '-6.9', 'longitude' => ''])->assertSessionHasErrors('longitude');
        $this->simpan(['latitude' => '51.5', 'longitude' => '0.1'])->assertSessionHasErrors(['latitude', 'longitude']);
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
