<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PenyanggahanMitra;
use App\Notifications\SanggahanDiputuskanNotification;
use App\Services\BerkasSanggahan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PenyanggahanController extends Controller
{
    public function index()
    {
        // Yang masih menunggu keputusan selalu di urutan teratas
        $sanggahanList = PenyanggahanMitra::with('mitra')
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('admin.penyanggahan.index', compact('sanggahanList'));
    }

    public function update(Request $request, PenyanggahanMitra $sanggahan)
    {
        $data = $request->validate([
            'action' => 'required|in:approve,reject',
            'catatan_admin' => 'nullable|string|max:500',
        ]);

        $disetujui = $data['action'] === 'approve';

        $diproses = DB::transaction(function () use ($sanggahan, $data, $disetujui) {
            $sanggahan = PenyanggahanMitra::lockForUpdate()->findOrFail($sanggahan->sanggahan_id);

            if ($sanggahan->status !== 'Pending') {
                return false;
            }

            $sanggahan->update([
                'status' => $disetujui ? 'Disetujui' : 'Ditolak',
                'catatan_admin' => $data['catatan_admin'] ?? null,
            ]);

            if ($disetujui) {
                $sanggahan->mitra->update(['status_akun' => 'Aktif', 'alasan_blokir_option_id' => null]);
            }

            return true;
        });

        if (! $diproses) {
            return back()->with('error', 'Sanggahan ini sudah diputuskan sebelumnya.');
        }

        // Halaman sanggahan menjanjikan jawaban lewat email.
        try {
            $sanggahan->mitra->notify(new SanggahanDiputuskanNotification($disetujui, $data['catatan_admin'] ?? null));
            $pesan = 'Status sanggahan berhasil diperbarui dan mitra sudah diberi tahu lewat email.';
        } catch (Throwable $e) {
            Log::error('Email hasil sanggahan gagal dikirim: ' . $e->getMessage());
            $pesan = 'Status sanggahan berhasil diperbarui, tetapi emailnya gagal terkirim. Silakan hubungi mitra secara langsung.';
        }

        return back()->with('success', $pesan);
    }

    /** Buka satu berkas bukti. */
    public function bukti(PenyanggahanMitra $sanggahan, int $urutan, BerkasSanggahan $berkas)
    {
        $bukti = $berkas->baca($sanggahan, $urutan) ?? abort(404);

        return response($bukti['isi'], 200, [
            'Content-Type' => $bukti['mime'],
            'Content-Disposition' => 'inline; filename="' . preg_replace('/[^\w.\- ]/', '_', $bukti['nama']) . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
