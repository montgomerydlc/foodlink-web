<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AkunService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Lupa kata sandi untuk pembeli. Permintaannya bisa dari aplikasi atau dari web,
 * tetapi kata sandi barunya selalu diisi di halaman web dari tautan email.
 */
class LupaSandiController extends Controller
{
    public function create()
    {
        return view('user.auth.lupa-sandi');
    }

    public function store(Request $request, AkunService $akun)
    {
        $request->validate(['email' => 'required|email|max:255']);
        $akun->kirimTautanReset($request->input('email'));

        return back()->with('success', AkunService::PESAN_TAUTAN_RESET);
    }

    public function edit(Request $request, string $token)
    {
        return view('user.auth.reset-sandi', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::broker('users')->reset($data, function (User $user, string $sandi) {
            $user->forceFill([
                'password_hash' => Hash::make($sandi),
                'remember_token' => Str::random(60),
            ])->save();

            // Siapa pun yang sedang memakai akun ini harus masuk lagi dengan sandi baru.
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            // Sengaja tidak membedakan email yang tidak terdaftar dari tautan yang salah.
            return back()->withInput($request->only('email'))->withErrors(['email' => __('passwords.token')]);
        }

        return redirect()->route('user.password.selesai');
    }

    public function selesai()
    {
        return view('user.auth.sandi-berhasil');
    }
}
