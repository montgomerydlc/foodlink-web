@extends('admin.layouts.app')

@section('title', 'Pengaturan Pajak & Biaya')

@php
    $kelompok = [
        [
            'judul' => 'Beban Pembeli',
            'ket' => 'Ditambahkan ke total bayar User (Aplikasi)',
            'ikon' => 'bi-wallet2',
            'warna' => 'primary',
            'isian' => [
                'biaya_ppn_persen' => ['satuan' => '%', 'step' => 'any', 'max' => 100, 'bantuan' => 'Dihitung dari harga produk setelah voucher. Dicatat sebagai titipan pajak, bukan pendapatan.'],
                'biaya_layanan_user' => ['satuan' => 'IDR', 'step' => 1, 'max' => 100000, 'bantuan' => 'Biaya tetap per pesanan. Pesanan gratis tidak dikenai biaya ini.'],
            ],
        ],
        [
            'judul' => 'Potongan Mitra',
            'ket' => 'Dipotong dari total penjualan Mitra (MDR)',
            'ikon' => 'bi-shop',
            'warna' => 'info',
            'isian' => [
                'biaya_mitra_persen' => ['satuan' => '%', 'step' => 'any', 'max' => 100, 'bantuan' => 'Persentase untuk setiap pesanan yang sudah diambil pembeli.'],
            ],
        ],
        [
            'judul' => 'Batas Pembayaran',
            'ket' => 'Berlaku untuk pesanan dan top up lewat Midtrans',
            'ikon' => 'bi-hourglass-split',
            'warna' => 'warning',
            'isian' => [
                'batas_bayar_menit' => ['satuan' => 'menit', 'step' => 1, 'min' => 5, 'max' => 1440, 'bantuan' => '1440 menit = 24 jam. Otomatis lebih pendek bila waktu ambil produknya berakhir lebih dulu. Stok baru berkurang setelah pembayaran diterima.'],
            ],
        ],
    ];
@endphp

@section('content')
    <!-- Header Halaman -->
    <div class="mb-4">
        <h2 class="h3 mb-1 text-gray-800 fw-bold">Pengaturan Sistem</h2>
        <p class="text-muted mb-0">Kelola besaran pajak, biaya layanan, potongan komisi, dan batas pembayaran.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.pengaturan.update') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="row g-4 mb-4">
            @foreach ($kelompok as $grup)
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                            <div class="d-flex align-items-center mb-2">
                                <div class="bg-{{ $grup['warna'] }} bg-opacity-10 text-{{ $grup['warna'] }} rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                                    <i class="bi {{ $grup['ikon'] }} fs-4"></i>
                                </div>
                                <div>
                                    <h5 class="mb-0 fw-bold text-dark">{{ $grup['judul'] }}</h5>
                                    <small class="text-muted">{{ $grup['ket'] }}</small>
                                </div>
                            </div>
                            <hr class="mb-0 mt-3 border-light">
                        </div>
                        <div class="card-body p-4">
                            @foreach ($grup['isian'] as $key => $isian)
                                <div class="mb-4">
                                    <label for="{{ $key }}" class="form-label fw-semibold text-secondary mb-2">{{ $settings[$key]->label }}</label>
                                    <div class="input-group input-group-lg shadow-none">
                                        <input type="number" id="{{ $key }}" name="settings[{{ $key }}]" class="form-control bg-light border-0"
                                               value="{{ old("settings.{$key}", $settings[$key]->value) }}"
                                               min="{{ $isian['min'] ?? 0 }}" max="{{ $isian['max'] }}" step="{{ $isian['step'] }}" required>
                                        <span class="input-group-text bg-white border-0 text-muted fw-bold">{{ $isian['satuan'] }}</span>
                                    </div>
                                    <div class="form-text mt-2"><i class="bi bi-info-circle me-1"></i>{{ $isian['bantuan'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Notifikasi Perubahan -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4 p-lg-5">
                <div class="row align-items-center">
                    <div class="col-md-5 mb-4 mb-md-0">
                        <h5 class="fw-bold text-dark mb-3">
                            <i class="bi bi-bell-fill text-warning me-2"></i> Notifikasi Perubahan
                        </h5>
                        <p class="text-muted mb-0 pe-md-4" style="font-size: 0.95rem;">
                            Setiap perubahan pada besaran pajak atau komisi <strong>WAJIB</strong> menyertakan keterangan. Pesan ini akan dikirimkan sebagai <em>broadcast</em> ke seluruh <strong>Inbox Mitra</strong> demi menjaga transparansi. Pesanan yang sudah dibuat tetap memakai biaya lama.
                        </p>
                    </div>
                    <div class="col-md-7">
                        <div class="mb-4">
                            <label for="keterangan_perubahan" class="form-label fw-semibold text-dark">Keterangan / Alasan Perubahan</label>
                            <textarea id="keterangan_perubahan" name="keterangan_perubahan" class="form-control bg-light border-0 rounded-3 p-3" rows="3" minlength="10" maxlength="1000" placeholder="Contoh: Mulai tanggal 1 Januari, PPN naik menjadi 12% sesuai regulasi pemerintah..." required>{{ old('keterangan_perubahan') }}</textarea>
                        </div>
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary btn-lg rounded-pill px-5 shadow-sm fw-medium d-inline-flex align-items-center">
                                <i class="bi bi-cloud-arrow-up-fill me-2 fs-5"></i> Simpan Perubahan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
