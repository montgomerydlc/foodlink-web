@extends('admin.layouts.app')

@section('title', 'Edit User')

@section('content')
<h2 class="h3 mb-3 text-gray-800">Edit User: {{ $user->nama_lengkap }}</h2>

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ route('admin.users.update', $user->user_id) }}" method="POST" class="card border-0 shadow-sm rounded-3" style="max-width: 640px;">
    @csrf
    @method('PUT')
    {{-- Saldo saat halaman ini dibuka. Yang disimpan hanya selisihnya, supaya poin yang
         dibelanjakan user selagi Anda mengedit tidak kembali lagi. --}}
    <input type="hidden" name="poin_semula" value="{{ old('poin_semula', $user->poin_reward) }}">

    <div class="card-body">
        <div class="mb-3">
            <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
            <input type="text" name="nama_lengkap" id="nama_lengkap" class="form-control" value="{{ old('nama_lengkap', $user->nama_lengkap) }}" maxlength="255" required>
        </div>

        <div class="mb-3">
            <label for="nomor_telepon" class="form-label">Nomor Telepon</label>
            <input type="text" name="nomor_telepon" id="nomor_telepon" class="form-control" value="{{ old('nomor_telepon', $user->nomor_telepon) }}" maxlength="20">
        </div>

        <div class="mb-3">
            <label for="jenis_kelamin" class="form-label">Jenis Kelamin</label>
            <select name="jenis_kelamin" id="jenis_kelamin" class="form-select">
                <option value="">Belum diisi</option>
                @foreach (['Laki-laki', 'Perempuan'] as $pilihan)
                    <option value="{{ $pilihan }}" @selected(old('jenis_kelamin', $user->jenis_kelamin) === $pilihan)>{{ $pilihan }}</option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $user->email) }}" maxlength="255" required>
        </div>

        <div class="mb-3">
            <label for="poin_reward" class="form-label">Poin</label>
            <input type="number" name="poin_reward" id="poin_reward" class="form-control" value="{{ old('poin_reward', $user->poin_reward) }}" min="0" required>
            <div class="form-text">1 poin = Rp1 dan bisa dibelanjakan. Setiap perubahan tercatat di mutasi poin user beserta nama Anda.</div>
        </div>

        <div class="mb-3">
            <label for="password_hash" class="form-label">Password Baru</label>
            <input type="password" name="password_hash" id="password_hash" class="form-control" minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter">
            <div class="form-text">Kosongkan bila tidak ingin mengubah password. Bila diisi, user harus masuk ulang di semua perangkat.</div>
        </div>
    </div>

    <div class="card-footer bg-light">
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>

@endsection
