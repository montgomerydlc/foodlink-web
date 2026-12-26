<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Slider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mitra mengajukan slider beranda. Baru tampil di aplikasi setelah disetujui SuperAdmin.
 */
class SliderController extends Controller
{
    public function index()
    {
        $daftar = Slider::where('mitra_id', $this->mitraId())->orderByDesc('slider_id')->paginate(20);

        return view('mitra.slider.index', compact('daftar'));
    }

    public function create()
    {
        if (Slider::antreanPenuh(Auth::guard('mitra')->user())) {
            return redirect()->route('mitra.slider.index')->with('error', $this->pesanPenuh());
        }

        return view('mitra.slider.form', ['slider' => new Slider]);
    }

    public function store(Request $request)
    {
        if (Slider::antreanPenuh(Auth::guard('mitra')->user())) {
            return redirect()->route('mitra.slider.index')->with('error', $this->pesanPenuh());
        }

        $data = $this->validasi($request, wajibGambar: true);
        (new Slider)->simpanIsi($data + ['mitra_id' => $this->mitraId(), 'status' => Slider::MENUNGGU], $request->file('gambar'));

        return redirect()->route('mitra.slider.index')->with('success', 'Slider berhasil diajukan. Tunggu persetujuan admin ya.');
    }

    public function edit(Slider $slider)
    {
        $this->pastikanMilikSendiri($slider);

        if ($this->tidakBisaDiajukanLagi($slider)) {
            return redirect()->route('mitra.slider.index')->with('error', $this->pesanPenuh());
        }

        return view('mitra.slider.form', compact('slider'));
    }

    /** Isi yang berubah harus diperiksa lagi, supaya persetujuan lama tidak dipakai untuk isi yang lain. */
    public function update(Request $request, Slider $slider)
    {
        $this->pastikanMilikSendiri($slider);

        if ($this->tidakBisaDiajukanLagi($slider)) {
            return redirect()->route('mitra.slider.index')->with('error', $this->pesanPenuh());
        }

        $data = $this->validasi($request, wajibGambar: false);
        $slider->simpanIsi($data + ['status' => Slider::MENUNGGU, 'catatan_admin' => null, 'diputuskan_pada' => null], $request->file('gambar'));

        return redirect()->route('mitra.slider.index')->with('success', 'Perubahan tersimpan dan diajukan lagi ke admin.');
    }

    public function destroy(Slider $slider)
    {
        $this->pastikanMilikSendiri($slider);

        $slider->delete();

        return redirect()->route('mitra.slider.index')->with('success', 'Slider berhasil dihapus.');
    }

    private function mitraId(): int
    {
        return Auth::guard('mitra')->id();
    }

    private function pastikanMilikSendiri(Slider $slider): void
    {
        abort_unless($slider->mitra_id === $this->mitraId(), 403, 'Anda tidak diizinkan melakukan aksi ini.');
    }

    /** Slider yang sedang menunggu boleh diubah terus, karena jumlah antreannya tidak bertambah. */
    private function tidakBisaDiajukanLagi(Slider $slider): bool
    {
        return $slider->status !== Slider::MENUNGGU && Slider::antreanPenuh(Auth::guard('mitra')->user());
    }

    private function pesanPenuh(): string
    {
        return 'Masih ada ' . Slider::MAKS_MENUNGGU . ' slider yang menunggu persetujuan. Tunggu keputusannya dulu, atau hapus salah satu.';
    }

    private function validasi(Request $request, bool $wajibGambar): array
    {
        return $request->validate([
            'judul' => 'required|string|max:100',
            'deskripsi' => 'required|string|max:' . Slider::MAKS_DESKRIPSI,
            'gambar' => [$wajibGambar ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);
    }
}
