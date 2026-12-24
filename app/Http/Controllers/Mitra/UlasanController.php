<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Ulasan;
use Illuminate\Support\Facades\Auth;

class UlasanController extends Controller
{
    /** Ulasan pembeli untuk toko ini. */
    public function index()
    {
        $punyaSaya = fn () => Ulasan::where('mitra_id', Auth::guard('mitra')->id());

        return view('mitra.ulasan.index', [
            'ulasan' => $punyaSaya()->with(['user', 'transaksi.detailTransaksi.produk'])->latest('ulasan_id')->paginate(20),
            'rataRata' => $punyaSaya()->avg('rating'),
            'jumlah' => $punyaSaya()->count(),
        ]);
    }
}
