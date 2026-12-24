<?php
// app/Http/Controllers/Mitra/PemasukanController.php

namespace App\Http\Controllers\Mitra;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\PenarikanDana;
use App\Models\Mitra;
use App\Models\Transaksi;
use Illuminate\Validation\Rule;

class PemasukanController extends Controller
{
    /**
     * Menampilkan halaman statistik pemasukan Mitra.
     */
    public function index()
    {
        $mitra = Auth::guard('mitra')->user();

        return view('mitra.pemasukan.index', [
            // 1. Saldo saat ini (yang bisa ditarik)
            'saldoSaatIni' => $mitra->saldo_pemasukan,

            // 2. Total pemasukan kotor (hanya dari penjualan bersih)
            'totalPemasukan' => $mitra->logKeuangan()->where('tipe', 'penjualan_bersih')->sum('jumlah'),

            // 3. Total yang sudah berhasil ditarik
            'totalDitarik' => $mitra->penarikanDana()->where('status', 'Selesai')->sum('jumlah'),

            // 4. Riwayat penarikan milik Mitra ini
            'riwayatPenarikan' => $mitra->penarikanDana()->with('rekeningBank')->latest()
                ->paginate(10, ['*'], 'hal_penarikan')->withQueryString(),

            // 5. Ambil rekening bank milik Mitra (untuk dropdown)
            'rekeningBank' => $mitra->rekeningBanks,

            // 6. Rincian transaksi yang sudah dibayar (untuk melihat potongan)
            'rincianTransaksi' => Transaksi::where('mitra_id', $mitra->mitra_id)
                ->whereIn('status_pemesanan', Transaksi::LUNAS)
                ->with('user')
                ->orderByDesc('waktu_pemesanan')
                ->paginate(15, ['*'], 'hal_transaksi')->withQueryString(),
        ]);
    }

    /**
     * Memproses permintaan penarikan dana oleh Mitra.
     */
    public function storePenarikan(Request $request)
    {
        $mitraId = Auth::guard('mitra')->id();

        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:20000'],
            'rekening_bank_id' => [
                'required',
                'integer',
                Rule::exists('rekening_bank', 'rekening_id')
                    ->where('rekeningable_id', $mitraId)
                    ->where('rekeningable_type', Mitra::class),
            ],
        ], [
            'rekening_bank_id.exists' => 'Rekening bank yang dipilih tidak valid.',
        ]);

        try {
            DB::transaction(function () use ($data, $mitraId) {
                // Saldo dibaca ulang setelah dikunci. Tanpa ini dua permintaan bersamaan
                // sama-sama melihat saldo lama dan saldonya menjadi minus.
                $mitra = Mitra::lockForUpdate()->findOrFail($mitraId);

                if ($data['jumlah'] > $mitra->saldo_pemasukan) {
                    throw new AturanBisnisException('Jumlah penarikan melebihi saldo Anda yang tersedia.');
                }

                $mitra->decrement('saldo_pemasukan', $data['jumlah']);

                PenarikanDana::create([
                    'penarikanable_id' => $mitra->mitra_id,
                    'penarikanable_type' => Mitra::class,
                    'rekening_bank_id' => $data['rekening_bank_id'],
                    'jumlah' => $data['jumlah'],
                    'potongan_pajak' => 0, // Akan dihitung SuperAdmin saat approve
                    'status' => 'Pending',
                ]);
            }, 3);
        } catch (AturanBisnisException $e) {
            return back()->withErrors(['jumlah' => $e->getMessage()])->withInput();
        }

        return redirect()->route('mitra.pemasukan.index')
            ->with('success', 'Permintaan penarikan sebesar ' . number_format($data['jumlah'], 0, ',', '.') . ' Poin telah diajukan.');
    }
}
