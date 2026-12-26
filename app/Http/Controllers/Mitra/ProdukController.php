<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\KategoriProduk;
use App\Models\Produk;
use App\Services\RekomendasiHargaService;
use App\Support\GambarBase64;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProdukController extends Controller
{
    /**
     * Helper function untuk otorisasi sederhana.
     */
    private function checkOwnership(Produk $produk)
    {
        if ($produk->mitra_id !== Auth::guard('mitra')->id()) {
            abort(403, 'Anda tidak diizinkan melakukan aksi ini.');
        }
    }

    /**
     * Tampilkan daftar produk.
     */
    public function index(Request $request)
    {
        $cari = trim((string) $request->query('cari', ''));

        $produks = Produk::where('mitra_id', Auth::guard('mitra')->id())
            ->when($cari !== '', fn ($q) => $q->whereLike('nama_produk', "%{$cari}%"))
            ->with('kategori')
            ->orderByDesc('created_at')
            ->orderByDesc('produk_id')
            ->paginate(20)
            ->withQueryString();

        return view('mitra.produk.index', compact('produks'));
    }

    /**
     * Tampilkan form create.
     */
    public function create()
    {
        $kategoris = KategoriProduk::all();
        return view('mitra.produk.create', compact('kategoris'));
    }

    /** Saran harga selagi formulir diisi, jadi isiannya boleh belum lengkap. */
    public function rekomendasiHarga(Request $request, RekomendasiHargaService $rekomendasi): JsonResponse
    {
        $data = $request->validate([
            'kategori_id' => 'required|integer|exists:kategori_produk,kategori_id',
            'harga_normal' => 'nullable|integer|min:0|max:50000000',
            'waktu_kadaluarsa' => 'nullable|date',
            'produk_id' => 'nullable|integer',
        ]);

        return response()->json($rekomendasi->untuk(
            (int) $data['kategori_id'],
            (int) ($data['harga_normal'] ?? 0),
            isset($data['waktu_kadaluarsa']) ? Carbon::parse($data['waktu_kadaluarsa']) : null,
            isset($data['produk_id']) ? (int) $data['produk_id'] : null,
        ));
    }

    /** Aturan yang sama untuk menambah dan mengubah produk. */
    private function aturan(): array
    {
        return [
            'kategori_id' => 'required|exists:kategori_produk,kategori_id',
            'nama_produk' => 'required|string|max:255',
            'deskripsi' => 'nullable|string|max:5000',
            'tipe_penawaran' => 'required|in:Jual-Cepat,Donasi',
            // Rupiah tanpa pecahan, dan masih muat di kolom decimal(10,2).
            'harga_normal' => 'required|integer|min:0|max:50000000',
            'harga_diskon' => 'required|integer|min:0|lte:harga_normal',
            'waktu_ambil_selesai' => 'required|date|after:waktu_ambil_mulai',
            'foto_produk' => 'nullable|image|mimes:jpeg,png,jpg|max:1024',
        ];
    }

    /**
     * Simpan produk baru.
     */
    public function store(Request $request)
    {
        $data = $request->validate($this->aturan() + [
            'stok_awal' => 'required|integer|min:1|max:100000',
            'waktu_kadaluarsa' => 'required|date|after:now',
            // Isian waktunya hanya sampai menit, jadi menit yang sedang berjalan masih boleh.
            'waktu_ambil_mulai' => 'required|date|after_or_equal:' . now()->startOfMinute()->toDateTimeString(),
        ], [
            'waktu_kadaluarsa.after' => 'Waktu kedaluwarsa harus di masa depan.',
            'waktu_ambil_mulai.after_or_equal' => 'Waktu mulai pengambilan tidak boleh di masa lalu.',
        ]);

        $data = $this->gratiskanDonasi($data);

        if ($request->hasFile('foto_produk')) {
            $data['foto_produk'] = $request->file('foto_produk')->store('produk');
        }

        Produk::create($data + [
            'mitra_id' => Auth::guard('mitra')->id(),
            'stok_tersisa' => $data['stok_awal'],
            'status_produk' => 'Ditarik',
        ]);

        return redirect()->route('mitra.produk.index')->with('success', 'Produk berhasil ditambahkan!');
    }

    /**
     * Tampilkan form edit.
     */
    public function edit(Produk $produk)
    {
        $this->checkOwnership($produk); // Otorisasi
        $kategoris = KategoriProduk::all();
        return view('mitra.produk.edit', compact('produk', 'kategoris'));
    }

    /**
     * Update produk di database.
     */
    public function update(Request $request, Produk $produk)
    {
        $this->checkOwnership($produk); // Otorisasi

        $data = $request->validate($this->aturan() + [
            'stok_awal' => 'required|integer|min:0|max:100000',
            'stok_tersisa' => 'required|integer|min:0|lte:stok_awal',
            'stok_semula' => 'nullable|integer',
            'waktu_kadaluarsa' => 'required|date',
            'waktu_ambil_mulai' => 'required|date',
            'status_produk' => 'required|in:Tersedia,Habis,Ditarik',
        ]);

        $data = $this->gratiskanDonasi($data);
        $stokSemula = $data['stok_semula'] ?? null;
        unset($data['stok_semula']);

        $fotoBaru = $request->file('foto_produk')?->store('produk');
        if ($fotoBaru) {
            $data['foto_produk'] = $fotoBaru;
        }

        DB::transaction(function () use ($produk, $data, $stokSemula, $fotoBaru) {
            $produk = Produk::lockForUpdate()->findOrFail($produk->produk_id);

            // Ada pembelian selagi form ini terbuka. Tanpa pemeriksaan ini stok yang sudah
            // terjual muncul lagi dan toko menjual barang yang tidak ada.
            if ($stokSemula !== null && (int) $stokSemula !== $produk->stok_tersisa) {
                throw ValidationException::withMessages([
                    'stok_tersisa' => "Stok berubah menjadi {$produk->stok_tersisa} karena ada pesanan masuk. Periksa kembali stoknya lalu simpan lagi.",
                ]);
            }

            if ($fotoBaru) {
                $produk->hapusBerkasFoto();
            }

            $produk->fill($data);

            if ($produk->status_produk === 'Tersedia') {
                if ($produk->stok_tersisa <= 0) {
                    $produk->status_produk = 'Habis';
                } elseif ($alasan = $this->alasanTidakBisaTerbit($produk)) {
                    throw ValidationException::withMessages(['status_produk' => $alasan]);
                }
            }

            $produk->save();
        });

        return redirect()->route('mitra.produk.index')->with('success', 'Produk berhasil diperbarui!');
    }

    /**
     * Hapus produk. Yang pernah dipesan hanya diarsipkan, supaya riwayat pesanan pembeli
     * dan pembukuannya tetap utuh.
     */
    public function destroy(Produk $produk)
    {
        $this->checkOwnership($produk); // Otorisasi

        if ($produk->detailTransaksi()->exists()) {
            $produk->update(['status_produk' => 'Ditarik']);
            $produk->delete();
        } else {
            $produk->forceDelete();
            $produk->hapusBerkasFoto();
        }

        return redirect()->route('mitra.produk.index')->with('success', 'Produk berhasil dihapus.');
    }

    public function publish(Produk $produk)
    {
        // Pastikan produk ini milik mitra yang sedang login
        $this->checkOwnership($produk);

        if ($alasan = $this->alasanTidakBisaTerbit($produk)) {
            return redirect()->route('mitra.produk.index')->with('error', $alasan);
        }

        $produk->status_produk = 'Tersedia';
        $produk->save();

        return redirect()->route('mitra.produk.index')->with('success', 'Produk berhasil dipublikasikan.');
    }

    public function unpublish(Produk $produk)
    {
        // Pastikan produk ini milik mitra yang sedang login
        $this->checkOwnership($produk);

        $produk->status_produk = 'Ditarik';
        $produk->save();

        return redirect()->route('mitra.produk.index')->with('success', 'Produk berhasil ditarik (draft).');
    }

    /** Produk yang tidak bisa dibeli siapa pun tidak perlu tampil sebagai "Tersedia". */
    private function alasanTidakBisaTerbit(Produk $produk): ?string
    {
        return match (true) {
            $produk->stok_tersisa <= 0 => 'Stoknya habis. Tambah stoknya dulu sebelum dipublikasikan.',
            $produk->sudahKedaluwarsa() => 'Produk ini sudah kedaluwarsa, jadi tidak bisa dipublikasikan. Perbarui waktu kedaluwarsanya dulu.',
            $produk->waktuAmbilLewat() => 'Waktu pengambilan produk ini sudah lewat. Perbarui waktunya dulu sebelum dipublikasikan.',
            default => null,
        };
    }

    private function gratiskanDonasi(array $data): array
    {
        return $data['tipe_penawaran'] === 'Donasi'
            ? ['harga_normal' => 0, 'harga_diskon' => 0] + $data
            : $data;
    }

    /**
     * Tampilkan gambar produk tanpa membebani HTML payload
     */
    public function displayImage(int $id)
    {
        // Produk yang sudah diarsipkan masih tampil di riwayat pesanan.
        $foto = (string) Produk::withTrashed()->findOrFail($id)->foto_produk;

        if (str_starts_with($foto, 'data:')) {
            return GambarBase64::respons($foto) ?? abort(404);
        }

        return $foto === '' ? abort(404) : redirect(Storage::url($foto));
    }
}
