<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Siaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mitra mengajukan notifikasi ke ponsel pembeli. Baru dikirim setelah disetujui SuperAdmin.
 */
class SiaranController extends Controller
{
    public function index()
    {
        $daftar = Siaran::where('mitra_id', Auth::guard('mitra')->id())->orderByDesc('siaran_id')->paginate(20);

        return view('mitra.siaran.index', compact('daftar'));
    }

    public function store(Request $request)
    {
        $mitra = Auth::guard('mitra')->user();

        if (Siaran::antreanPenuh($mitra)) {
            return back()->withInput()->with('error', 'Masih ada ' . Siaran::MAKS_MENUNGGU . ' notifikasi yang menunggu persetujuan. Tunggu keputusannya dulu, atau batalkan salah satu.');
        }

        $data = $request->validate(['judul' => 'required|string|max:65', 'isi' => 'required|string|max:240']);

        Siaran::create($data + ['mitra_id' => $mitra->mitra_id, 'status' => Siaran::MENUNGGU]);

        return redirect()->route('mitra.siaran.index')->with('success', 'Notifikasi berhasil diajukan. Akan dikirim ke pembeli setelah disetujui admin.');
    }

    /** Yang sudah terkirim tidak bisa ditarik lagi, jadi hanya pengajuan yang bisa dibatalkan. */
    public function destroy(Siaran $siaran)
    {
        abort_unless($siaran->mitra_id === Auth::guard('mitra')->id(), 403, 'Anda tidak diizinkan melakukan aksi ini.');

        // Satu perintah, supaya tidak bertabrakan dengan admin yang sedang menyetujuinya.
        $terhapus = Siaran::menunggu()->whereKey($siaran->siaran_id)->delete();

        return redirect()->route('mitra.siaran.index')->with(...$terhapus
            ? ['success', 'Pengajuan notifikasi dibatalkan.']
            : ['error', 'Notifikasi ini sudah diputuskan admin, jadi tidak bisa dibatalkan.']);
    }
}
