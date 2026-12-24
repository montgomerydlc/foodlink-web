<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\MitraVoucher;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class VoucherController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $vouchers = MitraVoucher::where('mitra_id', Auth::guard('mitra')->id())
            ->with('produk')
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('mitra.voucher.index', compact('vouchers'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('mitra.voucher.create', ['produks' => $this->produkSaya()]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        MitraVoucher::create($this->validasi($request) + ['mitra_id' => Auth::guard('mitra')->id()]);

        return redirect()->route('mitra.voucher.index')->with('success', 'Voucher berhasil dibuat.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        return view('mitra.voucher.edit', ['voucher' => $this->voucherSaya($id), 'produks' => $this->produkSaya()]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $voucher = $this->voucherSaya($id);
        $voucher->update($this->validasi($request, $voucher));

        return redirect()->route('mitra.voucher.index')->with('success', 'Voucher berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $this->voucherSaya($id)->delete();

        return redirect()->route('mitra.voucher.index')->with('success', 'Voucher berhasil dihapus.');
    }

    /**
     * Hanya data yang lolos pemeriksaan ini yang disimpan. Dulu seluruh isi permintaan
     * disimpan, sehingga pemilik voucher (mitra_id) bisa diganti lewat formulir.
     */
    private function validasi(Request $request, ?MitraVoucher $voucher = null): array
    {
        // Disamakan dulu dengan bentuk yang disimpan, supaya pemeriksaan kode ganda tidak meleset.
        $request->merge(['kode_voucher' => mb_strtoupper(trim((string) $request->input('kode_voucher')))]);

        $data = $request->validate([
            'nama_voucher' => 'required|string|max:255',
            'kode_voucher' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9_\-]+$/',
                Rule::unique('mitra_vouchers', 'kode_voucher')->ignore($voucher?->id)],
            'tipe_potongan' => 'required|in:persentase,nominal',
            'nilai_potongan' => ['required', 'numeric', 'gt:0',
                $request->input('tipe_potongan') === 'persentase' ? 'max:100' : 'max:50000000'],
            'alokasi' => 'required|in:semua_menu,menu_tertentu',
            'produk_id' => ['nullable', 'required_if:alokasi,menu_tertentu',
                Rule::exists('produk', 'produk_id')->where('mitra_id', Auth::guard('mitra')->id())->whereNull('deleted_at')],
            'minimal_belanja' => 'required|integer|min:0|max:50000000',
            'kuota' => 'required|integer|min:0|max:1000000',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after:tanggal_mulai',
            'status' => 'required|in:aktif,nonaktif',
        ], [
            'kode_voucher.regex' => 'Kode voucher hanya boleh berisi huruf, angka, strip, dan garis bawah.',
            'nilai_potongan.max' => $request->input('tipe_potongan') === 'persentase'
                ? 'Nilai potongan persentase tidak boleh lebih dari 100%.'
                : 'Nilai potongan terlalu besar.',
            'produk_id.required_if' => 'Pilih menu yang mendapat voucher ini.',
        ]);

        if ($data['alokasi'] === 'semua_menu') {
            $data['produk_id'] = null;
        }

        return $data;
    }

    private function voucherSaya($id): MitraVoucher
    {
        return MitraVoucher::where('mitra_id', Auth::guard('mitra')->id())->findOrFail($id);
    }

    private function produkSaya()
    {
        return Produk::where('mitra_id', Auth::guard('mitra')->id())->orderBy('nama_produk')->get();
    }
}
