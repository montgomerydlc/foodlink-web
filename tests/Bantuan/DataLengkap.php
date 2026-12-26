<?php

namespace Tests\Bantuan;

use App\Models\Admin;
use App\Models\AlasanBlokirOption;
use App\Models\AnggotaTim;
use App\Models\AuditLog;
use App\Models\Barter;
use App\Models\Laporan;
use App\Models\Mitra;
use App\Models\MitraVoucher;
use App\Models\PenarikanDana;
use App\Models\PenyanggahanMitra;
use App\Models\Produk;
use App\Models\Setting;
use App\Models\Siaran;
use App\Models\Slider;
use App\Models\Transaksi;
use App\Models\Ulasan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi setiap tabel yang ditampilkan panel, termasuk keadaan yang jarang terjadi.
 * Semua teks bebas berisi $penanda supaya terlihat bila ada halaman yang lupa meng-escape.
 */
trait DataLengkap
{
    use BuatPesanan;

    protected string $penanda = '<b id=bocor>\'"</b>';

    protected Admin $superAdmin;
    protected Mitra $mitra;

    /** @var array<string, mixed> nilai untuk setiap parameter rute */
    protected array $parameter = [];

    protected function isiData(): void
    {
        $p = $this->penanda;
        Setting::lengkapiBiaya();

        $this->superAdmin = Admin::factory()->superAdmin()->create(['nama_lengkap' => "Bos {$p}", 'saldo_pemasukan' => 100000]);
        $adminLain = Admin::factory()->create(['nama_lengkap' => "Admin {$p}"]);
        $alasan = AlasanBlokirOption::create(['alasan_text' => "Alasan {$p}"]);
        $this->mitra = Mitra::factory()->create(['nama_mitra' => "Toko {$p}", 'alamat' => "Jalan {$p}", 'deskripsi' => "Info {$p}", 'saldo_pemasukan' => 500000]);
        $this->mitra->kategoriUsaha->update(['nama_kategori' => "Usaha {$p}"]);
        $mitraLain = Mitra::factory()->create(['nama_mitra' => "Tetangga {$p}"]);
        Mitra::factory()->menunggu()->create(['nama_mitra' => "Baru {$p}"]);
        Mitra::factory()->ditolak()->create();
        $diblokir = Mitra::factory()->diblokir()->create(['alasan_blokir_option_id' => $alasan->alasan_id]);

        $produk = Produk::factory()->stok(100)->create(['mitra_id' => $this->mitra->mitra_id, 'nama_produk' => "Roti {$p}", 'deskripsi' => "Isi {$p}", 'foto_produk' => 'produk/roti.jpg']);
        Produk::factory()->kedaluwarsa()->create(['mitra_id' => $this->mitra->mitra_id]);
        Produk::factory()->donasi()->create(['mitra_id' => $this->mitra->mitra_id]);
        $produkLain = Produk::factory()->stok(50)->create(['mitra_id' => $mitraLain->mitra_id, 'nama_produk' => "Kue {$p}"]);

        $user = User::factory()->poin(1000000)->create(['nama_lengkap' => "Budi {$p}"]);
        User::factory()->diblokir()->create(['alasan_blokir' => "Spam {$p}"]);
        User::factory()->create(['nomor_telepon' => null, 'jenis_kelamin' => null]);

        $voucher = MitraVoucher::factory()->create(['mitra_id' => $this->mitra->mitra_id, 'nama_voucher' => "Hemat {$p}"]);
        MitraVoucher::factory()->persen(10)->create(['mitra_id' => $this->mitra->mitra_id, 'alokasi' => 'menu_tertentu', 'produk_id' => $produk->produk_id]);

        $this->pesananMidtrans($produk, $user, voucher: $voucher->kode_voucher);
        $lunas = $this->pesananPoin($produk, $user);
        $batal = $this->pesananPoin($produk, $user);
        $this->layanan()->batalkanOlehMitra($batal->transaksi_id, $this->mitra->mitra_id, "Rusak {$p}");
        $selesai = $this->pesananPoin($produk, $user);
        $this->layanan()->selesaikan($selesai->transaksi_id, $this->mitra->mitra_id, $selesai->kode_ambil);
        Ulasan::create(['transaksi_id' => $selesai->transaksi_id, 'user_id' => $user->user_id, 'mitra_id' => $this->mitra->mitra_id, 'rating' => 4, 'komentar' => "Enak {$p}"]);
        // Pesanan lama yang produknya sudah dihapus permanen dan pembelinya sudah tidak ada.
        Transaksi::whereKey($batal->transaksi_id)->update(['alasan_batal' => null, 'dibatalkan_pada' => null]);

        $barter = null;
        foreach (Barter::STATUS as $status) {
            $barter = Barter::create([
                'tipe_barter' => 'Mitra-Mitra', 'pengaju_mitra_id' => $mitraLain->mitra_id, 'penerima_mitra_id' => $this->mitra->mitra_id,
                'produk_diminta_id' => $produk->produk_id, 'status_barter' => $status, 'produk_ditawarkan_id' => $produkLain->produk_id, 'jumlah_ditawarkan' => 2,
            ]);
        }
        Barter::create([
            'tipe_barter' => 'Mitra-Mitra', 'pengaju_mitra_id' => $this->mitra->mitra_id, 'penerima_mitra_id' => $mitraLain->mitra_id,
            'produk_diminta_id' => $produkLain->produk_id, 'status_barter' => 'Diajukan', 'nama_barang_manual' => "Tepung {$p}",
            'deskripsi_barang_manual' => "Sak {$p}", 'foto_barang_manual' => 'barter/a.jpg', 'bukti_struk' => 'barter/b.pdf', 'jumlah_ditawarkan' => 1,
        ]);
        $barterUser = Barter::create([
            'tipe_barter' => 'User-Mitra', 'pengaju_user_id' => $user->user_id, 'penerima_mitra_id' => $this->mitra->mitra_id,
            'produk_diminta_id' => $produk->produk_id, 'status_barter' => 'Diajukan', 'nama_barang_manual' => "Beras {$p}", 'jumlah_ditawarkan' => 1,
        ]);

        $sanggahan = PenyanggahanMitra::create(['mitra_id' => $diblokir->mitra_id, 'alasan_sanggah' => "Keberatan {$p}", 'status' => 'Pending', 'bukti_files' => ['sanggahan_bukti/lama.jpg']]);
        PenyanggahanMitra::create(['mitra_id' => $diblokir->mitra_id, 'alasan_sanggah' => 'Lama', 'status' => 'Ditolak', 'catatan_admin' => "Catatan {$p}", 'bukti_files' => []]);

        $rekening = $this->mitra->rekeningBanks()->create(['nama_bank' => "BCA {$p}", 'nomor_rekening' => '123', 'nama_pemilik' => "Budi {$p}"]);
        $rekeningAdmin = $this->superAdmin->rekeningBanks()->create(['nama_bank' => "BNI {$p}", 'nomor_rekening' => '456', 'nama_pemilik' => "FL {$p}"]);
        foreach (['Pending', 'Selesai', 'Ditolak'] as $status) {
            PenarikanDana::create([
                'penarikanable_id' => $this->mitra->mitra_id, 'penarikanable_type' => Mitra::class, 'rekening_bank_id' => $rekening->rekening_id,
                'jumlah' => 50000, 'status' => $status, 'catatan_admin' => "Catatan {$p}", 'potongan_pajak' => 1250,
            ]);
        }

        $tim = AnggotaTim::create(['nama' => "Tim {$p}", 'jabatan' => "Ketua {$p}", 'foto_url' => null]);
        AuditLog::create(['user_type' => 'User', 'user_name' => "Budi {$p}", 'action' => "Aksi {$p}", 'method' => 'POST', 'route_url' => "http://x/{$p}", 'payload' => ['nama' => $p], 'ip_address' => '1.1.1.1']);
        DB::table('mitra_notifikasi')->insert(['mitra_id' => $this->mitra->mitra_id, 'judul' => "Judul {$p}", 'pesan' => "Pesan {$p}", 'is_read' => false, 'created_at' => now(), 'updated_at' => now()]);

        $slider = $siaran = $laporan = null;
        foreach ([Slider::DITOLAK, Slider::DISETUJUI, Slider::MENUNGGU] as $status) {
            $keputusan = ['status' => $status, 'catatan_admin' => "Catatan {$p}", 'diputuskan_pada' => now()];
            $slider = Slider::create($keputusan + ['mitra_id' => $this->mitra->mitra_id, 'judul' => "Slider {$p}", 'deskripsi' => "Isi {$p}", 'gambar' => 'slider/a.jpg']);
            $siaran = Siaran::create($keputusan + ['mitra_id' => $this->mitra->mitra_id, 'judul' => "Siaran {$p}", 'isi' => "Isi {$p}", 'terbit_pada' => $status === Siaran::DISETUJUI ? now() : null]);
        }
        Slider::create(['judul' => "Resmi {$p}", 'deskripsi' => "Isi {$p}", 'gambar' => 'slider/b.jpg', 'status' => Slider::DISETUJUI, 'aktif' => false]);
        Siaran::create(['admin_id' => $adminLain->admin_id, 'judul' => "Resmi {$p}", 'isi' => "Isi {$p}", 'status' => Siaran::DISETUJUI, 'terbit_pada' => now()]);
        foreach (Laporan::STATUS as $status) {
            foreach ([null, $produk, $produkLain] as $sasaran) {
                $laporan = Laporan::create([
                    'user_id' => $user->user_id, 'mitra_id' => $sasaran->mitra_id ?? $diblokir->mitra_id, 'produk_id' => $sasaran?->produk_id, 'nama_produk' => $sasaran?->nama_produk,
                    'alasan' => 'lainnya', 'keterangan' => "Keluhan {$p}", 'status' => $status, 'catatan_admin' => "Catatan {$p}", 'admin_id' => $adminLain->admin_id, 'diputuskan_pada' => now(),
                ]);
            }
        }

        $this->parameter = [
            'slider' => $slider->slider_id, 'siaran' => $siaran->siaran_id, 'laporan' => $laporan->laporan_id,
            'admin' => $adminLain->admin_id, 'alasan_blokir' => $alasan->alasan_id, 'anggota_tim' => $tim->id,
            'kategori_usaha' => $this->mitra->kategori_usaha_id, 'mitra' => $diblokir->mitra_id, 'user' => $user->user_id,
            'sanggahan' => $sanggahan->sanggahan_id, 'urutan' => 0, 'produk' => $produk->produk_id, 'voucher' => $voucher->id,
            'produkLain' => $produkLain->produk_id, 'rekeningMitra' => $rekening->rekening_id, 'rekeningAdmin' => $rekeningAdmin->rekening_id,
            'barter' => $barter->barter_id, 'barterUser' => $barterUser->barter_id, 'pesanan' => $lunas->transaksi_id, 'pembeli' => $user,
        ];
    }
}
