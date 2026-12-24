<?php

namespace Tests\Unit;

use App\Support\GambarBase64;
use App\Support\PenyensorData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DukunganTest extends TestCase
{
    #[DataProvider('kunci')]
    public function test_nilai_rahasia_disensor(string $kunci, bool $disensor): void
    {
        $this->assertSame($disensor ? PenyensorData::PENGGANTI : 'nilai', PenyensorData::sensor([$kunci => 'nilai'])[$kunci]);
    }

    public static function kunci(): array
    {
        return [
            ['password', true], ['password_hash', true], ['Password_Baru_confirmation', true], ['kata_sandi', true], ['snap_token', true],
            ['signature_key', true], ['pin', true], ['kode_otp', true], ['pinggir', false], ['nama', false], ['kode_voucher', false],
        ];
    }

    public function test_isi_panjang_dan_gambar_diringkas(): void
    {
        $hasil = PenyensorData::sensor(['a' => str_repeat('x', 600), 'b' => ['foto' => 'data:image/png;base64,AAAA'], 'password' => '']);

        $this->assertStringEndsWith('... [dipotong]', $hasil['a']);
        $this->assertSame('[BASE64_IMAGE_DATA]', $hasil['b']['foto']);
        $this->assertSame('', $hasil['password']);
    }

    public function test_hanya_foto_yang_disajikan(): void
    {
        $this->assertSame('isi', GambarBase64::respons('data:image/jpeg;base64,' . base64_encode('isi'))->getContent());
        $this->assertNull(GambarBase64::respons('data:image/svg+xml;base64,' . base64_encode('<svg/>')));
        $this->assertNull(GambarBase64::respons('produk/roti.jpg'));
    }
}
