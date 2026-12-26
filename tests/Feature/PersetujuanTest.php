<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mitra;
use App\Models\Siaran;
use App\Models\Slider;
use App\Services\PemeliharaanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Slider beranda dan notifikasi: dari mitra harus disetujui SuperAdmin dulu, dari admin langsung tampil. */
class PersetujuanTest extends TestCase
{
    use RefreshDatabase;

    private Mitra $mitra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mitra = Mitra::factory()->create(['nama_mitra' => 'Toko Roti']);
    }

    private function sebagaiMitra(?Mitra $mitra = null): static
    {
        return $this->actingAs($mitra ?? $this->mitra, 'mitra');
    }

    private function sebagaiSuperAdmin(): static
    {
        return $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin');
    }

    private function isianSlider(array $ubahan = []): array
    {
        return $ubahan + ['judul' => 'Diskon sore', 'deskripsi' => 'Mulai pukul 17.00', 'gambar' => UploadedFile::fake()->image('slider.jpg', 1280, 720)];
    }

    private function ajukanSlider(): Slider
    {
        $this->sebagaiMitra()->post('/mitra/slider', $this->isianSlider())->assertSessionHas('success');

        return Slider::latest('slider_id')->firstOrFail();
    }

    private function setujui(Slider|Siaran $pengajuan, array $isi = [])
    {
        $jenis = $pengajuan instanceof Slider ? 'slider' : 'siaran';

        return $this->sebagaiSuperAdmin()->patch("/admin/{$jenis}/{$pengajuan->getKey()}/putuskan", $isi + ['keputusan' => 'setujui', 'versi' => $pengajuan->versi()]);
    }

    public function test_slider_mitra_baru_tampil_setelah_disetujui(): void
    {
        $slider = $this->ajukanSlider();
        $this->getJson('/api/slider')->assertExactJson([]);

        $this->setujui($slider)->assertSessionHas('success');
        $this->getJson('/api/slider')->assertExactJson([[
            'id' => $slider->slider_id, 'judul' => 'Diskon sore', 'deskripsi' => 'Mulai pukul 17.00', 'gambar' => $slider->urlGambar(),
            'mitra_id' => $this->mitra->mitra_id, 'nama_toko' => 'Toko Roti',
        ]]);
        $this->assertStringStartsWith('http', $slider->urlGambar());
        $this->assertDatabaseHas('mitra_notifikasi', ['mitra_id' => $this->mitra->mitra_id, 'judul' => 'Slider disetujui']);

        $this->mitra->update(['status_akun' => 'Diblokir']);
        $this->getJson('/api/slider')->assertExactJson([]);
    }

    public function test_slider_yang_diubah_mitra_harus_diperiksa_lagi(): void
    {
        $slider = $this->ajukanSlider();
        $versiLama = $slider->versi();

        $this->travel(5)->seconds();
        $this->sebagaiMitra()->put("/mitra/slider/{$slider->slider_id}", $this->isianSlider(['judul' => 'Isi lain']))->assertSessionHas('success');

        // Admin masih memandang isi yang lama, jadi persetujuannya tidak berlaku untuk isi baru.
        $this->setujui($slider->fresh(), ['versi' => $versiLama])->assertSessionHas('error');
        $this->assertSame('Menunggu', $slider->fresh()->status);

        $this->setujui($slider->fresh())->assertSessionHas('success');
        $this->sebagaiMitra()->put("/mitra/slider/{$slider->slider_id}", $this->isianSlider(['judul' => 'Isi ketiga', 'gambar' => null]))->assertSessionHas('success');
        $this->assertSame('Menunggu', $slider->fresh()->status);
        $this->getJson('/api/slider')->assertExactJson([]);
    }

    /** Gambarnya bisa lama diunggah, dan selama itu admin bisa saja menyetujui isi yang lama. */
    public function test_persetujuan_selagi_mitra_menyimpan_tidak_berlaku_untuk_isi_baru(): void
    {
        $slider = $this->ajukanSlider();
        Slider::query()->update(['status' => 'Disetujui']);

        $slider->simpanIsi(['judul' => 'Isi baru', 'status' => 'Menunggu'], null);

        $this->assertSame(['Isi baru', 'Menunggu'], [$slider->fresh()->judul, $slider->fresh()->status]);
    }

    public function test_slider_yang_pernah_disembunyikan_tampil_lagi_setelah_disetujui(): void
    {
        $slider = $this->ajukanSlider();
        $slider->update(['aktif' => false]);

        $this->setujui($slider)->assertSessionHas('success');
        $this->assertCount(1, $this->getJson('/api/slider')->json());
    }

    public function test_pengajuan_mitra_yang_diblokir_hanya_bisa_ditolak(): void
    {
        $slider = $this->ajukanSlider();
        $this->post('/mitra/siaran', ['judul' => 'Promo', 'isi' => 'Ayo mampir'])->assertSessionHas('success');
        $siaran = Siaran::firstOrFail();
        $this->mitra->update(['status_akun' => 'Diblokir']);

        $this->setujui($slider)->assertSessionHas('error');
        $this->setujui($siaran)->assertSessionHas('error');
        foreach (['/admin/slider', '/admin/siaran'] as $halaman) {
            $this->get($halaman)->assertOk()->assertSee('Diblokir');
        }
        $this->setujui($siaran, ['keputusan' => 'tolak', 'catatan_admin' => 'Akunnya bermasalah'])->assertSessionHas('success');
        $this->assertSame(['Menunggu', 'Ditolak'], [$slider->fresh()->status, $siaran->fresh()->status]);
    }

    /** Beberapa menit setelah diganti, aplikasi masih bisa menerima daftar slider yang lama. */
    public function test_gambar_slider_lama_baru_dihapus_sehari_kemudian(): void
    {
        $slider = $this->ajukanSlider();
        $lama = $slider->gambar;
        $this->put("/mitra/slider/{$slider->slider_id}", $this->isianSlider())->assertSessionHas('success');

        $this->assertSame(0, app(PemeliharaanService::class)->jalankan()['gambar_slider_dihapus']);
        Storage::assertExists($lama);

        $this->travel(2)->days();
        $this->assertSame(1, app(PemeliharaanService::class)->jalankan()['gambar_slider_dihapus']);
        Storage::assertMissing($lama);
        Storage::assertExists($slider->fresh()->gambar);
    }

    public function test_penolakan_wajib_disertai_alasan(): void
    {
        $slider = $this->ajukanSlider();
        $this->setujui($slider, ['keputusan' => 'tolak'])->assertSessionHasErrors('catatan_admin');
        $this->setujui($slider, ['keputusan' => 'tolak', 'catatan_admin' => 'Gambarnya buram'])->assertSessionHas('success');

        $this->assertSame('Ditolak', $slider->fresh()->status);
        $this->sebagaiMitra()->get("/mitra/slider/{$slider->slider_id}/edit")->assertSee('Gambarnya buram');
        $this->setujui($slider->fresh())->assertSessionHas('error');
    }

    public function test_antrean_satu_mitra_dibatasi(): void
    {
        foreach (range(1, 3) as $i) {
            $slider = $this->ajukanSlider();
            $this->post('/mitra/siaran', ['judul' => "Promo {$i}", 'isi' => 'Ayo mampir'])->assertSessionHas('success');
        }
        $this->get('/mitra/slider/create')->assertRedirect('/mitra/slider')->assertSessionHas('error');
        $this->post('/mitra/slider', $this->isianSlider())->assertSessionHas('error');
        $this->post('/mitra/siaran', ['judul' => 'Promo', 'isi' => 'Ayo mampir'])->assertSessionHas('error');
        $this->put("/mitra/slider/{$slider->slider_id}", $this->isianSlider())->assertSessionHas('success');
        $this->assertSame([3, 3], [Slider::count(), Siaran::count()]);
    }

    public function test_slider_mitra_lain_dan_menu_persetujuan_tertutup(): void
    {
        $slider = $this->ajukanSlider();
        $siaran = Siaran::create(['mitra_id' => $this->mitra->mitra_id, 'judul' => 'Promo', 'isi' => 'Ayo']);

        $this->sebagaiMitra(Mitra::factory()->create());
        $this->get("/mitra/slider/{$slider->slider_id}/edit")->assertForbidden();
        $this->put("/mitra/slider/{$slider->slider_id}", $this->isianSlider())->assertForbidden();
        $this->delete("/mitra/slider/{$slider->slider_id}")->assertForbidden();
        $this->delete("/mitra/siaran/{$siaran->siaran_id}")->assertForbidden();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get('/admin/slider')->assertForbidden();
        $this->patch("/admin/slider/{$slider->slider_id}/putuskan", ['keputusan' => 'setujui', 'versi' => $slider->versi()])->assertForbidden();
        $this->patch("/admin/siaran/{$siaran->siaran_id}/putuskan", ['keputusan' => 'setujui'])->assertForbidden();
        $this->assertSame(['Menunggu', 'Menunggu'], [$slider->fresh()->status, $siaran->fresh()->status]);
    }

    public function test_slider_superadmin_langsung_tampil_menurut_urutan(): void
    {
        config(['foodlink.maks_slider' => 2]);
        $this->sebagaiSuperAdmin();
        foreach (['Ketiga' => [9, '1'], 'Kedua' => [5, '1'], 'Pertama' => [1, '1'], 'Mati' => [0, null]] as $judul => [$urutan, $aktif]) {
            $this->post('/admin/slider', $this->isianSlider(compact('judul', 'urutan', 'aktif')))->assertSessionHas('success');
        }
        $this->assertSame(['Pertama', 'Kedua'], $this->getJson('/api/slider')->json('*.judul'));

        $slider = Slider::where('judul', 'Pertama')->firstOrFail();
        $this->put("/admin/slider/{$slider->slider_id}", $this->isianSlider(['urutan' => 1, 'gambar' => null]))->assertSessionHas('success');
        $this->assertFalse($slider->fresh()->aktif);
        $this->delete("/admin/slider/{$slider->slider_id}")->assertSessionHas('success');
        $this->assertModelMissing($slider);
    }

    public function test_notifikasi_admin_langsung_terbit_dan_notifikasi_mitra_menunggu(): void
    {
        $this->sebagaiMitra()->post('/mitra/siaran', ['judul' => 'Dari toko', 'isi' => 'Diskon'])->assertSessionHas('success');
        $this->actingAs(Admin::factory()->create(), 'admin')->post('/admin/siaran', ['judul' => 'Dari admin', 'isi' => 'Halo'])->assertSessionHas('success');
        $this->assertSame(['Dari admin'], $this->getJson('/api/notifikasi')->json('*.judul'));

        $this->travel(1)->minutes();
        $siaran = Siaran::where('judul', 'Dari toko')->firstOrFail();
        $this->setujui($siaran)->assertSessionHas('success');
        $this->getJson('/api/notifikasi')->assertJsonPath('0', [
            'id' => $siaran->siaran_id, 'judul' => 'Dari toko', 'isi' => 'Diskon', 'pengirim' => 'Toko Roti', 'mitra_id' => $this->mitra->mitra_id,
            'waktu' => $siaran->fresh()->untukAplikasi()['waktu'],
        ])->assertJsonPath('1.pengirim', 'FoodLink');

        $this->setujui($siaran)->assertSessionHas('error');
        $this->sebagaiMitra()->delete("/mitra/siaran/{$siaran->siaran_id}")->assertSessionHas('error');

        $this->travel(31)->days();
        $this->getJson('/api/notifikasi')->assertExactJson([]);
    }

    public function test_mitra_membatalkan_notifikasi_yang_masih_menunggu(): void
    {
        $this->sebagaiMitra()->post('/mitra/siaran', ['judul' => 'Salah ketik', 'isi' => 'Diskon']);
        $this->delete('/mitra/siaran/' . Siaran::firstOrFail()->siaran_id)->assertSessionHas('success');
        $this->assertDatabaseCount('siaran', 0);
        $this->post('/mitra/siaran', ['judul' => str_repeat('a', 66), 'isi' => ''])->assertSessionHasErrors(['judul', 'isi']);
        $this->post('/mitra/slider', $this->isianSlider(['deskripsi' => str_repeat('a', 701)]))->assertSessionHasErrors('deskripsi');
    }

    /** Jaringan Vercel hanya menyimpan jawaban yang tidak membawa cookie. */
    public function test_isi_beranda_bisa_disimpan_jaringan_vercel(): void
    {
        foreach (['/api/slider', '/api/notifikasi'] as $alamat) {
            $jawaban = $this->getJson($alamat)->assertOk();
            $this->assertStringContainsString('s-maxage=300', $jawaban->headers->get('Cache-Control'));
            $this->assertStringContainsString('public', $jawaban->headers->get('Cache-Control'));
            $this->assertFalse($jawaban->headers->has('Set-Cookie'));
        }
    }

    public function test_notifikasi_langsung_dikirim_lewat_firebase(): void
    {
        config(['services.firebase.credentials' => base64_encode(json_encode(['project_id' => 'proyek-uji', 'client_email' => 'uji@contoh.test', 'private_key' => $this->kunciBaru()]))]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token-uji']),
            'fcm.googleapis.com/*' => Http::sequence()->push(['name' => 'ok'])->push(['error' => 'sibuk'], 503),
        ]);

        $this->sebagaiSuperAdmin()->post('/admin/siaran', ['judul' => 'Flash sale', 'isi' => 'Mulai sekarang'])->assertSessionHas('success', 'Notifikasi terbit. Ponsel pembeli langsung menerimanya.');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/proyek-uji/messages:send'
            && $r->hasHeader('Authorization', 'Bearer token-uji')
            && $r['message']['topic'] === 'siaran'
            && $r['message']['data'] === array_map(strval(...), Siaran::firstOrFail()->untukAplikasi()));

        // Gagal mengirim langsung tidak membatalkan notifikasinya: ponsel mengambilnya saat memeriksa berkala.
        $this->post('/admin/siaran', ['judul' => 'Kedua', 'isi' => 'Tetap terbit'])->assertSessionHas('success');
        $this->assertCount(2, $this->getJson('/api/notifikasi')->json());
    }

    private function kunciBaru(): string
    {
        // Di Windows, PHP mencari openssl.cnf yang sering tidak ada. Berkas kosong sudah cukup.
        $opsi = ['config' => tempnam(sys_get_temp_dir(), 'ssl'), 'private_key_bits' => 2048];
        openssl_pkey_export(openssl_pkey_new($opsi), $kunci, null, $opsi);
        unlink($opsi['config']);

        return $kunci;
    }
}
