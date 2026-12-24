<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\LogKeuangan;
use App\Models\PenarikanDana;
use App\Models\Admin;
use App\Models\RekeningBank;
use App\Models\Transaksi;
use Illuminate\Validation\Rule;

class PemasukanController extends Controller
{
    public function index()
    {
        $admin = Auth::guard('admin')->user();
        $selesai = fn () => Transaksi::where('status_pemesanan', Transaksi::SELESAI);

        return view('superadmin.pemasukan.index', [
            // Saldo yang bisa ditarik
            'saldoSaatIni' => $admin->saldo_pemasukan,

            // Pemasukan bersih = biaya layanan dari pembeli + potongan dari mitra
            'totalPemasukan' => $selesai()->sum('biaya_layanan_user') + $selesai()->sum('potongan_pajak_mitra'),

            // Titipan pajak dari pembeli. Bukan pendapatan, jadi tidak masuk saldo di atas.
            'totalPpn' => $selesai()->sum('biaya_ppn_user'),

            'totalDitarik' => $admin->penarikanDana()->where('status', 'Selesai')->sum('jumlah'),

            'riwayatPenarikan' => $admin->penarikanDana()->with('rekeningBank')->latest()
                ->paginate(10, ['*'], 'hal_penarikan')->withQueryString(),

            'rekeningBank' => $admin->rekeningBanks,

            'rincianPemasukan' => $admin->logKeuangan()
                ->with(['transaksi.user', 'penarikanDana'])
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(15, ['*'], 'hal_mutasi')->withQueryString(),
        ]);
    }

    public function storePenarikan(Request $request)
    {
        $adminId = Auth::guard('admin')->id();

        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:20000'],
            'rekening_bank_id' => [
                'required', 'integer',
                Rule::exists('rekening_bank', 'rekening_id')
                    ->where('rekeningable_id', $adminId)
                    ->where('rekeningable_type', Admin::class),
            ],
        ], [
            'rekening_bank_id.exists' => 'Rekening bank yang dipilih tidak valid.',
        ]);

        try {
            DB::transaction(function () use ($data, $adminId) {
                $jumlah = $data['jumlah'];
                $rekening = RekeningBank::lockForUpdate()->findOrFail($data['rekening_bank_id']);
                $admin = Admin::lockForUpdate()->findOrFail($adminId);

                // Diperiksa setelah saldo dikunci, supaya dua permintaan bersamaan tidak membuatnya minus.
                if ($jumlah > $admin->saldo_pemasukan) {
                    throw new AturanBisnisException('Jumlah penarikan melebihi saldo Anda yang tersedia.');
                }

                $admin->decrement('saldo_pemasukan', $jumlah);

                // Tambah Saldo Rekening (Simulasi Transfer)
                $rekening->increment('saldo', $jumlah);

                $penarikan = PenarikanDana::create([
                    'penarikanable_id' => $admin->admin_id,
                    'penarikanable_type' => Admin::class,
                    'rekening_bank_id' => $rekening->rekening_id,
                    'jumlah' => $jumlah,
                    'potongan_pajak' => 0, // SuperAdmin tidak kena pajak
                    'status' => 'Selesai',
                    'catatan_admin' => 'Penarikan oleh SuperAdmin.',
                ]);

                LogKeuangan::create([
                    'penerima_type' => Admin::class,
                    'penerima_id' => $admin->admin_id,
                    'penarikan_id' => $penarikan->penarikan_id,
                    'tipe' => 'penarikan_saldo',
                    'jumlah' => -$jumlah, // Minus karena uang keluar
                    'keterangan' => 'Penarikan ke ' . $rekening->nama_bank,
                ]);
            }, 3);
        } catch (AturanBisnisException $e) {
            return back()->withErrors(['jumlah' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.pemasukan.index')
            ->with('success', 'Penarikan dana sebesar ' . number_format($data['jumlah'], 0, ',', '.') . ' Poin berhasil.');
    }
}
