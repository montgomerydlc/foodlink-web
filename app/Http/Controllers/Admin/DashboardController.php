<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

// --- TAMBAHKAN DUA BARIS INI ---
use App\Models\Mitra;
use App\Models\User;
// ---------------------------------

class DashboardController extends Controller
{
    public function index()
    {
        // Ambil data untuk statistik
        $jumlahUser = User::where('status_akun', '!=', 'Dihapus')->count();
        $jumlahMitra = Mitra::count();
        $mitraPending = Mitra::where('status_verifikasi', 'Pending')->count();

        return view('admin.dashboard', compact('jumlahUser', 'jumlahMitra', 'mitraPending'));
    }
}
