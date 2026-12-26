<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Services\InsightMitraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InsightController extends Controller
{
    public function __invoke(Request $request, InsightMitraService $insight)
    {
        $mitra = Auth::guard('mitra')->user();
        $hari = (int) $request->query('hari');
        $hari = in_array($hari, InsightMitraService::PILIHAN_HARI, true) ? $hari : InsightMitraService::HARI_BAWAAN;

        $ringkasan = $insight->ringkasan($mitra, $hari);

        return view('mitra.insight', [
            'mitra' => $mitra,
            'r' => $ringkasan,
            'saran' => $insight->saran($mitra, $ringkasan),
            'pilihanHari' => InsightMitraService::PILIHAN_HARI,
        ]);
    }
}
