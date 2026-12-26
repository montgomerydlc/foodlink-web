<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Siaran;
use App\Services\PersetujuanService;
use App\Services\PushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Notifikasi ke ponsel pembeli. Dari admin langsung terkirim, dari mitra diputuskan SuperAdmin dulu.
 */
class SiaranController extends Controller
{
    public function __construct(private readonly PushService $push)
    {
    }

    public function index()
    {
        $daftar = Siaran::with(['mitra:mitra_id,nama_mitra,status_akun', 'admin:admin_id,nama_lengkap'])
            // Yang menunggu keputusan selalu di urutan teratas
            ->orderByRaw("CASE WHEN status = 'Menunggu' THEN 0 ELSE 1 END")
            ->orderByDesc('siaran_id')
            ->paginate(20);

        return view('admin.siaran.index', ['daftar' => $daftar, 'pushAktif' => $this->push->aktif()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['judul' => 'required|string|max:65', 'isi' => 'required|string|max:240']);

        $siaran = Siaran::create($data + [
            'admin_id' => Auth::guard('admin')->id(),
            'status' => Siaran::DISETUJUI,
            'diputuskan_pada' => now(),
            'terbit_pada' => now(),
        ]);

        return back()->with('success', 'Notifikasi terbit. ' . $this->kirim($siaran));
    }

    public function putuskan(Request $request, Siaran $siaran, PersetujuanService $persetujuan)
    {
        $data = $request->validate([
            'keputusan' => 'required|in:setujui,tolak',
            'catatan_admin' => 'nullable|string|max:500|required_if:keputusan,tolak',
        ], ['catatan_admin.required_if' => 'Tulis alasan penolakannya supaya mitra tahu apa yang perlu diperbaiki.']);

        $siaran = $persetujuan->putuskan($siaran, $data['keputusan'] === 'setujui', $data['catatan_admin'] ?? null);

        return back()->with('success', $siaran->status === Siaran::DISETUJUI
            ? "Notifikasi \"{$siaran->judul}\" disetujui dan terbit. " . $this->kirim($siaran)
            : "Notifikasi \"{$siaran->judul}\" ditolak.");
    }

    /** Hanya menghapus dari daftar di aplikasi. Yang sudah muncul di layar ponsel tidak bisa ditarik. */
    public function destroy(Siaran $siaran)
    {
        $siaran->delete();

        return back()->with('success', 'Notifikasi dihapus dari daftar di aplikasi.');
    }

    private function kirim(Siaran $siaran): string
    {
        return match (true) {
            ! $this->push->aktif() => 'Ponsel pembeli menerimanya saat pemeriksaan berkala, biasanya dalam 15 sampai 30 menit.',
            $this->push->kirim($siaran) => 'Ponsel pembeli langsung menerimanya.',
            default => 'Pengiriman langsung sedang gagal (lihat log), jadi ponsel pembeli menerimanya saat pemeriksaan berkala.',
        };
    }
}
