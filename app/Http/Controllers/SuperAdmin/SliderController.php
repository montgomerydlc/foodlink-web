<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Slider;
use App\Services\PersetujuanService;
use Illuminate\Http\Request;

/**
 * Slider beranda aplikasi: buatan SuperAdmin langsung tampil, buatan mitra diperiksa dulu di sini.
 */
class SliderController extends Controller
{
    public function index()
    {
        $slider = Slider::with('mitra:mitra_id,nama_mitra,status_akun')
            // Yang menunggu keputusan selalu di urutan teratas
            ->orderByRaw("CASE WHEN status = 'Menunggu' THEN 0 WHEN status = 'Disetujui' THEN 1 ELSE 2 END")
            ->orderBy('urutan')
            ->orderByDesc('slider_id')
            ->paginate(20);

        return view('superadmin.slider.index', ['daftar' => $slider, 'tampil' => Slider::tampil()->count()]);
    }

    public function create()
    {
        return view('superadmin.slider.form', ['slider' => new Slider(['aktif' => true, 'urutan' => 0])]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request, wajibGambar: true);
        (new Slider)->simpanIsi($data + ['status' => Slider::DISETUJUI, 'diputuskan_pada' => now()], $request->file('gambar'));

        return redirect()->route('admin.slider.index')->with('success', 'Slider berhasil ditambahkan. Aplikasi menampilkannya dalam beberapa menit.');
    }

    public function edit(Slider $slider)
    {
        return view('superadmin.slider.form', compact('slider'));
    }

    public function update(Request $request, Slider $slider)
    {
        $slider->simpanIsi($this->validasi($request, wajibGambar: false), $request->file('gambar'));

        return redirect()->route('admin.slider.index')->with('success', 'Slider berhasil diperbarui.');
    }

    public function putuskan(Request $request, Slider $slider, PersetujuanService $persetujuan)
    {
        $data = $request->validate([
            'keputusan' => 'required|in:setujui,tolak',
            'catatan_admin' => 'nullable|string|max:500|required_if:keputusan,tolak',
            'versi' => 'required|string',
        ], ['catatan_admin.required_if' => 'Tulis alasan penolakannya supaya mitra tahu apa yang perlu diperbaiki.']);

        $slider = $persetujuan->putuskan($slider, $data['keputusan'] === 'setujui', $data['catatan_admin'] ?? null, $data['versi']);

        return back()->with('success', "Slider \"{$slider->judul}\" " . ($slider->status === Slider::DISETUJUI ? 'disetujui. Aplikasi menampilkannya dalam beberapa menit.' : 'ditolak.'));
    }

    public function destroy(Slider $slider)
    {
        $slider->delete();

        return back()->with('success', 'Slider berhasil dihapus.');
    }

    private function validasi(Request $request, bool $wajibGambar): array
    {
        return $request->validate([
            'judul' => 'required|string|max:100',
            'deskripsi' => 'required|string|max:' . Slider::MAKS_DESKRIPSI,
            'gambar' => [$wajibGambar ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'urutan' => 'required|integer|min:0|max:999',
        ]) + ['aktif' => $request->boolean('aktif')];
    }
}
