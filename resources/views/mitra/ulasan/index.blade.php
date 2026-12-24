@extends('mitra.layouts.app')

@section('title', 'Ulasan Pembeli')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Ulasan Pembeli</h2>
        @if ($jumlah > 0)
            <div class="text-end">
                <span class="h4 mb-0"><i class="fas fa-star text-warning"></i> {{ number_format($rataRata, 1, ',', '.') }}</span>
                <small class="text-muted d-block">dari {{ number_format($jumlah, 0, ',', '.') }} ulasan</small>
            </div>
        @endif
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body">
            @forelse ($ulasan as $item)
                <div class="py-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div class="d-flex justify-content-between">
                        <strong>{{ $item->user->nama_lengkap ?? 'Pembeli' }}</strong>
                        <small class="text-muted">{{ $item->created_at->translatedFormat('d M Y, H:i') }}</small>
                    </div>
                    <div class="text-warning" role="img" aria-label="{{ $item->rating }} dari 5 bintang">
                        @for ($i = 1; $i <= 5; $i++)
                            <i class="{{ $i <= $item->rating ? 'fas' : 'far' }} fa-star"></i>
                        @endfor
                    </div>
                    @if ($item->komentar)
                        <p class="mb-1 mt-2" style="white-space: pre-line;">{{ $item->komentar }}</p>
                    @endif
                    <small class="text-muted">
                        {{ $item->transaksi?->detailTransaksi->map(fn ($d) => $d->produk?->nama_produk)->filter()->implode(', ') }}
                    </small>
                </div>
            @empty
                <p class="text-center text-muted py-5 mb-0">
                    Belum ada ulasan. Pembeli bisa memberi ulasan setelah mengambil pesanannya.
                </p>
            @endforelse

            {{ $ulasan->links() }}
        </div>
    </div>
@endsection
