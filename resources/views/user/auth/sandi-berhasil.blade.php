@extends('user.layouts.auth')

@section('title', 'Kata Sandi Diperbarui')
@section('subjudul', 'Atur ulang kata sandi akun FoodLink Anda.')

@section('content')
    <div class="text-center">
        <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
        <h5 class="fw-bold">Kata Sandi Berhasil Diperbarui</h5>
        <p class="text-muted">Silakan buka kembali aplikasi FoodLink dan masuk dengan kata sandi baru Anda.</p>
        <a href="{{ route('welcome') }}" class="btn btn-light border">Ke Beranda FoodLink</a>
    </div>
@endsection
