@extends('user.layouts.auth')

@section('title', 'Lupa Kata Sandi')
@section('subjudul', 'Atur ulang kata sandi akun FoodLink Anda.')

@section('content')
    <div class="text-center mb-4">
        <h5 class="fw-bold">Lupa Kata Sandi?</h5>
        <p class="text-muted small">Masukkan email akun Anda, kami akan mengirimkan tautan untuk membuat kata sandi baru.</p>
    </div>

    <form method="POST" action="{{ route('user.password.email') }}">
        @csrf
        <div class="form-floating mb-4">
            <input type="email" class="form-control @error('email') is-invalid @enderror"
                   id="email" name="email" value="{{ old('email') }}"
                   required autofocus autocomplete="email" placeholder="Email">
            <label for="email">Email</label>
            @error('email')
                <div class="invalid-feedback small">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid">
            <button type="submit" class="btn btn-primary">Kirim Tautan</button>
        </div>
    </form>
@endsection
