<?php

use Illuminate\Support\Facades\Route;

// --- CONTROLLER ADMIN ---
use App\Http\Controllers\Admin\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\AdminManagementController;
use App\Http\Controllers\Admin\MitraVerificationController;
use App\Http\Controllers\Admin\KategoriUsahaController;
use App\Http\Controllers\Admin\AlasanBlokirController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\PengaturanController;
use App\Http\Controllers\Mitra\BlokirController;
use App\Http\Controllers\Admin\PenyanggahanController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\SiaranController;

// --- CONTROLLER SUPER ADMIN (KHUSUS) ---
use App\Http\Controllers\SuperAdmin\PemasukanController as SuperPemasukanController;
use App\Http\Controllers\SuperAdmin\RekeningBankController as SuperRekeningController;
use App\Http\Controllers\SuperAdmin\ReviewPenarikanController;
use App\Http\Controllers\SuperAdmin\AuditLogController;
use App\Http\Controllers\SuperAdmin\SliderController as SuperSliderController;

// --- CONTROLLER MITRA ---
use App\Http\Controllers\Mitra\Auth\RegisterController;
use App\Http\Controllers\Mitra\Auth\AuthenticatedSessionController as MitraLoginController;
use App\Http\Controllers\Mitra\DashboardController as MitraDashboardController;
use App\Http\Controllers\Mitra\ProdukController;
use App\Http\Controllers\Mitra\BarterController;
use App\Http\Controllers\Mitra\ProfileController;
use App\Http\Controllers\Mitra\RiwayatTransaksiController;
use App\Http\Controllers\Mitra\PemasukanController as MitraPemasukanController;
use App\Http\Controllers\Mitra\RekeningBankController as MitraRekeningController;
use App\Http\Controllers\Mitra\ForgotPasswordController; // <-- Jangan lupa ini
use App\Http\Controllers\Mitra\VoucherController;
use App\Http\Controllers\Mitra\UlasanController;
use App\Http\Controllers\Mitra\InsightController;
use App\Http\Controllers\Mitra\SliderController as MitraSliderController;
use App\Http\Controllers\Mitra\SiaranController as MitraSiaranController;

// --- CONTROLLER UMUM ---
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Artisan;

// --- CONTROLLER USER (UMUM) ---
use App\Http\Controllers\User\Auth\RegisterController as UserRegisterController;
use App\Http\Controllers\User\Auth\LupaSandiController;

/*
|--------------------------------------------------------------------------
| RUTE UMUM (LANDING PAGE)
|--------------------------------------------------------------------------
*/
Route::get('/', [WelcomeController::class, 'index'])->name('welcome');
Route::view('/kebijakan-privasi', 'kebijakan-privasi')->name('kebijakan-privasi');

// Rute Publik untuk Gambar
Route::get('mitra/{id}/logo', [\App\Http\Controllers\Mitra\ProfileController::class, 'publicLogo'])->whereNumber('id')->name('mitra.logo.public');
Route::get('mitra/produk/{id}/image', [\App\Http\Controllers\Mitra\ProdukController::class, 'displayImage'])->whereNumber('id')->name('mitra.produk.image');

// Rute AI Chat (Frontend)
Route::get('/chat-ai', function () {
    return view('chat-ai');
})->name('chat.ai');
Route::post('/chat-ai/login', [\App\Http\Controllers\AIChatController::class, 'login'])->middleware('throttle:login')->name('chat.ai.login');
Route::post('/chat-ai/logout', [\App\Http\Controllers\AIChatController::class, 'logout'])->name('chat.ai.logout');

