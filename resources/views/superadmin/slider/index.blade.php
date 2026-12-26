@extends('admin.layouts.app')

@section('title', 'Slider Beranda')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h3 mb-1 text-gray-800">Slider Beranda Aplikasi</h2>
            <p class="text-muted mb-0">
                {{ $tampil }} slider siap tampil. Aplikasi menampilkan paling banyak {{ config('foodlink.maks_slider') }}, mulai dari nomor urut terkecil.
            </p>
        </div>
        <a href="{{ route('admin.slider.create') }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Tambah Slider</a>
    </div>

    @include('partials.galat')

    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4 mb-4">
        @forelse ($daftar as $slider)
            <x-kartu-slider :slider="$slider">
                <p class="small text-muted mb-2">
                    {{ $slider->mitra ? "Dari {$slider->mitra->nama_mitra}" : 'Dari FoodLink' }}
                    &middot; urutan {{ $slider->urutan }} &middot; {{ $slider->created_at->translatedFormat('d M Y') }}
                    @if ($slider->mitra?->status_akun === 'Diblokir')
                        <span class="badge bg-danger">Diblokir</span>
                    @endif
                </p>

                @if ($slider->status === \App\Models\Slider::MENUNGGU)
                    @include('admin._keputusan', ['aksi' => route('admin.slider.putuskan', $slider), 'versi' => $slider->versi()])
                @else
                    <div class="d-flex gap-2">
                        <a href="{{ route('admin.slider.edit', $slider) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i> Edit</a>
                        <form action="{{ route('admin.slider.destroy', $slider) }}" method="POST" data-konfirmasi="Hapus slider {{ $slider->judul }}?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash-alt me-1"></i> Hapus</button>
                        </form>
                    </div>
                @endif
            </x-kartu-slider>
        @empty
            <div class="col-12 w-100 text-center text-muted py-5">
                <i class="fas fa-images fa-3x mb-3 opacity-50"></i>
                <p class="mb-0">Belum ada slider. Selama kosong, aplikasi menampilkan gambar bawaannya.</p>
            </div>
        @endforelse
    </div>

    {{ $daftar->links() }}
@endsection
