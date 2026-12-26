<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\KategoriUsaha; // <-- Pastikan ini ada
use App\Models\Mitra;
use App\Support\Berkas;
use App\Support\GambarBase64;
use App\Support\LokasiToko;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password; // <-- Rules password Laravel
// Hapus alias PasswordBroker karena tidak bentrok

class ProfileController extends Controller
{
    /**
     * Tampilkan form edit profil mitra.
     */
    public function edit()
    {
        $mitra = Auth::guard('mitra')->user();
        $kategoriUsaha = KategoriUsaha::orderBy('nama_kategori')->get();
        // Pastikan nama view di sini TEPAT 'mitra.profile.edit'
        return view('mitra.profile.edit', compact('mitra', 'kategoriUsaha'));
    }

    /**
     * Update profil mitra.
     */
    public function update(Request $request)
    {
        $mitra = Auth::guard('mitra')->user();

        $validated = $request->validate([
            'nama_mitra' => ['required', 'string', 'max:255'],
            // Email tidak diubah di sini, biasanya proses terpisah
            'nomor_telepon' => ['required', 'string', 'max:20'],
            'alamat' => ['required', 'string'],
            'deskripsi' => ['nullable', 'string'],
            'jam_buka' => ['nullable', 'required_with:jam_tutup', 'date_format:H:i'],
            'jam_tutup' => ['nullable', 'required_with:jam_buka', 'date_format:H:i'],
            'kategori_usaha_id' => ['required', 'integer', 'exists:kategori_usaha,kategori_usaha_id'], // Wajib diisi mitra
            'logo_mitra' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'], // Validasi file gambar logo
            'foto_header' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            ...LokasiToko::aturan(),

            // Cara validasi password yang lebih benar:
            'current_password' => ['nullable', 'required_with:new_password', function ($attribute, $value, $fail) use ($mitra) {
                if (!Hash::check($value, $mitra->password_hash)) {
                    $fail('Password saat ini yang Anda masukkan salah.');
                }
            }],
            'new_password' => ['nullable', 'confirmed', Password::min(8)],
        ], [
            // Pesan error custom (opsional)
            'new_password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        // Update data dasar
        $mitra->nama_mitra = $validated['nama_mitra'];
        $mitra->nomor_telepon = $validated['nomor_telepon'];
        $mitra->alamat = $validated['alamat'];
        $mitra->deskripsi = $validated['deskripsi'] ?? $mitra->deskripsi; // Tetap pakai deskripsi lama jika kosong
        $mitra->jam_buka = $validated['jam_buka'] ?? null;
        $mitra->jam_tutup = $validated['jam_tutup'] ?? null;
        $mitra->kategori_usaha_id = $validated['kategori_usaha_id'];
        // Titik yang sudah ada tidak hilang hanya karena petanya gagal dimuat di browser mitra.
        if (isset($validated['latitude'], $validated['longitude'])) {
            $mitra->fill(['latitude' => $validated['latitude'], 'longitude' => $validated['longitude']]);
        }

        // Proses unggah Logo Mitra jika ada
        $logoLama = null;
        if ($request->hasFile('logo_mitra')) {
            $logoLama = $mitra->logo_mitra;
            // Simpan gambar menggunakan disk default (S3 jika diset di env)
            $mitra->logo_mitra = $request->file('logo_mitra')->store('mitra/logo');
        }

        $headerLama = null;
        if ($request->hasFile('foto_header')) {
            $headerLama = $mitra->foto_header;
            $mitra->foto_header = $request->file('foto_header')->store('mitra/header');
        }

        // Update password hanya jika new_password diisi DAN validasi current_password lolos
        if ($request->filled('new_password') && $request->filled('current_password') && Hash::check($request->current_password, $mitra->password_hash)) {
             $mitra->password_hash = Hash::make($validated['new_password']);
        } elseif ($request->filled('new_password') && !$request->filled('current_password')) {
            // Jika password baru diisi tapi password lama kosong, kembalikan error
            return back()->withErrors(['current_password' => 'Password saat ini wajib diisi untuk mengubah password.'])->withInput();
        }
         // Jika current_password salah, validasi bawaan sudah menanganinya

        $mitra->save();

        // Berkas lama baru dihapus setelah penggantinya tersimpan.
        Berkas::hapus($logoLama);
        Berkas::hapus($headerLama);

        return back()->with('success', 'Profil berhasil diperbarui!');
    }

    /**
     * Menampilkan logo mitra yang sedang login
     */
    public function displayLogo()
    {
        return $this->logo(Auth::guard('mitra')->user());
    }

    /**
     * Menampilkan logo mitra (Publik untuk API/Android)
     */
    public function publicLogo(int $id)
    {
        return $this->logo(Mitra::findOrFail($id));
    }

    private function logo(Mitra $mitra)
    {
        $logo = (string) $mitra->logo_mitra;

        if (str_starts_with($logo, 'data:')) {
            return GambarBase64::respons($logo) ?? abort(404);
        }

        return $logo === '' ? abort(404) : redirect(Storage::url($logo));
    }
}
