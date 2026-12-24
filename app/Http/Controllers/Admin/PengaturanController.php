<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Models\MitraNotifikasi;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PengaturanController extends Controller
{
    public function index()
    {
        // Pengaturan yang belum punya baris di database tidak akan muncul di formulir.
        Setting::lengkapiBiaya();

        $settings = Setting::whereIn('key', array_keys(config('foodlink.biaya')))->get()->keyBy('key');

        return view('admin.pengaturan.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'settings' => 'required|array',
            'settings.biaya_layanan_user' => 'required|integer|min:0|max:100000',
            'settings.biaya_ppn_persen' => 'required|numeric|min:0|max:100',
            'settings.biaya_mitra_persen' => 'required|numeric|min:0|max:100',
            'settings.batas_bayar_menit' => 'required|integer|min:5|max:1440',
            'keterangan_perubahan' => 'required|string|min:10|max:1000',
        ], [], [
            'settings.biaya_layanan_user' => 'biaya layanan',
            'settings.biaya_ppn_persen' => 'PPN',
            'settings.biaya_mitra_persen' => 'potongan mitra',
            'settings.batas_bayar_menit' => 'batas waktu pembayaran',
        ]);

        DB::transaction(function () use ($data) {
            Setting::lengkapiBiaya();

            // Hanya kunci yang dikenal yang boleh diubah lewat formulir ini.
            foreach (array_keys(config('foodlink.biaya')) as $key) {
                Setting::where('key', $key)->update(['value' => (string) $data['settings'][$key]]);
            }

            Mitra::query()->select('mitra_id')->chunkById(500, function ($mitras) use ($data) {
                MitraNotifikasi::insert($mitras->map(fn (Mitra $mitra) => [
                    'mitra_id' => $mitra->mitra_id,
                    'judul' => 'Pembaruan Kebijakan Pajak/Biaya',
                    'pesan' => $data['keterangan_perubahan'],
                    'is_read' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            }, 'mitra_id');
        });

        return redirect()->back()->with('success', 'Pengaturan berhasil diperbarui dan notifikasi dikirim ke seluruh mitra.');
    }
}
