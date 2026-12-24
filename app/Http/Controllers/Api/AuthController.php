<?php
// app/Http/Controllers/Api/AuthController.php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\EmailBelumTerdaftar;
use App\Services\AkunService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const POLA_TELEPON = 'regex:/^\+?[0-9][0-9 \-]{7,18}$/';

    /**
     * Fitur 1: Register User
     * Endpoint: POST /api/register
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'nama_lengkap' => 'required|string|max:100',
            'email' => ['bail', 'required', 'string', 'email:rfc,filter', 'max:255', new EmailBelumTerdaftar],
            'password' => 'required|string|confirmed|min:8',
            // Aplikasi versi lama belum mengirim dua data ini.
            'nomor_telepon' => ['nullable', 'string', self::POLA_TELEPON, 'unique:users,nomor_telepon'],
            'jenis_kelamin' => 'nullable|in:Laki-laki,Perempuan',
        ]);

        $user = User::create([
            'nama_lengkap' => $data['nama_lengkap'],
            'email' => mb_strtolower($data['email']),
            'nomor_telepon' => $data['nomor_telepon'] ?? null,
            'jenis_kelamin' => $data['jenis_kelamin'] ?? null,
            'password_hash' => Hash::make($data['password']),
            'poin_reward' => 0,
            'status_akun' => 'Aktif',
        ]);

        return $this->denganToken($user->fresh(), 201);
    }

    /**
     * Fitur 1: Login User
     * Endpoint: POST /api/login
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = User::cariDenganSandi($data['email'], $data['password']);

        if (! $user) {
            return response()->json(['message' => 'Email atau Password salah'], 401);
        }
        if (! $user->akunAktif()) {
            return response()->json(['message' => $user->pesanTidakAktif()], 403);
        }

        return $this->denganToken($user, 200);
    }

    private function denganToken(User $user, int $status)
    {
        return response()->json([
            'user' => $user,
            'token' => $user->createToken('token-foodlink')->plainTextToken,
        ], $status);
    }

    /**
     * Mengirim tautan atur ulang kata sandi ke email
     * Endpoint: POST /api/forgot-password
     */
    public function lupaSandi(Request $request, AkunService $akun)
    {
        $data = $request->validate(['email' => 'required|string|email|max:255']);
        $akun->kirimTautanReset($data['email']);

        return response()->json(['message' => AkunService::PESAN_TAUTAN_RESET]);
    }

    /**
     * Logout User
     * Endpoint: POST /api/logout (Middleware auth:sanctum)
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil'], 200);
    }

    /**
     * Melihat profil user (termasuk poin)
     * Endpoint: GET /api/profile (Middleware auth:sanctum)
     */
    public function profile(Request $request)
    {
        return response()->json([
            'message' => 'Berhasil ambil data',
            'user' => $request->user(),
            'token' => null,
        ]);
    }

    /**
     * Endpoint: PUT /api/profile/update
     *
     * Mengganti email atau kata sandi wajib menyertakan kata sandi saat ini, supaya orang
     * yang memegang HP-nya sebentar tidak bisa mengambil alih akun.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'nama_lengkap' => 'sometimes|required|string|max:100',
            'jenis_kelamin' => 'sometimes|nullable|in:Laki-laki,Perempuan',
            'email' => ['sometimes', 'bail', 'required', 'string', 'email:rfc,filter', 'max:255', new EmailBelumTerdaftar($user->user_id)],
            // Nomor lama yang tidak diubah tidak diperiksa ulang formatnya.
            'nomor_telepon' => ['sometimes', 'nullable', 'string', 'max:20',
                Rule::when($request->input('nomor_telepon') !== $user->nomor_telepon, [
                    self::POLA_TELEPON,
                    Rule::unique('users', 'nomor_telepon')->ignore($user->user_id, 'user_id'),
                ])],
            'password' => 'sometimes|required|string|confirmed|min:8',
            'current_password' => 'sometimes|nullable|string',
        ]);

        $gantiEmail = isset($data['email']) && mb_strtolower($data['email']) !== mb_strtolower($user->email);
        $gantiSandi = isset($data['password']);

        if ($gantiEmail || $gantiSandi) {
            $this->pastikanSandiBenar($user, $data['current_password'] ?? null);
        }

        foreach (['nama_lengkap', 'jenis_kelamin', 'nomor_telepon'] as $kolom) {
            if (isset($data[$kolom])) {
                $user->{$kolom} = $data[$kolom];
            }
        }
        if ($gantiEmail) {
            $user->email = mb_strtolower($data['email']);
        }
        if ($gantiSandi) {
            $user->password_hash = Hash::make($data['password']);
        }

        $user->save();

        if ($gantiSandi) {
            // Perangkat lain yang masih memegang akun ini harus masuk lagi.
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'user' => $user->withoutRelations(),
            'token' => null,
        ]);
    }

    /**
     * Menghapus akun secara permanen
     * Endpoint: POST /api/profile/hapus
     */
    public function hapusAkun(Request $request, AkunService $akun)
    {
        $data = $request->validate(['password' => 'required|string']);
        $user = $request->user();

        $this->pastikanSandiBenar($user, $data['password'], 'password');
        $akun->hapus($user);

        return response()->json(['message' => 'Akun Anda sudah dihapus.']);
    }

    private function pastikanSandiBenar(User $user, ?string $sandi, string $field = 'current_password'): void
    {
        if ($sandi === null || $sandi === '') {
            throw ValidationException::withMessages([$field => 'Masukkan kata sandi saat ini untuk melanjutkan.']);
        }
        if (! Hash::check($sandi, $user->password_hash)) {
            throw ValidationException::withMessages([$field => 'Kata sandi saat ini salah.']);
        }
    }
}
