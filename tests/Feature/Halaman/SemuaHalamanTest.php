<?php

namespace Tests\Feature\Halaman;

use App\Models\Admin;
use App\Models\Mitra;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Bantuan\DataLengkap;
use Tests\TestCase;

/**
 * Membuka setiap halaman panel yang terdaftar di routes/web.php. Halaman baru ikut diperiksa
 * dengan sendirinya: tampil tanpa error, teks dari pengguna di-escape, dan semua tautan
 * serta formulirnya menuju rute yang benar-benar ada dengan metode yang cocok.
 */
class SemuaHalamanTest extends TestCase
{
    use DataLengkap, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isiData();
    }

    public function test_semua_halaman_admin(): void
    {
        $this->actingAs($this->superAdmin, 'admin');
        $this->periksaSemua('admin/', ['rekening_bank' => $this->parameter['rekeningAdmin'], 'id' => $this->parameter['barter']], [
            'admin/login' => 302, 'admin/rekening-bank/{rekening_bank}/edit' => 302, // disunting lewat jendela di halaman daftar
            'admin/penyanggahan/{sanggahan}/bukti/{urutan}' => 404, // berkasnya memang tidak ada
        ]);

        foreach ([
            '/admin/barter/' . $this->parameter['barterUser'], '/admin/barter?status=Diajukan', '/admin/mitra?cari=toko', '/admin/users?cari=budi',
            '/admin/mitra/' . $this->mitra->mitra_id, '/admin/pemasukan?hal_penarikan=1', '/admin/laporan?status=Ditindak',
        ] as $alamat) {
            $this->periksa($alamat);
        }
    }

    public function test_semua_halaman_yang_terlihat_admin_biasa(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        foreach (['dashboard', 'kategori-usaha', 'penyanggahan', 'mitra', 'barter', 'users', 'laporan', 'siaran'] as $menu) {
            $this->periksa("/admin/{$menu}");
        }
    }

    public function test_semua_halaman_mitra(): void
    {
        $this->actingAs($this->mitra, 'mitra');
        $this->periksaSemua('mitra/', ['rekening_bank' => $this->parameter['rekeningMitra'], 'id' => $this->mitra->mitra_id], [
            'mitra/login' => 302, 'mitra/register' => 302, 'mitra/akun-diblokir' => 302, 'mitra/forgot-password' => 302, 'mitra/reset-password/{token}' => 302,
            'mitra/rekening-bank/{rekening_bank}/edit' => 302, // disunting lewat jendela di halaman daftar
            'mitra/produk/rekomendasi-harga' => 302, // data untuk formulir, tanpa kategori_id ditolak
            'mitra/riwayat-transaksi/export/excel' => 200, 'mitra/{id}/logo' => 404, 'mitra/profile/logo' => 404,
            'mitra/produk/{id}/image' => 302, // dialihkan ke penyimpanan berkas
        ], [
            'mitra/barter/ajukan/{produk}' => ['produk' => $this->parameter['produkLain']],
            'mitra/produk/{id}/image' => ['id' => $this->parameter['produk']],
        ]);

        foreach (['/mitra/produk?cari=roti', '/mitra/riwayat-transaksi?cari=budi', '/mitra/pesanan?cari=budi', '/mitra/insight?hari=90'] as $alamat) {
            $this->periksa($alamat);
        }
    }

    public function test_halaman_mitra_yang_menunggu_atau_ditolak(): void
    {
        foreach ([Mitra::factory()->menunggu()->create(), Mitra::factory()->ditolak()->create()] as $mitra) {
            $this->actingAs($mitra, 'mitra');
            $this->periksa('/mitra/dashboard');
            $this->periksa('/mitra/profile');
        }
    }

    public function test_semua_halaman_umum(): void
    {
        foreach ([
            '/', '/chat-ai', '/user/register', '/user/forgot-password', '/user/reset-password/abc?email=a@contoh.com', '/user/reset-password/selesai',
            '/admin/login', '/mitra/login', '/mitra/register', '/mitra/akun-diblokir', '/mitra/forgot-password', '/mitra/reset-password/abc?email=a@contoh.com',
        ] as $alamat) {
            $this->periksa($alamat);
        }
        $this->actingAs($this->parameter['pembeli'], 'web');
        $this->periksa('/chat-ai');
    }

    public function test_halaman_kosong_tetap_tampil(): void
    {
        $this->actingAs(Mitra::factory()->create(), 'mitra');
        foreach (['dashboard', 'produk', 'barter', 'barter/inbox', 'pesanan', 'riwayat-transaksi', 'ulasan', 'voucher', 'voucher/create', 'pemasukan', 'rekening-bank', 'slider', 'slider/create', 'siaran', 'insight'] as $menu) {
            $this->periksa("/mitra/{$menu}");
        }
    }

    private function periksaSemua(string $awalan, array $parameter, array $statusLain, array $parameterKhusus = []): void
    {
        $diperiksa = 0;

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $uri => $rute) {
            if (! str_starts_with($uri, $awalan)) {
                continue;
            }

            $nilai = ($parameterKhusus[$uri] ?? []) + $parameter + $this->parameter + ['token' => 'abc'];
            $alamat = '/' . preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $nilai[$m[1]] ?? $this->fail("Parameter {$m[1]} untuk {$uri} belum disiapkan."), $uri);

            if (isset($statusLain[$uri])) {
                $this->get($alamat)->assertStatus($statusLain[$uri]);
            } else {
                $this->periksa($alamat);
            }
            $diperiksa++;
        }

        $this->assertGreaterThan(15, $diperiksa);
    }

    private function periksa(string $alamat): void
    {
        $jawaban = $this->get($alamat);
        $this->assertSame(200, $jawaban->status(), "{$alamat}: " . ($jawaban->exception?->getMessage() ?? "status {$jawaban->status()}"));

        $html = $jawaban->getContent();
        $this->assertStringNotContainsString('<b id=bocor>', $html, "{$alamat} menampilkan teks pengguna tanpa escape.");
        $this->assertDoesNotMatchRegularExpression('/\{\{|\{!!|@(csrf|if|foreach|endif)\b/', preg_replace('~<(script|style)\b.*?</\1>~s', '', $html), "{$alamat} masih memuat sintaks Blade mentah.");

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new DOMXPath($dom);

        /** @var DOMElement $elemen */
        foreach ($xpath->query('//@*[starts-with(name(), "on")]') as $atribut) {
            $this->assertStringNotContainsString('bocor', $atribut->value, "{$alamat}: teks pengguna masuk ke {$atribut->nodeName}.");
        }
        foreach ($xpath->query('//a[@href]') as $elemen) {
            $this->pastikanAdaRutenya('GET', $elemen->getAttribute('href'), $alamat);
        }
        foreach ($xpath->query('//form') as $elemen) {
            $metode = strtoupper($elemen->getAttribute('method') ?: 'GET');
            $pengganti = $xpath->query('.//input[@name="_method"]', $elemen)->item(0);
            if ($metode === 'POST') {
                $this->assertGreaterThan(0, $xpath->query('.//input[@name="_token"]', $elemen)->length, "{$alamat}: formulir tanpa @csrf.");
            }
            $this->pastikanAdaRutenya($pengganti ? strtoupper($pengganti->getAttribute('value')) : $metode, $elemen->getAttribute('action'), $alamat);
        }

        $id = array_map(fn ($a) => $a->value, iterator_to_array($xpath->query('//*[@id]/@id')));
        $this->assertSame([], array_values(array_diff_assoc($id, array_unique($id))), "{$alamat} memuat id ganda.");
    }

    /** Tautan ke situs lain, jangkar, dan berkas di folder public dilewati. */
    private function pastikanAdaRutenya(string $metode, string $tujuan, string $halaman): void
    {
        $dasar = url('/');
        if ($tujuan === '' || $tujuan[0] === '#' || preg_match('~^(mailto|tel|javascript|data):~', $tujuan)) {
            return;
        }
        if (preg_match('~^https?://~', $tujuan) && ! str_starts_with($tujuan, $dasar)) {
            return;
        }

        $jalur = parse_url($tujuan, PHP_URL_PATH) ?: '/';
        if ((str_starts_with($jalur, '/storage/')) || ($jalur !== '/' && is_file(public_path($jalur)))) {
            return;
        }

        try {
            Route::getRoutes()->match(Request::create($jalur, $metode));
        } catch (HttpExceptionInterface $e) {
            $this->fail("{$halaman}: {$metode} {$tujuan} tidak punya rute ({$e->getStatusCode()}).");
        }
    }
}
