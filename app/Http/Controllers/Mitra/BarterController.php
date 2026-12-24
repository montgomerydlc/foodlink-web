<?php

namespace App\Http\Controllers\Mitra;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Produk;
use App\Models\Barter;
use App\Models\KategoriProduk;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class BarterController extends Controller
{
    // ... (fungsi index() tidak berubah) ...
    public function index(Request $request)
    {
        $mitraId = Auth::guard('mitra')->id();
        $cari = trim((string) $request->query('cari', ''));
        $produks = Produk::where('mitra_id', '!=', $mitraId)
                        ->bisaDibeli()
                        ->where('tipe_penawaran', '!=', 'Donasi')
                        ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q
                            ->whereLike('nama_produk', "%{$cari}%")
                            ->orWhereHas('mitra', fn ($mitra) => $mitra->whereLike('nama_mitra', "%{$cari}%"))))
                        ->with('mitra')
                        ->orderByDesc('created_at')
                        ->orderByDesc('produk_id')
                        ->paginate(12)
                        ->withQueryString();
        $pendingOffers = Barter::where('pengaju_mitra_id', $mitraId)
                            ->where('status_barter', 'Diajukan')
                            ->where('waktu_pengajuan', '>', now()->subHours(12))
                            ->pluck('produk_diminta_id');
        return view('mitra.barter.index', compact('produks', 'pendingOffers'));
    }


    /**
     * Tampilkan form untuk mengajukan barter.
     * (Modifikasi: Kirim data stok produk pribadi)
     */
    public function create(Produk $produk)
    {
        $mitraId = Auth::guard('mitra')->id();
        $this->pastikanBisaDiminta($produk, $mitraId);

        // Ambil produk PRIBADI yang tersedia (beserta stoknya)
        $produkPribadi = Produk::where('mitra_id', $mitraId)
                               ->bisaDibeli()
                               ->select('produk_id', 'nama_produk', 'stok_tersisa') // Ambil kolom yg perlu saja
                               ->get();

        $kategoris = KategoriProduk::all();

        return view('mitra.barter.create', compact('produk', 'produkPribadi', 'kategoris'));
    }

    /**
     * Simpan penawaran barter ke database.
     * (Modifikasi: Validasi & Simpan Kuantitas)
     */
    public function store(Request $request, Produk $produk)
    {
        $mitraId = Auth::guard('mitra')->id();
        $this->pastikanBisaDiminta($produk, $mitraId);

        $request->validate([
            'tipe_tawaran' => ['required', Rule::in(['existing', 'manual'])],
        ]);

        $dataToSave = [
            'tipe_barter' => 'Mitra-Mitra',
            'pengaju_mitra_id' => $mitraId,
            'penerima_mitra_id' => $produk->mitra_id,
            'produk_diminta_id' => $produk->produk_id,
            'status_barter' => 'Diajukan',
            'produk_ditawarkan_id' => null,
            'jumlah_ditawarkan' => null, // <-- Set default null
            'nama_barang_manual' => null,
            'deskripsi_barang_manual' => null,
            'foto_barang_manual' => null,
            'bukti_struk' => null,
        ];

        // --- Logika Opsi 1 (Pilih Produk Sendiri) ---
        if ($request->input('tipe_tawaran') === 'existing') {
            // Validasi produk ID dan kuantitas
            $validated = $request->validate([
                'produk_ditawarkan_id' => [
                    'required',
                    'integer',
                    function ($attribute, $value, $fail) use ($mitraId) {
                        if (! Produk::where('mitra_id', $mitraId)->bisaDibeli()->whereKey($value)->exists()) {
                            $fail('Produk yang Anda tawarkan sudah tidak tersedia.');
                        }
                    },
                ],
                // Validasi Kuantitas
                'jumlah_ditawarkan' => [
                    'required',
                    'integer',
                    'min:1',
                    // Pastikan jumlah tidak melebihi stok produk yang dipilih
                    function ($attribute, $value, $fail) use ($request, $mitraId) {
                        $selectedProductId = $request->input('produk_ditawarkan_id');
                        if ($selectedProductId) {
                            $product = Produk::where('produk_id', $selectedProductId)
                                             ->where('mitra_id', $mitraId) // Milik sendiri
                                             ->first();
                            if ($product && $value > $product->stok_tersisa) {
                                $fail("Jumlah yang ditawarkan ({$value}) melebihi stok tersedia ({$product->stok_tersisa}).");
                            }
                        } else {
                             $fail("Pilih produk terlebih dahulu."); // Jika produk belum dipilih
                        }
                    },
                ]
            ]);
            $dataToSave['produk_ditawarkan_id'] = $validated['produk_ditawarkan_id'];
            $dataToSave['jumlah_ditawarkan'] = $validated['jumlah_ditawarkan']; // Simpan kuantitas
        }

        // --- Logika Opsi 2 (Input Manual) ---
        else {
             // ... (Validasi dan logika Opsi 2 tidak berubah) ...
             $validated = $request->validate([
                'nama_barang_manual' => 'required|string|max:255',
                'deskripsi_barang_manual' => 'required|string|max:1000',
                'foto_barang_manual' => 'required|image|mimes:jpeg,png,jpg|max:1024',
                'bukti_struk' => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:1024',
                'kategori_id' => 'required|exists:kategori_produk,kategori_id',
                'harga_perkiraan' => 'required|integer|min:0|max:50000000',
             ]);
            $fotoPath = $request->file('foto_barang_manual')->store('barter/manual_foto');
            $dataToSave['foto_barang_manual'] = $fotoPath;
            if ($request->hasFile('bukti_struk')) {
                $strukPath = $request->file('bukti_struk')->store('barter/struk');
                $dataToSave['bukti_struk'] = $strukPath;
            }
            $dataToSave['nama_barang_manual'] = $validated['nama_barang_manual'];
            $dataToSave['deskripsi_barang_manual'] = json_encode([
                'deskripsi' => $validated['deskripsi_barang_manual'],
                'kategori_id' => $validated['kategori_id'],
                'harga_perkiraan' => $validated['harga_perkiraan']
            ]);
        }

        // Simpan ke database
        Barter::create($dataToSave);

        return redirect()->route('mitra.barter.inbox')->with('success', 'Penawaran barter berhasil diajukan!');
    }

    // ... (fungsi inbox(), reject(), cancel() tidak berubah) ...
    public function inbox()
    {
        $mitraId = Auth::guard('mitra')->id();
        $tawaranTerkirim = Barter::where('pengaju_mitra_id', $mitraId)
                            ->with('penerimaMitra', 'produkDiminta', 'produkDitawarkan')
                            ->orderBy('waktu_pengajuan', 'desc')
                            ->paginate(10, ['*'], 'hal_terkirim')->withQueryString();
        $tawaranDiterima = Barter::where('penerima_mitra_id', $mitraId)
                            ->with('pengajuMitra', 'produkDiminta', 'produkDitawarkan')
                            ->orderBy('waktu_pengajuan', 'desc')
                            ->paginate(10, ['*'], 'hal_diterima')->withQueryString();
        return view('mitra.barter.inbox', compact('tawaranTerkirim', 'tawaranDiterima'));
    }
    public function reject(Barter $barter)
    {
        if ($barter->penerima_mitra_id !== Auth::guard('mitra')->id()) { abort(403); }
        if (! $this->tutupTawaran($barter, 'Ditolak')) { return redirect()->route('mitra.barter.inbox')->with('error', 'Tawaran ini sudah tidak valid.'); }
        return redirect()->route('mitra.barter.inbox')->with('success', 'Barter berhasil ditolak.');
    }
    public function cancel(Barter $barter)
    {
        if ($barter->pengaju_mitra_id !== Auth::guard('mitra')->id()) { abort(403); }
        if (! $this->tutupTawaran($barter, 'Dibatalkan')) { return redirect()->route('mitra.barter.inbox')->with('error', 'Tawaran ini tidak bisa dibatalkan.'); }
        return redirect()->route('mitra.barter.inbox')->with('success', 'Tawaran barter dibatalkan.');
    }

    /**
     * Aksi: Terima tawaran barter
     * (Modifikasi: Kurangi stok produk ditawarkan)
     */
    // app/Http/Controllers/Mitra/BarterController.php

    /**
     * Aksi: Terima tawaran barter
     * (Modifikasi: Kurangi stok LAMA, Buat produk BARU untuk penerima)
     */
    public function accept(Barter $barter)
    {
        // 1. Otorisasi
        if ($barter->penerima_mitra_id !== Auth::guard('mitra')->id()) { abort(403); }
        if ($barter->status_barter !== 'Diajukan') { return redirect()->route('mitra.barter.inbox')->with('error', 'Tawaran ini sudah tidak valid.'); }

        try {
            DB::transaction(function () use ($barter) {
                // Kunci data barter agar tidak direject/cancel oleh aksi lain di waktu bersamaan
                $barter = Barter::lockForUpdate()->find($barter->barter_id);

                if ($barter->status_barter !== 'Diajukan') {
                    throw new AturanBisnisException('Tawaran ini sudah diproses.');
                }

                // Kedua produk dikunci dengan urutan yang selalu sama, supaya dua barter yang
                // saling bersilangan tidak saling menunggu.
                $produk = Produk::whereIn('produk_id', array_filter([$barter->produk_diminta_id, $barter->produk_ditawarkan_id]))
                    ->orderBy('produk_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('produk_id');

                // A. Produk yang diminta (Dimiliki Mitra B [Penerima])
                $produkDiminta = $produk->get($barter->produk_diminta_id);

                // RE-VALIDATION 1: Pastikan produk yang diminta masih tersedia dan belum ditarik / dibeli user
                if (!$produkDiminta) {
                    throw new AturanBisnisException('Produk Anda yang diminta sudah dihapus dari sistem.');
                }
                if ($produkDiminta->status_produk !== 'Tersedia' || $produkDiminta->mitra_id !== $barter->penerima_mitra_id) {
                    throw new AturanBisnisException('Produk Anda yang diminta sudah tidak tersedia, terjual, atau telah Anda tarik.');
                }
                if ($produkDiminta->sudahKedaluwarsa()) {
                    throw new AturanBisnisException('Produk Anda yang diminta sudah kedaluwarsa, jadi tidak bisa dibarter.');
                }

                $produkDiminta->mitra_id = $barter->pengaju_mitra_id; // Pindah ke Pengaju (A)
                $produkDiminta->status_produk = 'Ditarik'; // Jadi Draft
                $produkDiminta->save();

                // B. Produk yang ditawarkan (Dimiliki Mitra A [Pengaju])
                // Opsi 1: Jika pengaju menawarkan produknya yang sudah ada
                if ($barter->produk_ditawarkan_id) {
                    $produkDitawarkanAsli = $produk->get($barter->produk_ditawarkan_id);

                    // RE-VALIDATION 2: Pastikan produk pengaju masih miliknya, tersedia, dan stoknya cukup
                    if (!$produkDitawarkanAsli || $produkDitawarkanAsli->mitra_id !== $barter->pengaju_mitra_id) {
                        throw new AturanBisnisException('Produk dari pihak pengaju sudah tidak ada.');
                    }
                    if ($produkDitawarkanAsli->status_produk !== 'Tersedia') {
                         throw new AturanBisnisException('Produk dari pihak pengaju sudah ditarik atau habis.');
                    }
                    if ($produkDitawarkanAsli->sudahKedaluwarsa()) {
                        throw new AturanBisnisException('Produk dari pihak pengaju sudah kedaluwarsa.');
                    }
                    if ($produkDitawarkanAsli->stok_tersisa < $barter->jumlah_ditawarkan) {
                        throw new AturanBisnisException("Stok produk pengaju tersisa ({$produkDitawarkanAsli->stok_tersisa}), tidak cukup untuk barter ini (memerlukan {$barter->jumlah_ditawarkan}).");
                    }

                    // 1. Kurangi stok produk ASLI milik Mitra A
                    $stokLama = $produkDitawarkanAsli->stok_tersisa;
                    $jumlahDitransfer = $barter->jumlah_ditawarkan;
                    $stokBaru = $stokLama - $jumlahDitransfer;

                    $produkDitawarkanAsli->stok_tersisa = max(0, $stokBaru); // Pastikan tidak negatif
                    if ($produkDitawarkanAsli->stok_tersisa <= 0) {
                        $produkDitawarkanAsli->status_produk = 'Habis';
                    }
                    $produkDitawarkanAsli->save();

                    // 2. BUAT Produk BARU untuk Mitra B (Penerima)
                    Produk::create([
                        'mitra_id' => $barter->penerima_mitra_id, // Milik Penerima (B)
                        'kategori_id' => $produkDitawarkanAsli->kategori_id,
                        'nama_produk' => $produkDitawarkanAsli->nama_produk,
                        'deskripsi' => $produkDitawarkanAsli->deskripsi,
                        'foto_produk' => $produkDitawarkanAsli->foto_produk,
                        'harga_normal' => $produkDitawarkanAsli->harga_normal,
                        'harga_diskon' => $produkDitawarkanAsli->harga_diskon,
                        'tipe_penawaran' => $produkDitawarkanAsli->tipe_penawaran,
                        'stok_awal' => $jumlahDitransfer,
                        'stok_tersisa' => $jumlahDitransfer,
                        'waktu_kadaluarsa' => $produkDitawarkanAsli->waktu_kadaluarsa,
                        'waktu_ambil_mulai' => now(),
                        'waktu_ambil_selesai' => now()->addDays(7),
                        'status_produk' => 'Ditarik',
                    ]);
                }
                // Opsi 2: Jika pengaju menawarkan barang manual
                else {
                    $dataManual = json_decode($barter->deskripsi_barang_manual, true);
                    Produk::create([
                        'mitra_id' => $barter->penerima_mitra_id,
                        'kategori_id' => $dataManual['kategori_id'] ?? KategoriProduk::where('nama_kategori', 'Lainnya')->first()->kategori_id ?? 1,
                        'nama_produk' => $barter->nama_barang_manual,
                        'deskripsi' => $dataManual['deskripsi'] ?? '',
                        'foto_produk' => $barter->foto_barang_manual,
                        'harga_normal' => $dataManual['harga_perkiraan'] ?? 0,
                        'harga_diskon' => $dataManual['harga_perkiraan'] ?? 0,
                        'tipe_penawaran' => 'Jual-Cepat',
                        'stok_awal' => 1,
                        'stok_tersisa' => 1,
                        'waktu_kadaluarsa' => now()->addDays(7),
                        'waktu_ambil_mulai' => now(),
                        'waktu_ambil_selesai' => now()->addDays(7),
                        'status_produk' => 'Ditarik',
                    ]);
                }

                // 5. Set status barter menjadi Selesai
                $barter->status_barter = 'Selesai';
                $barter->save();
            }, 3);

            return redirect()->route('mitra.barter.inbox')->with('success', 'Barter berhasil diterima! Produk telah ditransfer dan ditambahkan ke daftar produk Anda sebagai draft.');
        } catch (AturanBisnisException $e) {
            return redirect()->route('mitra.barter.inbox')->with('error', $e->getMessage());
        }
    }

    /**
     * Status diperiksa dan diubah dalam satu perintah, supaya tawaran yang sedang diterima
     * pada saat yang sama tidak tertimpa menjadi ditolak atau dibatalkan.
     */
    private function tutupTawaran(Barter $barter, string $status): bool
    {
        return Barter::whereKey($barter->barter_id)
            ->where('status_barter', 'Diajukan')
            ->update(['status_barter' => $status]) === 1;
    }

    /** Diperiksa di server, karena alamat formulirnya bisa dibuka untuk produk apa saja. */
    private function pastikanBisaDiminta(Produk $produk, int $mitraId): void
    {
        if ($produk->mitra_id === $mitraId) {
            throw new AturanBisnisException('Anda tidak bisa barter dengan diri sendiri.');
        }
        if ($produk->tipe_penawaran === 'Donasi' || ! Produk::bisaDibeli()->whereKey($produk->produk_id)->exists()) {
            throw new AturanBisnisException('Produk ini sudah tidak tersedia untuk barter.');
        }
    }
}
