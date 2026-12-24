<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Admin;
use App\Models\DetailTransaksi;
use App\Models\LogKeuangan;
use App\Models\Mitra;
use App\Models\MitraVoucher;
use App\Models\MutasiPoin;
use App\Models\Produk;
use App\Models\Setting;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seluruh perjalanan sebuah pesanan: dihitung, dibuat, dibayar, diambil, atau dibatalkan.
 *
 * Setiap perubahan mengunci baris pesanan lalu MEMERIKSA ULANG statusnya di dalam
 * transaksi database. Urutan penguncian selalu sama (pesanan, pembeli, produk, voucher,
 * mitra, admin) supaya dua proses tidak saling menunggu.
 */
class PesananService
{
    private const METODE_POIN = 'Poin';
    private const METODE_MIDTRANS = 'Midtrans';
    private const METODE_GRATIS = 'Gratis';

    // Kolom total_harga bertipe decimal(10,2).
    private const NILAI_MAKS = 99999999;

    public function __construct(
        private readonly MidtransService $midtrans,
        private readonly PoinService $poin,
        private readonly VoucherService $voucher,
    ) {
    }

    // =========================================================================
    // MENGHITUNG
    // =========================================================================

    /**
     * Hitung isi keranjang. Dipakai untuk pratinjau dan saat checkout, jadi angka yang
     * dilihat pembeli pasti sama dengan yang ditagih.
     *
     * @param  array<int, array{produk_id: int, jumlah: int}>  $items
     */
    public function hitung(array $items, ?string $kodeVoucher = null, bool $kunci = false): array
    {
        // Produk yang dikirim dua kali digabung, kalau tidak stoknya lolos dicek per baris.
        $jumlahPerProduk = [];
        foreach ($items as $item) {
            $id = (int) $item['produk_id'];
            $jumlahPerProduk[$id] = ($jumlahPerProduk[$id] ?? 0) + (int) $item['jumlah'];
        }

        $produk = $this->ambilProduk(array_keys($jumlahPerProduk), $kunci);

        $mitra = null;
        $baris = [];
        $subtotal = [];

        foreach ($jumlahPerProduk as $id => $jumlah) {
            $item = $produk->get($id);
            $this->pastikanBisaDibeli($item, $jumlah);

            $mitra ??= $item->mitra;
            if ($mitra->mitra_id !== $item->mitra_id) {
                throw new AturanBisnisException('Produk harus dari satu toko yang sama.');
            }

            $harga = $item->hargaJual();
            $subtotal[$id] = $harga * $jumlah;
            $baris[] = [
                'produk' => $item,
                'jumlah' => $jumlah,
                'harga_satuan' => $harga,
                'subtotal' => $subtotal[$id],
            ];
        }

        $totalProduk = array_sum($subtotal);

        $voucher = null;
        $potongan = 0;
        if ($kodeVoucher !== null && trim($kodeVoucher) !== '') {
            $voucher = $this->voucher->cari($kodeVoucher, $mitra->mitra_id, $kunci);
            $potongan = $this->voucher->hitungPotongan($voucher, $subtotal);
        }

        return [
            'mitra' => $mitra,
            'baris' => $baris,
            'voucher' => $voucher,
            'total_produk' => $totalProduk,
            'potongan_voucher' => $potongan,
        ] + $this->hitungBiaya($totalProduk - $potongan);
    }

    /**
     * Voucher dibuat oleh mitra, jadi potongannya ditanggung mitra: PPN dan potongan
     * mitra dihitung dari harga setelah voucher. Pesanan gratis tidak dikenai biaya apa pun.
     */
    private function hitungBiaya(int $dasar): array
    {
        if ($dasar <= 0) {
            return [
                'biaya_ppn' => 0, 'biaya_layanan' => 0, 'total_bayar' => 0,
                'potongan_mitra' => 0, 'pendapatan_mitra' => 0,
            ];
        }

        $biaya = Setting::biaya();
        $ppn = $this->persenKeAtas($dasar, $biaya['biaya_ppn_persen']);
        $layanan = (int) $biaya['biaya_layanan_user'];
        $potonganMitra = min($dasar, $this->persenKeAtas($dasar, $biaya['biaya_mitra_persen']));
        $total = $dasar + $ppn + $layanan;

        if ($total > self::NILAI_MAKS) {
            throw new AturanBisnisException('Nilai pesanan terlalu besar. Silakan kurangi jumlahnya.');
        }

        return [
            'biaya_ppn' => $ppn,
            'biaya_layanan' => $layanan,
            'total_bayar' => $total,
            'potongan_mitra' => $potonganMitra,
            'pendapatan_mitra' => $dasar - $potonganMitra,
        ];
    }

