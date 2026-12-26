@extends('mitra.layouts.app') {{-- Pastikan nama layout Anda benar --}}
@section('title', 'Edit Profil Saya')

@section('content')
<div class="container-fluid px-4">
    <h1 class="mt-4">Edit Profil Usaha</h1>
    <p class="text-muted mb-4">Perbarui informasi usaha dan detail akun Anda.</p>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-lg" role="alert">
            <strong>Oops! Ada kesalahan:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form action="{{ route('mitra.profile.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PATCH') {{-- Gunakan PATCH karena kita update data --}}

        <div class="row">
            {{-- Kolom Informasi Usaha --}}
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 rounded-lg">
                    <div class="card-header bg-light border-0">
                        <h5 class="mb-0">Informasi Usaha</h5>
                    </div>
                    <div class="card-body p-4">
                        {{-- Unggah Logo Mitra --}}
                        <div class="mb-4 text-center">
                            <label class="form-label d-block fw-bold">Logo Usaha</label>
                            <div class="mb-2">
                                @if($mitra->logo_mitra)
                                    <img src="{{ $mitra->urlLogo() }}" alt="Logo {{ $mitra->nama_mitra }}" class="img-thumbnail rounded-circle object-fit-cover shadow-sm" style="width: 120px; height: 120px;">
                                @else
                                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white shadow-sm" style="width: 120px; height: 120px; background-color: var(--foodlink-primary); font-size: 2.5rem;">
                                        {{ substr($mitra->nama_mitra, 0, 1) }}
                                    </div>
                                @endif
                            </div>
                            <input class="form-control form-control-sm w-75 mx-auto @error('logo_mitra') is-invalid @enderror" type="file" id="logo_mitra" name="logo_mitra" accept="image/jpeg,image/png">
                            <div class="form-text small">Rekomendasi rasio 1:1 (PNG, JPG, maksimal 2MB)</div>
                            @error('logo_mitra')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Foto header, tampil di bagian atas halaman toko pada aplikasi --}}
                        <div class="mb-4 text-center">
                            <label for="foto_header" class="form-label d-block fw-bold">Foto Header Toko</label>
                            @if ($mitra->foto_header)
                                <img src="{{ $mitra->urlHeader() }}" alt="Foto header {{ $mitra->nama_mitra }}" class="img-thumbnail object-fit-cover mb-2" style="width: 100%; max-width: 420px; aspect-ratio: 16 / 9;">
                            @endif
                            <input class="form-control form-control-sm w-75 mx-auto @error('foto_header') is-invalid @enderror" type="file" id="foto_header" name="foto_header" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text small">Suasana toko atau makanan andalan, rasio 16:9 (PNG, JPG, WEBP, maksimal 2MB)</div>
                            @error('foto_header')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <hr class="mb-4 opacity-75">

                        {{-- Input Nama Usaha --}}
                        <div class="mb-3">
                            <label for="nama_mitra" class="form-label">Nama Usaha / Mitra</label>
                            <input type="text" id="nama_mitra" name="nama_mitra" class="form-control @error('nama_mitra') is-invalid @enderror" value="{{ old('nama_mitra', $mitra->nama_mitra) }}" required>
                            @error('nama_mitra')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Input Email (Readonly) --}}
                        <div class="mb-3">
                            <label class="form-label">Email Bisnis (Tidak dapat diubah)</label>
                            <input type="email" class="form-control" value="{{ $mitra->email_bisnis }}" disabled readonly>
                        </div>

                        {{-- Input No Telp --}}
                        <div class="mb-3">
                            <label for="nomor_telepon" class="form-label">Nomor Telepon (PIC)</label>
                            <input type="text" id="nomor_telepon" name="nomor_telepon" class="form-control @error('nomor_telepon') is-invalid @enderror" value="{{ old('nomor_telepon', $mitra->nomor_telepon) }}" required>
                            @error('nomor_telepon')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Input Alamat --}}
                        <div class="mb-3">
                            <label for="alamat" class="form-label">Alamat Lengkap Usaha</label>
                            <textarea id="alamat" name="alamat" rows="3" class="form-control @error('alamat') is-invalid @enderror" required>{{ old('alamat', $mitra->alamat) }}</textarea>
                            @error('alamat')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        @include('partials.peta-lokasi')

                        {{-- Jam operasional, tampil di daftar toko aplikasi --}}
                        <div class="row">
                            @foreach (['jam_buka' => 'Jam Buka', 'jam_tutup' => 'Jam Tutup'] as $kolom => $label)
                                <div class="col-6 mb-3">
                                    <label for="{{ $kolom }}" class="form-label">{{ $label }}</label>
                                    <input type="time" id="{{ $kolom }}" name="{{ $kolom }}" class="form-control @error($kolom) is-invalid @enderror" value="{{ old($kolom, $mitra->$kolom) }}">
                                    @error($kolom)
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            @endforeach
                        </div>

                        {{-- Input Deskripsi --}}
                        <div class="mb-3">
                            <label for="deskripsi" class="form-label">Deskripsi Singkat Usaha</label>
                            <textarea id="deskripsi" name="deskripsi" rows="3" class="form-control @error('deskripsi') is-invalid @enderror">{{ old('deskripsi', $mitra->deskripsi) }}</textarea>
                            @error('deskripsi')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Dropdown Kategori --}}
                        <div class="mb-3">
                            <label for="kategori_usaha_id" class="form-label">Kategori Usaha</label>
                            <select id="kategori_usaha_id" name="kategori_usaha_id" class="form-select @error('kategori_usaha_id') is-invalid @enderror" required>
                                <option value="">-- Pilih Kategori --</option>
                                {{-- Pastikan variabel $kategoriUsaha dikirim dari controller --}}
                                @isset($kategoriUsaha)
                                    @foreach($kategoriUsaha as $kategori)
                                        <option value="{{ $kategori->kategori_usaha_id }}" {{ old('kategori_usaha_id', $mitra->kategori_usaha_id) == $kategori->kategori_usaha_id ? 'selected' : '' }}>
                                            {{ $kategori->nama_kategori }}
                                        </option>
                                    @endforeach
                                @endisset
                            </select>
                            @error('kategori_usaha_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- Kolom Ubah Password --}}
            <div class="col-lg-5">
                <div class="card shadow-sm border-0 rounded-lg">
                    <div class="card-header bg-light border-0">
                        <h5 class="mb-0">Ubah Password</h5>
                    </div>
                    <div class="card-body p-4">
                        <p class="text-muted small">Kosongkan semua field di bawah ini jika Anda tidak ingin mengubah password.</p>

                        {{-- Input Password Lama --}}
                        <div class="mb-3">
                            <label for="current_password" class="form-label">Password Saat Ini</label>
                            <input type="password" id="current_password" name="current_password" class="form-control @error('current_password') is-invalid @enderror">
                            @error('current_password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Input Password Baru --}}
                        <div class="mb-3">
                            <label for="new_password" class="form-label">Password Baru</label>
                            <input type="password" id="new_password" name="new_password" class="form-control @error('new_password') is-invalid @enderror">
                            @error('new_password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Input Konfirmasi Password Baru --}}
                        <div class="mb-3">
                            <label for="new_password_confirmation" class="form-label">Konfirmasi Password Baru</label>
                            <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tombol Simpan Utama --}}
        <div class="text-end mt-4 mb-4">
            <button type="submit" class="btn btn-primary btn-lg shadow-sm">
                <i class="fas fa-save me-2"></i>Simpan Perubahan Profil
            </button>
        </div>
    </form>
</div>
@endsection
