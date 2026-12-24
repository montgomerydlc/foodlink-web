<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use App\Services\AkunService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ForgotPasswordController extends Controller
{
    // 1. Tampilkan Form Input Email
    public function showLinkRequestForm()
    {
        return view('mitra.auth.passwords.email');
    }

    // 2. Proses Kirim Link ke Email
    public function sendResetLinkEmail(Request $request)
    {
        $isi = $request->validate(['email_bisnis' => 'required|string|email']);

        // Kirim link menggunakan Broker 'mitra'
        $broker = Password::broker('mitra');
        $mitra = $broker->getUser($isi);

        try {
            $broker->sendResetLink($isi);
        } catch (Throwable $e) {
            // Tanpa ini, permintaan ulang dalam 60 detik dianggap sudah terkirim.
            $broker->deleteToken($mitra);
            Log::error('Email reset password mitra gagal dikirim: ' . $e->getMessage());

            return back()->withInput()->withErrors(['email_bisnis' => 'Email sedang tidak bisa dikirim. Silakan coba lagi beberapa saat lagi.']);
        }

        // Jawabannya sama untuk email yang tidak terdaftar, supaya halaman ini tidak bisa
        // dipakai mencari tahu usaha mana saja yang menjadi mitra.
        return back()->with('status', AkunService::PESAN_TAUTAN_RESET);
    }

    // 3. Tampilkan Form Reset Password (Setelah klik link email)
    public function showResetForm(Request $request, $token = null)
    {
        return view('mitra.auth.passwords.reset')->with(
        [
                'token' => $token,
                'email_bisnis' => $request->email
            ]
        );
    }

    // 4. Proses Update Password Baru
    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email_bisnis' => 'required|email',
            'password' => 'required|confirmed|min:8',
        ]);

        // Reset password menggunakan Broker 'mitra'
        $status = Password::broker('mitra')->reset(
            $request->only('email_bisnis', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password_hash' => Hash::make($password), // Sesuaikan nama kolom password di DB Anda
                    'remember_token' => Str::random(60), // "Ingat Saya" di perangkat lain ikut berakhir
                ])->save();
            }
        );

        if ($status == Password::PASSWORD_RESET) {
            return redirect()->route('mitra.login')->with('success', 'Password berhasil diubah! Silakan login.');
        }

        return back()
            ->withInput($request->only('email_bisnis'))
            // Sengaja tidak membedakan email yang tidak terdaftar dari tautan yang salah.
            ->withErrors(['email_bisnis' => __('passwords.token')]);
    }
}
