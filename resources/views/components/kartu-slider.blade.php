{{-- Satu slider beranda. Isi slot-nya tombol yang berbeda untuk SuperAdmin dan mitra. --}}
@props(['slider'])
<div class="col">
    <div class="card h-100 overflow-hidden">
        <div class="ratio ratio-16x9 bg-light">
            <img src="{{ $slider->urlGambar() }}" alt="{{ $slider->judul }}" loading="lazy" class="object-fit-cover">
        </div>
        <div class="card-body d-flex flex-column">
            <div class="d-flex flex-wrap gap-1 mb-2">
                @include('partials.status-persetujuan', ['status' => $slider->status])
                @unless ($slider->aktif)
                    <span class="badge bg-secondary">Disembunyikan</span>
                @endunless
            </div>
            <h6 class="fw-bold text-dark text-break mb-1">{{ $slider->judul }}</h6>
            <p class="small text-muted text-break overflow-auto" style="white-space: pre-wrap; max-height: 7.5rem;">{{ $slider->deskripsi }}</p>
            @if ($slider->catatan_admin)
                <p class="small text-break mb-3"><strong>Catatan admin:</strong> {{ $slider->catatan_admin }}</p>
            @endif
            <div class="mt-auto">{{ $slot }}</div>
        </div>
    </div>
</div>
