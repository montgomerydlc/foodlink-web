<?php

namespace Tests\Feature\Halaman;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class KebijakanPrivasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_kebijakan_privasi_terbuka_tanpa_login_dan_memuat_enam_pasal(): void
    {
        $jawaban = $this->get('/kebijakan-privasi');

        $jawaban->assertOk();
        $jawaban->assertSee('Kebijakan Privasi FoodLink');
        $jawaban->assertSee('name="viewport"', false);

        foreach ([
            'Informasi Pribadi',
            'Keamanan',
            'Penggunaan Data Pesanan',
            'Lokasi',
            'Layanan Pihak Ketiga',
            'Kendali Anda',
            'Midtrans',
            'Firebase',
            'Google Maps',
            'OpenStreetMap',
            'FoodLink AI',
            'Hapus Akun Permanen',
            'foodlinkmeal@gmail.com',
        ] as $teks) {
            $jawaban->assertSee($teks);
        }

        $html = $jawaban->getContent();
        $this->assertDoesNotMatchRegularExpression('/\{\{|\{!!|@(csrf|if|foreach|endif)\b/', preg_replace('~<(script|style)\b.*?</\1>~s', '', $html));

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new DOMXPath($dom);

        $id = array_map(fn ($a) => $a->value, iterator_to_array($xpath->query('//*[@id]/@id')));
        $this->assertSame([], array_values(array_diff_assoc($id, array_unique($id))), 'Halaman kebijakan privasi memuat id ganda.');

        /** @var DOMElement $tautan */
        foreach ($xpath->query('//a[@href]') as $tautan) {
            $tujuan = $tautan->getAttribute('href');
            if ($tujuan === '' || $tujuan[0] === '#' || preg_match('~^(mailto|tel):~', $tujuan)) {
                continue;
            }
            $jalur = parse_url($tujuan, PHP_URL_PATH) ?: '/';
            try {
                Route::getRoutes()->match(Request::create($jalur, 'GET'));
            } catch (HttpExceptionInterface $e) {
                $this->fail("Tautan {$tujuan} tidak punya rute ({$e->getStatusCode()}).");
            }
        }
    }

    public function test_tautan_kebijakan_privasi_di_footer_halaman_depan_mengarah_ke_rute_resmi(): void
    {
        $jawaban = $this->get('/');

        $jawaban->assertOk();

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $jawaban->getContent());
        $xpath = new DOMXPath($dom);

        $tautan = $xpath->query('//footer//a[normalize-space(.)="Kebijakan Privasi"]');
        $this->assertSame(1, $tautan->length, 'Tautan Kebijakan Privasi harus ada di footer.');

        /** @var DOMElement $elemen */
        $elemen = $tautan->item(0);
        $this->assertSame(route('kebijakan-privasi'), $elemen->getAttribute('href'));
    }
}
