<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\AuditLog;

class AuditLogController extends Controller
{
    /**
     * Tampilkan riwayat audit.
     */
    public function index(Request $request)
    {
        $query = AuditLog::query();

        // Filter berdasarkan method jika ada
        if ($request->filled('method')) {
            // Tombol simpan bisa tercatat sebagai PUT atau PATCH, tergantung formulirnya.
            $metode = $request->query('method');
            $query->whereIn('method', $metode === 'PUT' ? ['PUT', 'PATCH'] : [$metode]);
        }

        // Filter berdasarkan tipe user
        if ($request->filled('user_type')) {
            // Pembeli yang memakai aplikasi tercatat sebagai "User (API)".
            $jenis = $request->query('user_type');
            $query->whereIn('user_type', $jenis === 'User' ? ['User', 'User (API)'] : [$jenis]);
        }

        // Filter pencarian teks
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLike('user_name', "%{$search}%")
                  ->orWhereLike('action', "%{$search}%")
                  ->orWhereLike('route_url', "%{$search}%");
            });
        }

        // Urutkan dari yang terbaru
        $logs = $query->latest()->paginate(20)->withQueryString();

        return view('admin.audit_logs.index', compact('logs'));
    }

    /**
     * Tampilkan detail (opsional jika butuh popup modal payload besar)
     */
    public function show($id)
    {
        $log = AuditLog::findOrFail($id);
        return response()->json($log);
    }
}
