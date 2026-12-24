<?php

namespace App\Http\Controllers;

use App\Models\AnggotaTim;
use App\Models\DetailTransaksi;
use App\Models\Mitra;
use App\Models\Setting;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class WelcomeController extends Controller
{
    public function index()
    {
        $data = [
            'visitorCount' => 0,
            'mitraCount' => 0,
            'userCount' => 0,
            'makananDiselamatkan' => 0,
            'anggotaTim' => collect(),
        ];

        // Beranda harus tetap terbuka walaupun databasenya sedang bermasalah.
        try {
            $data['visitorCount'] = $this->catatKunjungan();
            $data['mitraCount'] = Cache::remember('beranda_mitra', 3600, fn () => Mitra::where('status_verifikasi', 'Verified')
                ->where('status_akun', 'Aktif')
                ->count());
            $data['userCount'] = Cache::remember('beranda_user', 3600, fn () => User::where('status_akun', 'Aktif')->count());
            $data['makananDiselamatkan'] = Cache::remember('beranda_makanan', 3600, fn () => (int) DetailTransaksi::whereHas(
                'transaksi',
                fn ($query) => $query->where('status_pemesanan', Transaksi::SELESAI)
            )->sum('jumlah'));
            $data['anggotaTim'] = AnggotaTim::orderBy('created_at')->get();
        } catch (Throwable $e) {
            Log::error('Data beranda gagal dimuat: ' . $e->getMessage());
        }

        return view('welcome', $data);
    }

    /** Dihitung setiap kali beranda dibuka. */
    private function catatKunjungan(): int
    {
        $baris = Setting::firstOrCreate(['key' => 'visitor_count'], ['label' => 'Jumlah Pengunjung', 'value' => '0']);
        $jumlah = (int) $baris->value + 1;
        $baris->update(['value' => (string) $jumlah]);

        return $jumlah;
    }
}
