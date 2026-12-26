@extends('admin.layouts.app')

@section('title', $slider->exists ? 'Edit Slider' : 'Tambah Slider')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">{{ $slider->exists ? 'Edit Slider' : 'Tambah Slider' }}</h2>
        <a href="{{ route('admin.slider.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <form action="{{ $slider->exists ? route('admin.slider.update', $slider) : route('admin.slider.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if ($slider->exists)
                    @method('PUT')
                @endif

                @include('partials.isian-slider')

                <div class="mb-3" style="max-width: 240px;">
                    <label for="urutan" class="form-label fw-bold">Nomor Urut</label>
                    <input type="number" id="urutan" name="urutan" min="0" max="999" class="form-control @error('urutan') is-invalid @enderror" value="{{ old('urutan', $slider->urutan) }}" required>
                    <div class="form-text">Angka terkecil tampil paling depan.</div>
                    @error('urutan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="form-check form-switch mb-4">
                    <input type="checkbox" class="form-check-input" id="aktif" name="aktif" value="1" @checked(old('_token') ? old('aktif') : $slider->aktif)>
                    <label for="aktif" class="form-check-label">Tampilkan di aplikasi</label>
                </div>

                <div class="d-flex justify-content-end gap-2 border-top pt-3">
                    <a href="{{ route('admin.slider.index') }}" class="btn btn-light border">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endsection
