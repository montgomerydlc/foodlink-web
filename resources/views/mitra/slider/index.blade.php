@extends('mitra.layouts.app')
@section('title', 'Slider Beranda')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Slider Beranda</h3>
        <p class="text-muted mb-0">Promosikan toko Anda di beranda aplikasi pembeli. Setiap slider diperiksa admin dulu sebelum tampil.</p>
    </div>
    <a href="{{ route('mitra.slider.create') }}" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Ajukan Slider</a>
</div>

<div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4 mb-4">
    @forelse ($daftar as $slider)
        <x-kartu-slider :slider="$slider">
            <div class="d-flex gap-2">
                <a href="{{ route('mitra.slider.edit', $slider) }}" class="btn btn-sm btn-outline-success"><i class="fas fa-edit me-1"></i> {{ $slider->status === \App\Models\Slider::DITOLAK ? 'Perbaiki' : 'Edit' }}</a>
                <form action="{{ route('mitra.slider.destroy', $slider) }}" method="POST" data-konfirmasi="Hapus slider {{ $slider->judul }}?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash-alt me-1"></i> Hapus</button>
                </form>
            </div>
        </x-kartu-slider>
    @empty
        <div class="col-12 w-100 text-center text-muted py-5">
            <i class="fas fa-images fa-3x mb-3 opacity-50"></i>
            <p>Anda belum mengajukan slider.</p>
            <a href="{{ route('mitra.slider.create') }}" class="btn btn-primary">Ajukan Slider Pertama</a>
        </div>
    @endforelse
</div>

{{ $daftar->links() }}
@endsection
