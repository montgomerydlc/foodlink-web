<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nilai awal biaya
    |--------------------------------------------------------------------------
    |
    | Dipakai hanya bila barisnya belum ada di tabel "settings". Nilai yang
    | berlaku diatur SuperAdmin lewat menu Pengaturan.
    |
    */

    'biaya' => [
        'biaya_layanan_user' => ['label' => 'Biaya Layanan User (Rp)', 'nilai' => '1000'],
        'biaya_ppn_persen' => ['label' => 'PPN (%)', 'nilai' => '11'],
        'biaya_mitra_persen' => ['label' => 'Potongan Biaya Mitra (%)', 'nilai' => '5'],
        'batas_bayar_menit' => ['label' => 'Batas Waktu Pembayaran (menit)', 'nilai' => '1440'],
    ],

    // Jeda sebelum pesanan yang lewat batas bayar dibatalkan, memberi waktu
    // notifikasi Midtrans yang terlambat beberapa menit untuk sampai.
    'toleransi_batas_bayar_menit' => 10,

    'topup' => [
        'minimal' => 10000,
        'maksimal' => 10000000,
    ],

    // Batas isi daftar produk, toko, dan voucher yang dikirim ke aplikasi dalam satu permintaan.
    'maks_daftar' => 300,

    // Kunci untuk /api/cron/harian. Vercel mengirimnya otomatis bila env CRON_SECRET diisi.
    'cron_secret' => env('CRON_SECRET'),

    // Password akun "superadmin" saat db:seed pertama kali. Kosong berarti dibuat acak.
    'superadmin_password' => env('SUPERADMIN_PASSWORD'),

    'ai' => [
        'pesan_harian_member' => 50,
        'pesan_harian_tamu' => 15,
        'pesan_harian_ip' => 150, // gabungan semua tamu dari satu jaringan
        'pesan_per_menit' => 10,
    ],

];
