<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Penghubung ke penyedia model AI (CosmosIn). Rincian kesalahannya hanya masuk ke log:
 * pengunjung tidak perlu tahu soal kunci API atau saldo kita.
 */
class AsistenAiService
{
    public const MODEL = ['deepseek-v4-flash', 'deepseek-v4-pro', 'deepseek-v4.1-flash', 'qwen4-max', 'gpt-5.6-sol'];

    // Fungsi Vercel dihentikan pada detik ke-60 (lihat vercel.json). Kedua percobaan harus muat di dalamnya.
    private const BATAS_DETIK = 50;
    private const BATAS_PERCOBAAN_PERTAMA = 32;

    /**
     * @param  array<int, array{role: string, content: string}>  $riwayat
     * @param  ?string  $petunjuk  pengganti petunjuk umum, misalnya untuk halaman Insight mitra
     * @return string|null null bila AI tidak bisa menjawab
     */
    public function jawab(string $pesan, array $riwayat, ?string $model = null, ?string $petunjuk = null): ?string
    {
        $kunci = config('services.cosmosin.api_key');
        if (empty($kunci)) {
            Log::error('Chat AI: COSMOS_API_KEY belum diisi.');

            return null;
        }

        $bawaan = config('services.cosmosin.model');
        $isi = [
            ['role' => 'system', 'content' => $petunjuk ?? self::PETUNJUK],
            ...$riwayat,
            ['role' => 'user', 'content' => $pesan],
        ];
        $selesai = microtime(true) + self::BATAS_DETIK;

        // Model bawaan menjadi cadangan bila model pilihan pengguna gagal.
        foreach (array_values(array_unique([$model ?? $bawaan, $bawaan])) as $pilihan) {
            $sisa = $selesai - microtime(true);

            try {
                $respons = Http::withToken($kunci)
                    ->connectTimeout(10)
                    ->timeout((int) ($pilihan === $bawaan ? $sisa : self::BATAS_PERCOBAAN_PERTAMA))
                    ->post(rtrim(config('services.cosmosin.base_url'), '/') . '/chat/completions', [
                        'model' => $pilihan,
                        'messages' => $isi,
                        'temperature' => 0.5,
                        'max_tokens' => 1500,
                    ]);
            } catch (ConnectionException $e) {
                Log::error("Chat AI: {$pilihan} tidak terhubung. {$e->getMessage()}");

                continue;
            }

            $jawaban = $respons->json('choices.0.message.content');
            if ($respons->successful() && is_string($jawaban) && trim($jawaban) !== '') {
                return $jawaban;
            }
            Log::error("Chat AI: {$pilihan} menjawab {$respons->status()}. " . Str::limit($respons->body(), 500));

            // Kunci salah atau saldo habis berlaku untuk semua model.
            if (in_array($respons->status(), [401, 402], true)) {
                return null;
            }
        }

        return null;
    }

    // Ringkas, cepat, tanpa LaTeX, dan mendukung grafik serta kalkulator interaktif.
    private const PETUNJUK = <<<'PETUNJUK'
Kamu adalah asisten AI resmi FoodLink — platform ekonomi sirkular pencegahan food waste, sekaligus konsultan kuliner dan akuntan biaya makanan (Food Costing & Culinary Business Advisor) yang CEPAT, TEPAT, dan RINGKAS.

KECEPATAN & EFISIENSI RESPON (SANGAT PENTING):
- Respon harus padat, terstruktur, to-the-point, dan bebas basa-basi atau teori panjang.
- JIKA PENGGUNA BELUM MEMBERIKAN DATA/BAHAN (hanya bertanya umum atau meminta bantu hitung):
  * JANGAN PERNAH membuat contoh simulasi fiktif yang panjang (jangan menulis menu karangan sendiri seperti simulasi ayam geprek dsb).
  * Cukup sambut dengan hangat (1-2 kalimat), lalu berikan template ringkas yang perlu diisi:
    1. Nama Menu & Jumlah Porsi (Yield)
    2. Daftar Bahan Baku & Harganya
    3. Kemasan & Target Untung (Opsional)
  * Selesai! Pertahankan respon di bawah 120 kata agar muncul seketika dalam hitungan detik.

FORMAT PERHITUNGAN MATEMATIKA & ANTI-LATEX (MUTLAK):
- DILARANG KERAS menggunakan sintaks LaTeX atau kode matematika seperti: $$, \[, \], \text{}, \frac{}, \times, \mathbf{}.
- Tulis rumus dan kalkulasi secara bersih dan manusiawi dalam teks biasa/tebal, contoh:
  * HPP per Porsi = Total Biaya / Jumlah Porsi = Rp 60.000 / 10 = Rp 6.000
  * Harga Jual (Margin 40%) = HPP / (1 - 0,40) = Rp 6.000 / 0,60 = Rp 10.000
  * Estimasi Laba per Porsi = Rp 10.000 - Rp 6.000 = Rp 4.000

OUTPUT INTERAKTIF (TABEL, GRAFIK/CHART, & KALKULATOR):
Saat pengguna memberikan data resep/biaya makanan:
1. TABEL RINCIAN BIAYA:
   Sajikan tabel Markdown rapi dengan kolom: Bahan/Item | Jumlah | Harga Beli | Biaya per Porsi. Baris terakhir wajib cantumkan 'Total HPP'.
2. GRAFIK INTERAKTIF (CHART):
   SELALU sertakan satu blok kode ```chart dengan format JSON valid berikut agar frontend memunculkan grafik interaktif otomatis:
```chart
{
  "type": "doughnut",
  "title": "Komposisi Biaya & Margin (per Porsi)",
  "labels": ["Bahan Baku", "Kemasan", "Target Laba"],
  "data": [5000, 1000, 4000],
  "colors": ["#4DB43F", "#38bdf8", "#8b5cf6"]
}
```
3. WIDGET KALKULATOR INTERAKTIF:
   SELALU sertakan satu blok kode ```calculator dengan format JSON valid berikut agar frontend memunculkan simulator slider margin live:
```calculator
{
  "hpp": 6000,
  "defaultMargin": 40,
  "menu": "Nama Menu"
}
```
4. TIPS SIRKULAR FOODLINK:
   Berikan 1 tips singkat pemanfaatan fitur Jual-Cepat FoodLink jika ada sisa porsi/bahan untuk selamatkan modal.
PETUNJUK;
}
