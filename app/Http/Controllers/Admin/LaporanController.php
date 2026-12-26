<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\Laporan;
use App\Models\MitraNotifikasi;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Memeriksa laporan pembeli tentang toko dan produk.
 */
class LaporanController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $status = in_array($status, Laporan::STATUS, true) ? $status : null;

        $daftar = Laporan::with(['user:user_id,nama_lengkap,email', 'mitra:mitra_id,nama_mitra,status_akun', 'produk.mitra:mitra_id,nama_mitra', 'admin:admin_id,nama_lengkap'])
            ->when($status, fn ($q) => $q->where('status', $status))
            // Yang menunggu keputusan selalu di urutan teratas
            ->orderByRaw("CASE WHEN status = 'Menunggu' THEN 0 ELSE 1 END")
            ->orderByDesc('laporan_id')
            ->paginate(20)
            ->withQueryString();

        // Toko yang berulang kali dilaporkan perlu terlihat, walaupun laporannya dari pembeli berbeda.
        $jumlahPerMitra = Laporan::whereIn('mitra_id', $daftar->pluck('mitra_id')->unique())
            ->groupBy('mitra_id')->selectRaw('mitra_id, COUNT(*) as jumlah')->pluck('jumlah', 'mitra_id');

        return view('admin.laporan.index', compact('daftar', 'status', 'jumlahPerMitra'));
    }

    public function update(Request $request, Laporan $laporan)
    {
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['tindak', 'abaikan'])],
            'catatan_admin' => 'nullable|string|max:500',
            'tarik_produk' => 'nullable|boolean',
        ]);

        $pesan = DB::transaction(function () use ($laporan, $data) {
            $laporan = Laporan::lockForUpdate()->findOrFail($laporan->laporan_id);
            if ($laporan->status !== Laporan::MENUNGGU) {
                throw new AturanBisnisException('Laporan ini sudah diputuskan sebelumnya.');
            }

            $ditindak = $data['keputusan'] === 'tindak';
            $laporan->update([
                'status' => $ditindak ? Laporan::DITINDAK : Laporan::DIABAIKAN,
                'catatan_admin' => $data['catatan_admin'] ?? null,
                'admin_id' => Auth::guard('admin')->id(),
                'diputuskan_pada' => now(),
            ]);

            if (! $ditindak) {
                return 'Laporan ditandai tidak perlu ditindak.';
            }

            $ditarik = ($data['tarik_produk'] ?? false) ? $this->tarikProduk($laporan) : null;
            $this->kabariMitra($laporan, $ditarik);

            return $ditarik
                ? 'Laporan ditindak: produknya sudah ditarik dari aplikasi dan mitra diberi tahu.'
                : 'Laporan ditindak dan mitra diberi tahu.';
        });

        return back()->with('success', $pesan);
    }

    private function tarikProduk(Laporan $laporan): ?Produk
    {
        $produk = $laporan->produk()->lockForUpdate()->first();
        if (! $produk || $produk->status_produk === 'Ditarik') {
            return null;
        }
        $produk->update(['status_produk' => 'Ditarik']);

        return $produk;
    }

    /**
     * Nama pelapor sengaja tidak pernah disebut ke mitra. Produk bisa sudah pindah toko lewat barter
     * sejak dilaporkan, jadi penarikannya dikabarkan ke pemiliknya yang sekarang.
     */
    private function kabariMitra(Laporan $laporan, ?Produk $ditarik): void
    {
        $sasaran = $laporan->tentangProduk() ? "produk \"{$laporan->nama_produk}\"" : 'toko Anda';

        foreach (array_unique(array_filter([$laporan->mitra_id, $ditarik?->mitra_id])) as $mitraId) {
            MitraNotifikasi::create([
                'mitra_id' => $mitraId,
                'judul' => 'Ada laporan pembeli',
                'pesan' => "Admin menindaklanjuti laporan tentang {$sasaran}: {$laporan->teksAlasan()}."
                    . ($mitraId === $ditarik?->mitra_id ? ' Produknya sudah ditarik dari aplikasi. Perbaiki dulu sebelum dipublikasikan lagi.' : '')
                    . ($laporan->catatan_admin ? " Catatan admin: {$laporan->catatan_admin}" : ''),
            ]);
        }
    }
}
