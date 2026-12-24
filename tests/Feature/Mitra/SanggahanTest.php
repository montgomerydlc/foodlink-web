<?php

namespace Tests\Feature\Mitra;

use App\Models\Admin;
use App\Models\Mitra;
use App\Models\PenyanggahanMitra;
use App\Notifications\SanggahanDiputuskanNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SanggahanTest extends TestCase
{
    use RefreshDatabase;

    private function ajukan(Mitra $mitra)
    {
        return $this->post('/mitra/akun-diblokir', [
            'email_bisnis' => $mitra->email_bisnis,
            'alasan_sanggah' => 'Kami tidak pernah melanggar ketentuan apa pun.',
            'bukti_files' => [UploadedFile::fake()->createWithContent('ktp.pdf', "%PDF-1.4\nisi rahasia KTP")],
        ]);
    }

    public function test_bukti_disimpan_terenkripsi_dan_hanya_admin_yang_bisa_membukanya(): void
    {
        $mitra = Mitra::factory()->diblokir()->create();
        $this->ajukan($mitra)->assertSessionHasNoErrors()->assertRedirect(route('mitra.login'));

        $sanggahan = PenyanggahanMitra::firstOrFail();
        $isiTersimpan = Storage::disk('local')->get($sanggahan->bukti_files[0]['path']);
        $this->assertStringNotContainsString('rahasia', $isiTersimpan);
        $this->assertStringNotContainsString('PDF', $isiTersimpan);

        $alamat = "/admin/penyanggahan/{$sanggahan->sanggahan_id}/bukti/0";
        $this->get($alamat)->assertRedirect(route('admin.login'));

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get($alamat)->assertOk()->assertHeader('content-type', 'application/pdf')->assertSee('isi rahasia KTP');
        $this->get("/admin/penyanggahan/{$sanggahan->sanggahan_id}/bukti/9")->assertNotFound();
        $this->get('/admin/penyanggahan')->assertOk()->assertSee($alamat, false)->assertDontSee('supabase.co', false);
    }

    public function test_keputusan_admin_sampai_ke_mitra_dan_hanya_sekali(): void
    {
        Notification::fake();
        $mitra = Mitra::factory()->diblokir()->create();
        $this->ajukan($mitra);
        $alamat = '/admin/penyanggahan/' . PenyanggahanMitra::first()->sanggahan_id;
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->put($alamat, ['action' => 'approve', 'catatan_admin' => 'Bukti lengkap'])->assertSessionHas('success');
        $this->put($alamat, ['action' => 'reject'])->assertSessionHas('error');

        $this->assertSame('Aktif', $mitra->fresh()->status_akun);
        $this->assertDatabaseHas('penyanggahan_mitra', ['status' => 'Disetujui', 'catatan_admin' => 'Bukti lengkap']);
        Notification::assertSentToTimes($mitra, SanggahanDiputuskanNotification::class, 1);
    }

    public function test_sanggahan_ganda_atau_akun_aktif_ditolak(): void
    {
        $mitra = Mitra::factory()->diblokir()->create();
        $this->ajukan($mitra);
        $this->ajukan($mitra)->assertSessionHas('error');
        $this->ajukan(Mitra::factory()->create())->assertSessionHas('error');

        $this->assertDatabaseCount('penyanggahan_mitra', 1);
    }

    public function test_bukti_lama_dienkripsi_oleh_pekerjaan_harian_di_server(): void
    {
        Storage::put('sanggahan_bukti/lama.pdf', 'isi KTP lama');
        $lama = PenyanggahanMitra::create([
            'mitra_id' => Mitra::factory()->create()->mitra_id, 'alasan_sanggah' => 'x', 'status' => 'Pending',
            'bukti_files' => ['sanggahan_bukti/lama.pdf', 'sanggahan_bukti/sudah-hilang.jpg'],
        ]);

        // Dari laptop kuncinya bisa berbeda dengan server, jadi perintah ini tidak boleh menyentuhnya.
        $this->artisan('foodlink:harian')->assertSuccessful();
        Storage::assertExists('sanggahan_bukti/lama.pdf');

        $harian = fn () => $this->withToken('rahasia-cron-uji')->getJson('/api/cron/harian')->assertOk();
        $harian()->assertJsonPath('bukti_dienkripsi', 1);
        $harian()->assertJsonPath('bukti_dienkripsi', 0);

        Storage::assertMissing('sanggahan_bukti/lama.pdf');
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get("/admin/penyanggahan/{$lama->sanggahan_id}/bukti/0")->assertOk()->assertSee('isi KTP lama');
        $this->get("/admin/penyanggahan/{$lama->sanggahan_id}/bukti/1")->assertNotFound();
        $this->get('/admin/penyanggahan')->assertOk();
    }
}