Route::post('/api/chat', [\App\Http\Controllers\AIChatController::class, 'chat'])->name('api.chat');
Route::get('/api/chat/limit', [\App\Http\Controllers\AIChatController::class, 'getLimitStatus'])->name('api.chat.limit');
Route::get('/api/chat/sessions', [\App\Http\Controllers\AIChatController::class, 'getSessions'])->name('api.chat.sessions');
Route::post('/api/chat/sessions', [\App\Http\Controllers\AIChatController::class, 'createSession'])->name('api.chat.sessions.create');
Route::get('/api/chat/history', [\App\Http\Controllers\AIChatController::class, 'getHistory'])->name('api.chat.history');

// Rute Pengguna Umum (Register)
Route::prefix('user')->name('user.')->group(function () {
    Route::middleware('guest:web')->group(function () {
        Route::get('register', [UserRegisterController::class, 'create'])->name('register');
        Route::post('register', [UserRegisterController::class, 'store'])->middleware('throttle:daftar')->name('register.store');
    });

    // Lupa kata sandi. Tautan di email dari aplikasi Android juga menuju ke sini.
    Route::get('forgot-password', [LupaSandiController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [LupaSandiController::class, 'store'])->middleware('throttle:lupa-sandi')->name('password.email');
    Route::get('reset-password/selesai', [LupaSandiController::class, 'selesai'])->name('password.selesai');
    Route::get('reset-password/{token}', [LupaSandiController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [LupaSandiController::class, 'update'])->middleware('throttle:login')->name('password.update');
});

/*
|--------------------------------------------------------------------------
| GRUP RUTE ADMIN
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {

    // 1. Rute Tamu (Belum Login)
    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    });

    // 2. Rute Terproteksi (Sudah Login)
    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        // Dashboard
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // --- KHUSUS SUPER ADMIN ---
        Route::middleware('role.admin:SuperAdmin')->group(function () {
            // Pengaturan Sistem (Pajak & Biaya). Menunya memang hanya tampil untuk SuperAdmin.
            Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
            Route::put('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');

            // Manajemen Admin Lain
            Route::resource('admins', AdminManagementController::class)->except(['show']);

            // Alasan Blokir
            Route::resource('alasan-blokir', AlasanBlokirController::class)->except(['show']);

            // Keuangan SuperAdmin
            Route::get('pemasukan', [SuperPemasukanController::class, 'index'])->name('pemasukan.index');
            Route::resource('rekening-bank', SuperRekeningController::class)->except(['create', 'show']);
            Route::post('pemasukan/tarik', [SuperPemasukanController::class, 'storePenarikan'])->name('pemasukan.tarik');

            // Review Penarikan Mitra
            Route::get('review-penarikan', [ReviewPenarikanController::class, 'index'])->name('review.penarikan.index');
            Route::patch('review-penarikan/{penarikan}', [ReviewPenarikanController::class, 'update'])->name('review.penarikan.update');
            
            // Anggota Tim (Dinamic Section Home)
            Route::resource('anggota-tim', \App\Http\Controllers\SuperAdmin\AnggotaTimController::class)->except(['show']);

            // Slider beranda aplikasi, termasuk persetujuan slider dari mitra
            Route::resource('slider', SuperSliderController::class)->except(['show']);
            Route::patch('slider/{slider}/putuskan', [SuperSliderController::class, 'putuskan'])->name('slider.putuskan');

            // Persetujuan notifikasi dari mitra
            Route::patch('siaran/{siaran}/putuskan', [SiaranController::class, 'putuskan'])->name('siaran.putuskan');
            Route::delete('siaran/{siaran}', [SiaranController::class, 'destroy'])->name('siaran.destroy');

            // Log Aktivitas / Audit Trail
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        });

        // --- ADMIN & SUPER ADMIN (BISA AKSES SEMUA INI) ---
        Route::middleware('role.admin:Admin,SuperAdmin')->group(function () {

            // Kategori Usaha (Saya gabungkan di sini agar tidak duplikat)
            Route::resource('kategori-usaha', KategoriUsahaController::class)->except(['show']);

            // Laporan pembeli tentang toko dan produk
            Route::get('laporan', [LaporanController::class, 'index'])->name('laporan.index');
            Route::put('laporan/{laporan}', [LaporanController::class, 'update'])->name('laporan.update');

            // Notifikasi ke ponsel pembeli
            Route::get('siaran', [SiaranController::class, 'index'])->name('siaran.index');
            Route::post('siaran', [SiaranController::class, 'store'])->name('siaran.store');

            // Penyanggahan
            Route::get('/penyanggahan', [PenyanggahanController::class, 'index'])->name('penyanggahan.index');
            Route::put('/penyanggahan/{sanggahan}', [PenyanggahanController::class, 'update'])->name('penyanggahan.update');
            // Bukti sanggahan disimpan terenkripsi dan hanya bisa dibuka lewat sini.
            Route::get('/penyanggahan/{sanggahan}/bukti/{urutan}', [PenyanggahanController::class, 'bukti'])->whereNumber('urutan')->name('penyanggahan.bukti');

            // Manajemen Mitra (Verifikasi & Blokir)
            Route::prefix('mitra')->name('mitra.')->group(function() {
                Route::get('/', [MitraVerificationController::class, 'index'])->name('index');
                Route::get('/{mitra}', [MitraVerificationController::class, 'show'])->name('show');
                Route::patch('/{mitra}/verify', [MitraVerificationController::class, 'verify'])->name('verify');
                Route::patch('/{mitra}/reject', [MitraVerificationController::class, 'reject'])->name('reject');
                Route::get('/{mitra}/edit', [MitraVerificationController::class, 'edit'])->name('edit'); // Opsional
                Route::put('/{mitra}', [MitraVerificationController::class, 'update'])->name('update'); // Opsional
                Route::patch('/{mitra}/block', [MitraVerificationController::class, 'block'])->name('block');
                Route::patch('/{mitra}/unblock', [MitraVerificationController::class, 'unblock'])->name('unblock');

                // Tambahan: Hapus Mitra (Hanya SuperAdmin sebaiknya, tapi ikuti role grup ini)
                Route::delete('/{mitra}', [MitraVerificationController::class, 'destroy'])->name('destroy');
            });

            // Manajemen Barter (Audit History) - Pindahkan ke sini agar Admin biasa bisa akses
            Route::prefix('barter')->name('barter.')->group(function() {
                Route::get('/', [\App\Http\Controllers\Admin\BarterController::class, 'index'])->name('index');
                Route::get('/{id}', [\App\Http\Controllers\Admin\BarterController::class, 'show'])->name('show');
            });

            // Manajemen User
            Route::prefix('users')->name('users.')->group(function() {
                Route::get('/', [UserManagementController::class, 'index'])->name('index');
                Route::get('/{user}/edit', [UserManagementController::class, 'edit'])->name('edit');
                Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
                Route::patch('/{user}/block', [UserManagementController::class, 'block'])->name('block');
                Route::patch('/{user}/unblock', [UserManagementController::class, 'unblock'])->name('unblock');
            });
        });
    });
});

/*
|--------------------------------------------------------------------------
| GRUP RUTE MITRA
|--------------------------------------------------------------------------
*/
Route::prefix('mitra')->name('mitra.')->group(function () {

    // 1. Rute Tamu Mitra (Login, Register, Lupa Password) - [INI YANG ANDA KURANG]
    Route::middleware('guest:mitra')->group(function () {
        Route::get('akun-diblokir', [BlokirController::class, 'publicIndex'])->name('blokir.public');

    // Menangani pengiriman data sanggahan (POST) - MENGATASI ERROR mitra.blokir.public.store
        Route::post('akun-diblokir', [BlokirController::class, 'publicStore'])->middleware('throttle:sanggahan')->name('blokir.public.store');

        // Login
        Route::get('login', [MitraLoginController::class, 'create'])->name('login');
        Route::post('login', [MitraLoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

        // Register
        Route::get('register', [RegisterController::class, 'create'])->name('register');
        Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:daftar')->name('register.store');

        // Lupa Password (Yang baru kita buat)
        Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
        Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:lupa-sandi')->name('password.email');
        Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
        Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->middleware('throttle:login')->name('password.update');
    });

    // 2. Rute Mitra Terproteksi (Wajib Login & Akun Aktif)
    Route::middleware(['auth:mitra', 'mitra.active'])->group(function () {
        Route::post('logout', [MitraLoginController::class, 'destroy'])->name('logout');
        Route::get('dashboard', [MitraDashboardController::class, 'index'])->name('dashboard');

        // Edit Profil (mitra yang ditolak pun bisa memperbaiki datanya)
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('profile/logo', [ProfileController::class, 'displayLogo'])->name('profile.logo');

        // 3. Fitur berjualan: hanya untuk mitra yang sudah diverifikasi admin
        Route::middleware('mitra.verified')->group(function () {

            // Insight penjualan dan saran
            Route::get('insight', InsightController::class)->name('insight');

            // Slider beranda dan notifikasi, tampil ke pembeli setelah disetujui SuperAdmin
            Route::resource('slider', MitraSliderController::class)->except(['show']);
            Route::resource('siaran', MitraSiaranController::class)->only(['index', 'store', 'destroy']);

            // Manajemen Produk
            Route::get('produk/rekomendasi-harga', [ProdukController::class, 'rekomendasiHarga'])->name('produk.rekomendasi-harga');
            Route::resource('produk', ProdukController::class)->except(['show']);
            Route::patch('produk/{produk}/publish', [ProdukController::class, 'publish'])->name('produk.publish');
            Route::patch('produk/{produk}/unpublish', [ProdukController::class, 'unpublish'])->name('produk.unpublish');

            // Barter
            Route::prefix('barter')->name('barter.')->group(function () {
                Route::get('/', [BarterController::class, 'index'])->name('index');
                Route::get('ajukan/{produk}', [BarterController::class, 'create'])->name('create');
                Route::post('ajukan/{produk}', [BarterController::class, 'store'])->name('store');
                Route::get('inbox', [BarterController::class, 'inbox'])->name('inbox');
                Route::patch('{barter}/accept', [BarterController::class, 'accept'])->name('accept');
                Route::patch('{barter}/reject', [BarterController::class, 'reject'])->name('reject');
                Route::patch('{barter}/cancel', [BarterController::class, 'cancel'])->name('cancel');
            });

            // Riwayat Transaksi & Pesanan
            Route::get('riwayat-transaksi', [RiwayatTransaksiController::class, 'index'])->name('riwayat.index');
            Route::get('pesanan', [RiwayatTransaksiController::class, 'index2'])->name('pesanan.index');

            // Aksi Transaksi
            Route::patch('riwayat-transaksi/{id}/konfirmasi', [RiwayatTransaksiController::class, 'konfirmasi'])->whereNumber('id')->name('riwayat.konfirmasi');
            Route::patch('riwayat-transaksi/{id}/batalkan', [RiwayatTransaksiController::class, 'batalkan'])->whereNumber('id')->name('riwayat.batalkan');

            // Export Excel
            Route::get('riwayat-transaksi/export/excel', [RiwayatTransaksiController::class, 'exportExcel'])->name('riwayat.export.excel');

            // Ulasan dari pembeli
            Route::get('ulasan', [UlasanController::class, 'index'])->name('ulasan.index');

            // Voucher Mitra
            Route::resource('voucher', VoucherController::class)->except(['show']);

            // Keuangan Mitra
            Route::get('pemasukan', [MitraPemasukanController::class, 'index'])->name('pemasukan.index');
            Route::resource('rekening-bank', MitraRekeningController::class)->except(['create', 'show']);
            Route::post('pemasukan/tarik', [MitraPemasukanController::class, 'storePenarikan'])->name('pemasukan.tarik');
        });
    });
});
