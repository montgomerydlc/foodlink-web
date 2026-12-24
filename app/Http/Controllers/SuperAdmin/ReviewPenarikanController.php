<?php
// app/Http/Controllers/SuperAdmin/ReviewPenarikanController.php

namespace App\Http\Controllers\SuperAdmin;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PenarikanDana;
use App\Models\Mitra;
use App\Models\Admin;
use App\Models\RekeningBank;
use App\Models\LogKeuangan;
use Illuminate\Support\Facades\DB;

class ReviewPenarikanController extends Controller
{
    /** Potongan yang dikenakan ke mitra setiap penarikan. */
    private const PERSEN_PAJAK = 2.5;

    /**
     * Menampilkan daftar semua penarikan dana dari Mitra, yang menunggu di urutan teratas.
     */
    public function index()
    {
        $penarikanMitra = PenarikanDana::where('penarikanable_type', Mitra::class)
            ->with('penarikanable', 'rekeningBank')
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('superadmin.review-penarikan.index', compact('penarikanMitra'));
    }

    /**
     * Mengupdate status penarikan (Setuju / Tolak).
     */
    public function update(Request $request, PenarikanDana $penarikan)
    {
        $data = $request->validate([
            'action' => 'required|in:approve,reject',
            'catatan_admin' => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($penarikan, $data) {
                // Statusnya dibaca ulang setelah dikunci. Klik ganda pada "Tolak" dulu
                // mengembalikan saldo mitra dua kali.
                $penarikan = PenarikanDana::lockForUpdate()->findOrFail($penarikan->penarikan_id);

                if ($penarikan->penarikanable_type !== Mitra::class || $penarikan->status !== 'Pending') {
                    throw new AturanBisnisException('Penarikan ini sudah diproses sebelumnya.');
                }

                $data['action'] === 'approve'
                    ? $this->setujui($penarikan, $data['catatan_admin'] ?? null)
                    : $this->tolak($penarikan, $data['catatan_admin'] ?? null);
            }, 3);
        } catch (AturanBisnisException $e) {
            return redirect()->route('admin.review.penarikan.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.review.penarikan.index')->with('success', $data['action'] === 'approve'
            ? 'Penarikan dana berhasil disetujui (Pajak 2.5% diterapkan).'
            : 'Penarikan dana berhasil ditolak dan saldo telah dikembalikan ke Mitra.');
    }

    private function setujui(PenarikanDana $penarikan, ?string $catatan): void
    {
        $rekening = RekeningBank::lockForUpdate()->findOrFail($penarikan->rekening_bank_id);
        $superAdmin = Admin::lockForUpdate()->where('role', 'SuperAdmin')->orderBy('admin_id')->firstOrFail();

        $pajak = (int) ceil(round($penarikan->jumlah * self::PERSEN_PAJAK / 100, 4));

        $rekening->increment('saldo', $penarikan->jumlah - $pajak);
        $superAdmin->increment('saldo_pemasukan', $pajak);

        LogKeuangan::create([
            'penarikan_id' => $penarikan->penarikan_id,
            'penerima_type' => Admin::class,
            'penerima_id' => $superAdmin->admin_id,
            'tipe' => 'pajak_penarikan_mitra',
            'jumlah' => $pajak,
            'keterangan' => 'Potongan penarikan dana mitra',
        ]);

        $penarikan->update([
            'status' => 'Selesai',
            'potongan_pajak' => $pajak,
            'catatan_admin' => $catatan ?? 'Disetujui. Dikenakan biaya admin 2.5%.',
        ]);
    }

    private function tolak(PenarikanDana $penarikan, ?string $catatan): void
    {
        Mitra::lockForUpdate()->findOrFail($penarikan->penarikanable_id)
            ->increment('saldo_pemasukan', $penarikan->jumlah);

        $penarikan->update([
            'status' => 'Ditolak',
            'catatan_admin' => $catatan ?? 'Penarikan ditolak.',
        ]);
    }
}
