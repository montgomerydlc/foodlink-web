<?php

use Illuminate\Support\Facades\Route;

// --- DAFTAR CONTROLLER ---
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\CronController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\MitraController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\TransaksiController;
use App\Http\Controllers\Api\UlasanController;
use App\Http\Controllers\Api\VoucherController;
use App\Http\Controllers\Api\WalletController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ========================================================================
// 1. RUTE PUBLIK (Tidak perlu login)
// ========================================================================

// Auth
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:daftar')->name('api.register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('api.login');
Route::post('/forgot-password', [AuthController::class, 'lupaSandi'])->middleware('throttle:lupa-sandi')->name('api.forgot-password');

// --- PRODUK ---
// 1. Rute Flashsale (TARUH PALING ATAS di bagian Produk)
Route::get('/produk/flashsale', [ProdukController::class, 'flashSale']);
Route::get('/produk/donasi', [ProdukController::class, 'produkDonasi']);

// 2. Daftar semua produk
Route::get('/produk', [ProdukController::class, 'index']);

// 3. Detail produk (Parameter dinamis ditaruh paling bawah agar tidak bentrok)
Route::get('/produk/{produk}', [ProdukController::class, 'show']);
Route::get('/produk/{id}/ulasan', [UlasanController::class, 'produk'])->whereNumber('id');

// --- BERANDA APLIKASI ---
Route::get('/slider', [BerandaController::class, 'slider']);
Route::get('/notifikasi', [BerandaController::class, 'notifikasi']);

// --- WEBHOOK MIDTRANS ---
// Kedua alamat ini mengarah ke penerima yang sama, yang mengenali sendiri pesanan atau top-up.
Route::post('/payment/webhook', MidtransWebhookController::class)->name('payment.webhook');
Route::match(['get', 'post'], '/transaksi/midtrans-callback', MidtransWebhookController::class)->name('midtrans.callback');

// --- PEKERJAAN HARIAN (dipanggil Vercel Cron, dilindungi CRON_SECRET) ---
Route::get('/cron/harian', CronController::class);


// ========================================================================
// 2. RUTE TERPROTEKSI (Wajib Login / Punya Token, akun tidak diblokir)
// ========================================================================
Route::middleware(['auth:sanctum', 'user.active'])->group(function () {

    // --- User Profile & Logout ---
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile/update', [AuthController::class, 'updateProfile'])->middleware('throttle:ubah-akun')->name('api.profile.update');
    Route::post('/profile/hapus', [AuthController::class, 'hapusAkun'])->middleware('throttle:ubah-akun')->name('api.profile.hapus');

    // --- Mitra / Toko ---
    // Mengambil daftar toko untuk ditampilkan di menu "Toko" Android
    Route::get('/mitra', [MitraController::class, 'index']);
    Route::get('/mitra/{id}', [MitraController::class, 'show'])->whereNumber('id');
    Route::get('/mitra/{id}/produk', [ProdukController::class, 'getByMitra'])->whereNumber('id');
    Route::get('/mitra/{id}/ulasan', [UlasanController::class, 'index'])->whereNumber('id');

    // --- Laporan toko dan produk ---
    Route::post('/laporan', [LaporanController::class, 'store'])->middleware('throttle:laporan')->name('api.laporan.store');

    // --- Wallet / Dompet (Top Up Poin) ---
    Route::post('/wallet/topup', [WalletController::class, 'requestTopup'])->middleware('throttle:checkout')->name('api.wallet.topup');
    Route::get('/wallet/topup', [WalletController::class, 'riwayatTopup']);
    Route::get('/wallet/topup/{topupId}', [WalletController::class, 'statusTopup']);
    Route::get('/wallet/mutasi', [WalletController::class, 'mutasi']);

    // --- Transaksi (Belanja) ---
    Route::post('/transaksi/hitung', [TransaksiController::class, 'hitung'])->name('api.transaksi.hitung');
    Route::middleware('throttle:checkout')->group(function () {
        Route::post('/transaksi/checkout', [TransaksiController::class, 'checkout'])->name('api.transaksi.checkout');
        Route::post('/transaksi/checkout-poin', [TransaksiController::class, 'checkoutPoin'])->name('api.transaksi.checkout-poin');
    });
    Route::get('/transaksi/history', [TransaksiController::class, 'riwayat']);
    Route::get('/transaksi/{kode_transaksi}', [TransaksiController::class, 'show']);
    Route::get('/transaksi/{kode_transaksi}/status', [TransaksiController::class, 'cekStatus']);
    Route::post('/transaksi/{kode_transaksi}/bayar-poin', [TransaksiController::class, 'bayarDenganPoin'])->name('api.transaksi.bayar-poin');
    Route::post('/transaksi/{kode_transaksi}/batal', [TransaksiController::class, 'batalkanTransaksi'])->name('api.transaksi.batal');
    Route::post('/transaksi/{kode_transaksi}/ulasan', [UlasanController::class, 'store'])->name('api.transaksi.ulasan');

    // --- Voucher ---
    Route::get('/vouchers', [VoucherController::class, 'index']);
    Route::post('/vouchers/cek', [VoucherController::class, 'cekVoucher'])->name('api.vouchers.cek');

});
