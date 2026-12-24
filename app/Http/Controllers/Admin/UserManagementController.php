<?php
// app/Http/Controllers/Admin/UserManagementController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AlasanBlokirOption;
use App\Models\MutasiPoin;
use App\Models\User;
use App\Rules\EmailBelumTerdaftar;
use App\Services\PoinService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserManagementController extends Controller
{
    /**
     * Menampilkan daftar semua user (pelanggan).
     */
    public function index(Request $request)
    {
        $cari = trim((string) $request->query('cari', ''));

        $users = User::where('status_akun', '!=', 'Dihapus')
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('nama_lengkap', "%{$cari}%")
                ->orWhereLike('email', "%{$cari}%")
                ->orWhereLike('nomor_telepon', "%{$cari}%")))
            ->orderBy('nama_lengkap')
            ->orderBy('user_id')
            ->paginate(20)
            ->withQueryString();

        $alasanBlokirOptions = AlasanBlokirOption::orderBy('alasan_text')->get();

        return view('admin.users.index', compact('users', 'alasanBlokirOptions'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user, PoinService $poin)
    {
        $data = $request->validate([
            'nama_lengkap' => 'required|string|max:255',
            'nomor_telepon' => 'nullable|string|max:20',
            'jenis_kelamin' => 'nullable|in:Laki-laki,Perempuan',
            'email' => ['bail', 'required', 'email:rfc,filter', 'max:255', new EmailBelumTerdaftar($user->user_id)],
            'poin_reward' => 'required|integer|min:0|max:2000000000',
            'poin_semula' => 'required|integer',
            'password_hash' => 'nullable|string|min:8',
        ]);

        DB::transaction(function () use ($data, $user, $poin) {
            $user = User::lockForUpdate()->findOrFail($user->user_id);

            $user->fill(Arr::only($data, ['nama_lengkap', 'nomor_telepon', 'jenis_kelamin']));
            $user->email = mb_strtolower($data['email']);

            if (! empty($data['password_hash'])) {
                $user->password_hash = Hash::make($data['password_hash']);
                $user->tokens()->delete();
            }

            $user->save();

            // Yang diterapkan adalah selisihnya. Bila angkanya langsung ditimpa, poin yang
            // dibelanjakan user selagi form ini terbuka akan muncul kembali.
            $selisih = $data['poin_reward'] - $data['poin_semula'];
            $poin->ubah($user, $selisih, MutasiPoin::PENYESUAIAN, null, 'Penyesuaian oleh admin ' . Auth::guard('admin')->user()->nama_lengkap);
        }, 3);

        return redirect()->route('admin.users.index')
            ->with('success', 'Data user berhasil diperbarui.');
    }

    public function block(Request $request, User $user)
    {
        $request->validate(
            [
                'alasan_blokir_id' => 'required|integer|exists:alasan_blokir_options,alasan_id'
            ],
            [
                'alasan_blokir_id.required' => 'Anda harus memilih alasan pemblokiran.'
            ]
        );

        // Cari alasan berdasarkan ID
        $alasan = AlasanBlokirOption::find($request->alasan_blokir_id);

        $user->update([
            'status_akun' => 'Diblokir', // Gunakan 'Diblokir' agar konsisten
            'alasan_blokir' => $alasan->alasan_text, // Simpan 'alasan_text' (sesuai Model Anda)
        ]);

        // Hapus semua token login API user tersebut
        $user->tokens()->delete();

        return redirect()->route('admin.users.index')
                         ->with('success', 'User ' . $user->nama_lengkap . ' berhasil diblokir.');
    }

    /**
     * Membuka blokir akun user.
     */
    public function unblock(User $user)
    {
        $user->update([
            'status_akun' => 'Aktif', // Gunakan 'Aktif' agar konsisten
            'alasan_blokir' => null,
        ]);

        return redirect()->route('admin.users.index')
                         ->with('success', 'Blokir user ' . $user->nama_lengkap . ' berhasil dibuka.');
    }
}
