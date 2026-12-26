@extends('mitra.layouts.app')
@section('title', $slider->exists ? 'Edit Slider' : 'Ajukan Slider')

@section('content')
<div class="card">
    <div class="card-body p-4">
        <h3 class="fw-bold text-dark mb-3">{{ $slider->exists ? 'Edit Slider' : 'Ajukan Slider' }}</h3>

        @if ($slider->catatan_admin)
            <div class="alert alert-warning"><strong>Catatan admin:</strong> {{ $slider->catatan_admin }}</div>
        @endif
        @if ($slider->status === \App\Models\Slider::DISETUJUI && $slider->aktif)
            <div class="alert alert-info">Slider ini sedang tampil. Setelah diubah, slider hilang dulu dari aplikasi sampai admin menyetujui isi barunya.</div>
        @endif

        <form action="{{ $slider->exists ? route('mitra.slider.update', $slider) : route('mitra.slider.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @if ($slider->exists)
                @method('PUT')
            @endif

            @include('partials.isian-slider')

            <div class="d-flex justify-content-end gap-2 border-top pt-3">
                <a href="{{ route('mitra.slider.index') }}" class="btn btn-light border">Batal</a>
                <button type="submit" class="btn btn-primary">Ajukan ke Admin</button>
            </div>
        </form>
    </div>
</div>
@endsection
