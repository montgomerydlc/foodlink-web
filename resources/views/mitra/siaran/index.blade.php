@extends('mitra.layouts.app')
@section('title', 'Notifikasi Pembeli')

@section('content')
<h3 class="fw-bold text-dark mb-1">Notifikasi Pembeli</h3>
<p class="text-muted mb-4">Kabarkan promo atau stok baru langsung ke ponsel pembeli. Setiap notifikasi diperiksa admin dulu, lalu dikirim atas nama toko Anda.</p>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h5 class="fw-bold mb-0">Ajukan Notifikasi</h5></div>
            <div class="card-body">
                <form action="{{ route('mitra.siaran.store') }}" method="POST">
                    @csrf
                    @include('partials.isian-siaran')
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-paper-plane me-2"></i>Ajukan ke Admin</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h5 class="fw-bold mb-0">Riwayat</h5></div>
            <div class="list-group list-group-flush">
                @forelse ($daftar as $siaran)
                    <div class="list-group-item bg-transparent py-3">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div class="text-break">
                                <strong class="text-dark">{{ $siaran->judul }}</strong>
                                <div class="small text-muted" style="white-space: pre-wrap;">{{ $siaran->isi }}</div>
                            </div>
                            @if ($siaran->status === \App\Models\Siaran::MENUNGGU)
                                <form action="{{ route('mitra.siaran.destroy', $siaran) }}" method="POST" data-konfirmasi="Batalkan pengajuan notifikasi {{ $siaran->judul }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>
                                </form>
                            @endif
                        </div>
                        <div class="small text-muted mt-2">
                            @include('partials.status-persetujuan', ['status' => $siaran->status])
                            {{ ($siaran->terbit_pada ?? $siaran->created_at)->translatedFormat('d M Y, H:i') }}
                        </div>
                        @if ($siaran->catatan_admin)
                            <div class="small text-break mt-1"><strong>Catatan admin:</strong> {{ $siaran->catatan_admin }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-center text-muted py-5 mb-0">Anda belum mengajukan notifikasi.</p>
                @endforelse
            </div>
        </div>
        <div class="mt-3">{{ $daftar->links() }}</div>
    </div>
</div>
@endsection
