@extends('user.layouts.auth')

@section('title', 'Buat Kata Sandi Baru')
@section('subjudul', 'Atur ulang kata sandi akun FoodLink Anda.')

@section('content')
    <div class="text-center mb-4">
        <h5 class="fw-bold">Buat Kata Sandi Baru</h5>
        <p class="text-muted small">Setelah disimpan, Anda perlu masuk ulang di aplikasi dengan kata sandi baru.</p>
    </div>

    <form method="POST" action="{{ route('user.password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="form-floating mb-3">
            <input type="email" class="form-control @error('email') is-invalid @enderror"
                   id="email" name="email" value="{{ old('email', $email) }}"
                   required readonly autocomplete="email" placeholder="Email">
            <label for="email">Email</label>
            @error('email')
                <div class="invalid-feedback small">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-floating mb-3">
            <input type="password" class="form-control @error('password') is-invalid @enderror"
                   id="password" name="password" minlength="8" required autofocus autocomplete="new-password" placeholder="Kata Sandi Baru">
            <label for="password">Kata Sandi Baru (minimal 8 karakter)</label>
            @error('password')
                <div class="invalid-feedback small">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-floating mb-4">
            <input type="password" class="form-control"
                   id="password_confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password" placeholder="Ulangi Kata Sandi">
            <label for="password_confirmation">Ulangi Kata Sandi Baru</label>
        </div>

        <div class="d-grid">
            <button type="submit" class="btn btn-primary">Simpan Kata Sandi</button>
        </div>
    </form>
@endsection