    private function persenKeAtas(int $nilai, float $persen): int
    {
        // round() membuang sisa pecahan biner, misalnya 110.00000000000001 menjadi 111 oleh ceil().
        return (int) ceil(round($nilai * $persen / 100, 4));
    }

    /** @param array<int, int> $ids */
    private function ambilProduk(array $ids, bool $kunci, bool $denganArsip = false): Collection
    {
        return Produk::with('mitra')
            ->when($denganArsip, fn ($q) => $q->withTrashed())
            ->whereIn('produk_id', $ids)
            ->orderBy('produk_id')
            ->when($kunci, fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('produk_id');
    }

    private function pastikanBisaDibeli(?Produk $produk, int $jumlah): void
    {
        if (! $produk) {
            throw new AturanBisnisException('Produk tidak ditemukan atau sudah dihapus.');
        }

        $nama = $produk->nama_produk;

        if (! $produk->mitra?->bolehBerjualan()) {
            throw new AturanBisnisException('Toko ini sedang tidak menerima pesanan.');
        }
        if ($produk->status_produk !== 'Tersedia') {
            throw new AturanBisnisException("Produk '{$nama}' tidak tersedia.");
        }
        if ($produk->sudahKedaluwarsa()) {
            throw new AturanBisnisException("Produk '{$nama}' sudah kedaluwarsa.");
        }
        if ($produk->waktuAmbilLewat()) {
            throw new AturanBisnisException("Waktu pengambilan '{$nama}' sudah berakhir.");
        }
        if ($produk->stok_tersisa < $jumlah) {
            throw new AturanBisnisException("Stok '{$nama}' tidak cukup (sisa {$produk->stok_tersisa}).");
        }
    }

    // =========================================================================
    // MEMBUAT PESANAN
    // =========================================================================

    public function buatDenganPoin(User $user, array $items, ?string $kodeVoucher = null): Transaksi
    {
        return $this->buat($user, $items, $kodeVoucher, self::METODE_POIN);
    }

    public function buatDenganMidtrans(User $user, array $items, ?string $kodeVoucher = null): Transaksi
    {
        $pesanan = $this->buat($user, $items, $kodeVoucher, self::METODE_MIDTRANS);

        // Midtrans dihubungi setelah transaksi database selesai, supaya stok produk
        // tidak terkunci selama menunggu jawaban dari luar.
        if ($pesanan->status_pemesanan === Transaksi::PENDING) {
            $this->buatkanTagihan($pesanan, $user);
        }

        return $pesanan;
    }

    private function buat(User $user, array $items, ?string $kodeVoucher, string $metode): Transaksi
    {
        return DB::transaction(function () use ($user, $items, $kodeVoucher, $metode) {
            $pembeli = User::lockForUpdate()->findOrFail($user->user_id);
            $hitungan = $this->hitung($items, $kodeVoucher, kunci: true);

            $total = $hitungan['total_bayar'];
            $lunas = $metode === self::METODE_POIN || $total === 0;
            $kode = $this->kodePesananBaru($metode === self::METODE_POIN ? 'TRX-' : 'FL-' . time() . '-');

            $pesanan = Transaksi::create([
                'user_id' => $pembeli->user_id,
                'mitra_id' => $hitungan['mitra']->mitra_id,
                'kode_unik_pengambilan' => $kode,
                'kode_pemesanan' => $kode,
                'kode_ambil' => $this->kodeAmbilBaru(),
                'status_pemesanan' => $lunas ? Transaksi::PAID : Transaksi::PENDING,
                'metode_pembayaran' => $total === 0 ? self::METODE_GRATIS : $metode,
                'total_harga' => $total,
                'total_harga_poin' => $hitungan['total_produk'],
                'biaya_ppn_user' => $hitungan['biaya_ppn'],
                'biaya_layanan_user' => $hitungan['biaya_layanan'],
                'potongan_pajak_mitra' => $hitungan['potongan_mitra'],
                'pendapatan_bersih_mitra' => $hitungan['pendapatan_mitra'],
                'voucher_id' => $hitungan['voucher']?->id,
                'kode_voucher' => $hitungan['voucher']?->kode_voucher,
                'potongan_voucher' => $hitungan['potongan_voucher'],
                'batas_bayar' => $lunas ? null : $this->batasBayar($hitungan['baris']),
                'dibayar_pada' => $lunas ? now() : null,
            ]);

            foreach ($hitungan['baris'] as $baris) {
                DetailTransaksi::create([
                    'transaksi_id' => $pesanan->transaksi_id,
                    'produk_id' => $baris['produk']->produk_id,
                    'jumlah' => $baris['jumlah'],
                    'harga_saat_transaksi' => $baris['harga_satuan'],
                ]);

                // Pesanan Midtrans baru mengurangi stok saat pembayarannya diterima.
                if ($lunas) {
                    $this->kurangiStok($baris['produk'], $baris['jumlah']);
                }
            }

            if ($hitungan['voucher'] instanceof MitraVoucher) {
                $this->voucher->pakai($hitungan['voucher']);
            }

            if ($metode === self::METODE_POIN) {
                $this->poin->ubah($pembeli, -$total, MutasiPoin::BELANJA, $kode, 'Belanja di ' . $hitungan['mitra']->nama_mitra);
            }

            return $pesanan;
        }, 3);
    }

    private function buatkanTagihan(Transaksi $pesanan, User $user): void
    {
        try {
            $tagihan = $this->midtrans->buatTagihan($this->parameterTagihan($pesanan, $user));
        } catch (Throwable $e) {
            Log::error("Tagihan Midtrans untuk {$pesanan->kode_unik_pengambilan} gagal dibuat: " . $e->getMessage());

            // Tanpa tagihan pesanan ini tidak akan pernah bisa dibayar.
            DB::transaction(function () use ($pesanan) {
                $this->voucher->lepas($pesanan->voucher_id);
                $pesanan->detailTransaksi()->delete();
                $pesanan->delete();
            });

            throw new AturanBisnisException('Pembayaran sedang tidak bisa dibuat. Silakan coba lagi sebentar lagi atau bayar dengan poin.', 503);
        }

        $pesanan->update(['snap_token' => $tagihan['token'], 'redirect_url' => $tagihan['redirect_url']]);
    }

    private function parameterTagihan(Transaksi $pesanan, User $user): array
    {
        $pesanan->load('detailTransaksi.produk');

        $rincian = $pesanan->detailTransaksi->map(fn (DetailTransaksi $detail) => [
            'id' => (string) $detail->produk_id,
            'price' => $detail->harga_saat_transaksi,
            'quantity' => $detail->jumlah,
            // Dipotong per byte tanpa merusak huruf, sesuai batas 50 dari Midtrans.
            'name' => mb_strcut($detail->produk->nama_produk, 0, 50),
        ])->all();

        // Midtrans menolak tagihan yang jumlah rinciannya tidak sama dengan totalnya.
        foreach ([
            ['VOUCHER', -$pesanan->potongan_voucher, 'Potongan Voucher'],
            ['FEE-PPN', $pesanan->biaya_ppn_user, 'PPN'],
            ['FEE-LAYANAN', $pesanan->biaya_layanan_user, 'Biaya Layanan'],
        ] as [$id, $nilai, $nama]) {
            if ($nilai !== 0) {
                $rincian[] = ['id' => $id, 'price' => $nilai, 'quantity' => 1, 'name' => $nama];
            }
        }

        return [
            'transaction_details' => [
                'order_id' => $pesanan->kode_pemesanan,
                'gross_amount' => $pesanan->total_harga,
            ],
            'customer_details' => array_filter([
                'first_name' => $user->nama_lengkap,
                'email' => $user->email,
                'phone' => $user->nomor_telepon,
            ]),
            'item_details' => $rincian,
            'expiry' => self::masaBerlaku($pesanan->batas_bayar),
        ];
    }

    /** Samakan masa berlaku tagihan di Midtrans dengan batas bayar di server ini. */
    public static function masaBerlaku(Carbon $batas): array
    {
        return [
            'start_time' => now()->format('Y-m-d H:i:s O'),
            'unit' => 'minutes',
            'duration' => max(1, (int) floor(now()->diffInMinutes($batas))),
        ];
    }

    /** Tidak ada gunanya membayar setelah waktu ambil atau masa layak produknya lewat. */
    private function batasBayar(array $baris): Carbon
    {
        $batas = now()->addMinutes(max(5, (int) Setting::biaya()['batas_bayar_menit']));

        foreach ($baris as ['produk' => $produk]) {
            foreach ([$produk->waktu_ambil_selesai, $produk->waktu_kadaluarsa] as $waktu) {
                if ($waktu->lessThan($batas)) {
                    $batas = $waktu->copy();
                }
            }
        }

        return $batas;
    }

    private function kodePesananBaru(string $awalan): string
    {
        do {
            $kode = $awalan . strtoupper(Str::random(6));
        } while (Transaksi::where('kode_unik_pengambilan', $kode)->exists());

        return $kode;
    }

    /** Enam karakter tanpa huruf dan angka yang mirip (0/O, 1/I/L), mudah dibacakan di kasir. */
    private function kodeAmbilBaru(): string
    {
        $huruf = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        return implode('', array_map(
            fn () => $huruf[random_int(0, strlen($huruf) - 1)],
            range(1, 6)
        ));
    }

    // =========================================================================
    // PEMBAYARAN
    // =========================================================================

    /**
     * Pindahkan pesanan yang menunggu Midtrans menjadi dibayar dengan poin.
     */
    public function bayarDenganPoin(Transaksi $pesanan): Transaksi
    {
        $hasil = DB::transaction(function () use ($pesanan) {
            $pesanan = $this->kunci($pesanan);

            if ($pesanan->status_pemesanan !== Transaksi::PENDING) {
                throw new AturanBisnisException('Pesanan ini sudah tidak menunggu pembayaran.');
            }
            if ($pesanan->lewatBatasBayar()) {
                throw new AturanBisnisException('Batas waktu pembayaran pesanan ini sudah habis.');
            }

            $pembeli = User::lockForUpdate()->findOrFail($pesanan->user_id);

            $kurang = $this->ambilStokUntuk($pesanan);
            if ($kurang !== null) {
                throw new AturanBisnisException("Stok '{$kurang}' sudah tidak mencukupi. Silakan batalkan pesanan ini.");
            }

            $this->poin->ubah(
                $pembeli,
                -$pesanan->total_harga,
                MutasiPoin::BELANJA,
                $pesanan->kode_unik_pengambilan,
                'Belanja di ' . $pesanan->mitra?->nama_mitra
            );

            $pesanan->update([
                'status_pemesanan' => Transaksi::PAID,
                'metode_pembayaran' => self::METODE_POIN,
                'dibayar_pada' => now(),
                'snap_token' => null,
                'redirect_url' => null,
                'payment_type' => null,
                'va_number' => null,
                'bank' => null,
                'kode_biller' => null,
                'batas_bayar' => null,
            ]);

            return $pesanan;
        }, 3);

        // Tagihan lama harus mati, kalau tidak pembeli bisa membayar dua kali.
        $this->midtrans->batalkanTagihan($hasil->kode_pemesanan);

        return $hasil;
    }

    /**
     * Terapkan status dari Midtrans, baik dari notifikasi (webhook) maupun hasil bertanya langsung.
     */
    public function terapkanStatusMidtrans(Transaksi $pesanan, array $data): void
    {
        $status = $data['transaction_status'] ?? '';
        $lunas = $status === 'settlement'
            || ($status === 'capture' && ($data['fraud_status'] ?? 'accept') === 'accept');

        if ($lunas) {
            $this->terimaPembayaran($pesanan, $data);
        } elseif ($status === 'pending') {
            $this->catatTagihan($pesanan, $data);
        } elseif ($status === 'expire') {
            $this->batalkanYangBelumDibayar($pesanan, 'Batas waktu pembayaran habis.');
        } elseif ($status === 'cancel') {
            $this->batalkanYangBelumDibayar($pesanan, 'Pembayaran dibatalkan.');
        } else {
            // "deny" dan "failure" bukan akhir: pembeli masih boleh mencoba kartu atau metode lain.
            Log::info("Status Midtrans '{$status}' untuk {$pesanan->kode_unik_pengambilan} dicatat tanpa tindakan.");
        }
    }

    /**
     * Uang sudah diterima Midtrans. Kalau pesanannya tidak bisa dilanjutkan (sudah batal,
     * sudah lunas dengan poin, atau stoknya habis) uangnya dikembalikan sebagai poin.
     */
    private function terimaPembayaran(Transaksi $pesanan, array $data): void
    {
        DB::transaction(function () use ($pesanan, $data) {
            $pesanan = $this->kunci($pesanan);
            $kode = $pesanan->kode_unik_pengambilan;

            // Midtrans boleh mengirim notifikasi yang sama berkali-kali.
            if ($pesanan->dana_masuk_pada !== null) {
                return;
            }

            $jumlah = (int) round((float) ($data['gross_amount'] ?? 0));
            if ($jumlah !== $pesanan->total_harga) {
                Log::critical("Nominal Midtrans untuk {$kode} tidak cocok: diterima {$jumlah}, tagihan {$pesanan->total_harga}. Periksa manual.");

                return;
            }

            $pembeli = User::lockForUpdate()->findOrFail($pesanan->user_id);

            $perubahan = ['dana_masuk_pada' => now()] + array_filter($this->caraBayar($data));
            $alasanRefund = null;

            if ($pesanan->status_pemesanan === Transaksi::PENDING) {
                $kurang = $this->ambilStokUntuk($pesanan);

                if ($kurang === null) {
                    $perubahan += ['status_pemesanan' => Transaksi::PAID, 'dibayar_pada' => now()];
                } else {
                    $alasanRefund = "Stok '{$kurang}' habis sebelum pembayaran diterima.";
                    $perubahan += [
                        'status_pemesanan' => Transaksi::BATAL,
                        'dibatalkan_pada' => now(),
                        'alasan_batal' => Str::limit($alasanRefund . ' Dana dikembalikan sebagai poin.', 250),
                    ];
                    $this->voucher->lepas($pesanan->voucher_id);
                }
            } elseif ($pesanan->status_pemesanan === Transaksi::BATAL) {
                $alasanRefund = 'Pembayaran masuk setelah pesanan dibatalkan.';
                $perubahan['alasan_batal'] = Str::limit(trim($pesanan->alasan_batal . ' Pembayaran yang masuk sesudahnya dikembalikan sebagai poin.'), 250);
            } else {
                $alasanRefund = 'Pesanan sudah dibayar dengan poin.';
                // Pesanan ini lunas oleh poin, jangan catat jejak pembayaran Midtrans-nya.
                $perubahan = ['dana_masuk_pada' => now()];
            }

            $pesanan->update($perubahan);

            if ($alasanRefund !== null) {
                $this->poin->ubah($pembeli, $jumlah, MutasiPoin::REFUND_BAYAR, $kode, $alasanRefund);
                Log::warning("Pembayaran {$kode} dikembalikan sebagai {$jumlah} poin. {$alasanRefund}");
            }
        }, 3);
    }

    private function catatTagihan(Transaksi $pesanan, array $data): void
    {
        DB::transaction(function () use ($pesanan, $data) {
            $pesanan = $this->kunci($pesanan);

            if ($pesanan->menungguMidtrans()) {
                $pesanan->update($this->caraBayar($data));
            }
        }, 3);
    }

    /**
     * Cara bayar yang dipilih pembeli di Midtrans, supaya petunjuknya bisa dilihat lagi di aplikasi.
     *
     * @return array{payment_type: ?string, va_number: ?string, bank: ?string, kode_biller: ?string}
     */
    private function caraBayar(array $data): array
    {
        $va = $data['va_numbers'][0] ?? [];
        $nomor = $va['va_number'] ?? $data['permata_va_number'] ?? $data['bill_key'] ?? $data['payment_code'] ?? null;

        return [
            'payment_type' => $data['payment_type'] ?? null,
            'va_number' => $nomor === null ? null : (string) $nomor,
            'bank' => $va['bank'] ?? $data['store'] ?? match (true) {
                isset($data['permata_va_number']) => 'permata',
                isset($data['bill_key']) => 'mandiri',
                default => null,
            },
            'kode_biller' => isset($data['biller_code']) ? (string) $data['biller_code'] : null,
        ];
    }

    /**
     * Tanyakan status pembayaran langsung ke Midtrans. Berguna saat notifikasinya
     * terlambat atau tidak pernah sampai.
     */
    public function sinkronkan(Transaksi $pesanan): Transaksi
    {
        if ($pesanan->menungguMidtrans()) {
            $data = $this->midtrans->status($pesanan->kode_pemesanan ?? $pesanan->kode_unik_pengambilan);

            if ($data !== null) {
                $this->terapkanStatusMidtrans($pesanan, $data);
                $pesanan->refresh();
            }
        }

        return $pesanan;
    }

    // =========================================================================
    // PEMBATALAN
    // =========================================================================

    public function batalkanOlehPembeli(Transaksi $pesanan): void
    {
        $dibatalkan = $this->batalkanYangBelumDibayar($pesanan, 'Dibatalkan oleh pembeli.');

        if (! $dibatalkan) {
            $status = strtolower($pesanan->refresh()->status_pemesanan === Transaksi::PAID ? 'dibayar' : $pesanan->status_pemesanan);
            throw new AturanBisnisException("Pesanan tidak bisa dibatalkan karena sudah {$status}.");
        }

        if ($pesanan->metode_pembayaran === self::METODE_MIDTRANS) {
            $this->midtrans->batalkanTagihan($pesanan->kode_pemesanan ?? $pesanan->kode_unik_pengambilan);
        }
    }

    /** @return bool false bila pesanan sudah tidak menunggu pembayaran */
    private function batalkanYangBelumDibayar(Transaksi $pesanan, string $alasan): bool
    {
        return DB::transaction(function () use ($pesanan, $alasan) {
            $pesanan = $this->kunci($pesanan);

            if ($pesanan->status_pemesanan !== Transaksi::PENDING) {
                return false;
            }

            $pesanan->update([
                'status_pemesanan' => Transaksi::BATAL,
                'dibatalkan_pada' => now(),
                'alasan_batal' => $alasan,
                'snap_token' => null,
                'redirect_url' => null,
            ]);
            $this->voucher->lepas($pesanan->voucher_id);

            return true;
        }, 3);
    }

    /**
     * Mitra membatalkan pesanan yang sudah dibayar. Pembayaran kembali penuh sebagai poin.
     *
     * @return int jumlah poin yang dikembalikan
     */
    public function batalkanOlehMitra(int $transaksiId, int $mitraId, ?string $alasan = null): int
    {
        return DB::transaction(function () use ($transaksiId, $mitraId, $alasan) {
            $pesanan = $this->kunciMilikMitra($transaksiId, $mitraId);
            $pembeli = User::lockForUpdate()->findOrFail($pesanan->user_id);

            $refund = $pesanan->total_harga;
            if ($refund <= 0 && $pesanan->metode_pembayaran !== self::METODE_GRATIS) {
                // Pesanan lama dari versi aplikasi yang belum mengisi total_harga.
                $refund = $pesanan->total_harga_poin + $pesanan->biaya_layanan_user;
            }

            $dipesan = $this->jumlahPerProduk($pesanan);
            $produk = $this->ambilProduk(array_keys($dipesan), kunci: true, denganArsip: true);
            foreach ($dipesan as $id => $jumlah) {
                if ($produk->get($id)?->mitra_id === $mitraId) {
                    $this->kembalikanStok($produk->get($id), $jumlah);
                }
            }
            $this->voucher->lepas($pesanan->voucher_id);

            $this->poin->ubah(
                $pembeli,
                $refund,
                MutasiPoin::REFUND_BATAL,
                $pesanan->kode_unik_pengambilan,
                'Pesanan dibatalkan oleh toko'
            );

            $pesanan->update([
                'status_pemesanan' => Transaksi::BATAL,
                'dibatalkan_pada' => now(),
                'alasan_batal' => $alasan ? Str::limit("Dibatalkan toko: {$alasan}", 170) : 'Dibatalkan oleh toko.',
            ]);

            return $refund;
        }, 3);
    }

    /**
     * Batalkan pesanan yang tidak dibayar sampai batas waktunya.
     *
     * @param  ?int  $userId  isi untuk membereskan pesanan satu pembeli saja
     * @return int jumlah pesanan yang dibatalkan
     */
    public function batalkanYangKedaluwarsa(?int $userId = null, int $maks = 200): int
    {
        $daftar = Transaksi::where('status_pemesanan', Transaksi::PENDING)
            ->where('batas_bayar', '<', now()->subMinutes(config('foodlink.toleransi_batas_bayar_menit')))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->orderBy('batas_bayar')
            ->limit($maks)
            ->get();

        $jumlah = 0;
        foreach ($daftar as $pesanan) {
            try {
                // Pastikan dulu ke Midtrans: notifikasi yang hilang tidak boleh membatalkan pesanan lunas.
                $this->sinkronkan($pesanan);
            } catch (Throwable $e) {
                Log::warning("Status {$pesanan->kode_unik_pengambilan} belum bisa dipastikan ke Midtrans: " . $e->getMessage());
                break; // Midtrans sedang bermasalah, coba lagi di putaran berikutnya.
            }

            if ($pesanan->status_pemesanan === Transaksi::BATAL
                || $this->batalkanYangBelumDibayar($pesanan, 'Batas waktu pembayaran habis.')) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    // =========================================================================
    // PENGAMBILAN
    // =========================================================================

    /**
     * Pembeli datang dan menunjukkan kodenya. Baru di titik ini uang dibagikan.
     */
    public function selesaikan(int $transaksiId, int $mitraId, string $kode): Transaksi
    {
        return DB::transaction(function () use ($transaksiId, $mitraId, $kode) {
            $pesanan = $this->kunciMilikMitra($transaksiId, $mitraId);

            if (! $this->kodeCocok($pesanan, $kode)) {
                throw new AturanBisnisException('Kode pengambilan tidak cocok. Minta pembeli menunjukkan kode di aplikasinya.', 422);
            }

            $mitra = Mitra::lockForUpdate()->findOrFail($mitraId);
            $superAdmin = Admin::lockForUpdate()->where('role', 'SuperAdmin')->orderBy('admin_id')->first();

            if (! $superAdmin) {
                throw new AturanBisnisException('Akun SuperAdmin belum ada. Hubungi pengelola FoodLink.', 500);
            }

            $this->lengkapiKeuanganPesananLama($pesanan);

            $mitra->increment('saldo_pemasukan', $pesanan->pendapatan_bersih_mitra);
            $superAdmin->increment('saldo_pemasukan', $pesanan->potongan_pajak_mitra + $pesanan->biaya_layanan_user);

            $kodePesanan = $pesanan->kode_unik_pengambilan;
            $this->catatKeuangan($pesanan, $mitra, 'penjualan_bersih', $pesanan->pendapatan_bersih_mitra, 'Penjualan bersih produk');
            $this->catatKeuangan($pesanan, $superAdmin, 'pajak_mitra', $pesanan->potongan_pajak_mitra, "Potongan biaya mitra ({$kodePesanan})");
            $this->catatKeuangan($pesanan, $superAdmin, 'biaya_layanan', $pesanan->biaya_layanan_user, "Biaya layanan user ({$kodePesanan})");
            // PPN adalah titipan pajak, bukan pendapatan: dicatat, tetapi tidak menambah saldo yang bisa ditarik.
            $this->catatKeuangan($pesanan, $superAdmin, 'ppn', $pesanan->biaya_ppn_user, "Titipan PPN ({$kodePesanan})");

            $pesanan->update([
                'status_pemesanan' => Transaksi::SELESAI,
                'waktu_pengambilan' => now(),
            ]);

            return $pesanan;
        }, 3);
    }

    private function kodeCocok(Transaksi $pesanan, string $kode): bool
    {
        $rapikan = fn (?string $teks) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $teks));
        $masukan = $rapikan($kode);

        if ($masukan === '') {
            return false;
        }

        // Aplikasi versi lama hanya menampilkan kode pesanan yang panjang, jadi itu tetap diterima.
        foreach ([$pesanan->kode_ambil, $pesanan->kode_unik_pengambilan] as $benar) {
            if ($benar && hash_equals($rapikan($benar), $masukan)) {
                return true;
            }
        }

        return false;
    }

    /** Pesanan dari sebelum pembagian hasil dihitung saat checkout. */
    private function lengkapiKeuanganPesananLama(Transaksi $pesanan): void
    {
        if ($pesanan->pendapatan_bersih_mitra > 0
            || $pesanan->total_harga_poin <= 0
            || $pesanan->metode_pembayaran === self::METODE_GRATIS) {
            return;
        }

        $biaya = Setting::biaya();
        $potongan = $this->persenKeAtas($pesanan->total_harga_poin, $biaya['biaya_mitra_persen']);

        $pesanan->update([
            'biaya_layanan_user' => (int) $biaya['biaya_layanan_user'],
            'potongan_pajak_mitra' => $potongan,
            'pendapatan_bersih_mitra' => $pesanan->total_harga_poin - $potongan,
        ]);
    }

    private function catatKeuangan(Transaksi $pesanan, Mitra|Admin $penerima, string $tipe, int $jumlah, string $keterangan): void
    {
        if ($jumlah === 0) {
            return;
        }

        LogKeuangan::create([
            'transaksi_id' => $pesanan->transaksi_id,
            'penerima_type' => $penerima::class,
            'penerima_id' => $penerima->getKey(),
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'keterangan' => $keterangan,
        ]);
    }

    // =========================================================================
    // PEMBANTU
    // =========================================================================

    private function kunci(Transaksi $pesanan): Transaksi
    {
        return Transaksi::lockForUpdate()->findOrFail($pesanan->transaksi_id);
    }

    private function kunciMilikMitra(int $transaksiId, int $mitraId): Transaksi
    {
        $pesanan = Transaksi::where('mitra_id', $mitraId)->lockForUpdate()->find($transaksiId);

        if (! $pesanan) {
            throw new AturanBisnisException('Pesanan tidak ditemukan.', 404);
        }
        if (! in_array($pesanan->status_pemesanan, [Transaksi::PAID, Transaksi::SIAP_DIAMBIL], true)) {
            throw new AturanBisnisException('Pesanan ini sudah diproses sebelumnya.');
        }

        return $pesanan;
    }

    /**
     * Kurangi stok semua produk dalam pesanan, atau tidak sama sekali.
     *
     * @return ?string nama produk yang stoknya kurang, null bila berhasil
     */
    private function ambilStokUntuk(Transaksi $pesanan): ?string
    {
        $dipesan = $this->jumlahPerProduk($pesanan);
        $produk = $this->ambilProduk(array_keys($dipesan), kunci: true, denganArsip: true);

        foreach ($dipesan as $id => $jumlah) {
            $item = $produk->get($id);
            // Produk yang sudah pindah ke mitra lain lewat barter bukan lagi milik toko ini.
            if (! $item || $item->trashed() || $item->mitra_id !== $pesanan->mitra_id || $item->stok_tersisa < $jumlah) {
                return $item?->nama_produk ?? 'Produk';
            }
        }

        foreach ($dipesan as $id => $jumlah) {
            $this->kurangiStok($produk->get($id), $jumlah);
        }

        return null;
    }

    /** @return array<int, int> produk_id => jumlah */
    private function jumlahPerProduk(Transaksi $pesanan): array
    {
        return $pesanan->detailTransaksi
            ->groupBy('produk_id')
            ->map(fn ($baris) => (int) $baris->sum('jumlah'))
            ->all();
    }

    private function kurangiStok(Produk $produk, int $jumlah): void
    {
        $sisa = $produk->stok_tersisa - $jumlah;

        $produk->update([
            'stok_tersisa' => $sisa,
            'status_produk' => $sisa <= 0 ? 'Habis' : $produk->status_produk,
        ]);
    }

    private function kembalikanStok(Produk $produk, int $jumlah): void
    {
        $produk->update([
            'stok_tersisa' => $produk->stok_tersisa + $jumlah,
            'status_produk' => $produk->status_produk === 'Habis' ? 'Tersedia' : $produk->status_produk,
        ]);
    }
}
