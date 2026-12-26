@extends('admin.layouts.app')

@section('title', 'Notifikasi Pembeli')

@php($superAdmin = auth('admin')->user()->role === 'SuperAdmin')

@section('content')
    <h2 class="h3 mb-1 text-gray-800">Notifikasi ke Ponsel Pembeli</h2>
    <p class="text-muted mb-4">
        {{ $pushAktif
            ? 'Firebase sudah terpasang, jadi notifikasi langsung sampai di ponsel pembeli.'
            : 'Firebase belum dipasang, jadi ponsel pembeli menerimanya saat aplikasi memeriksa berkala: biasanya dalam 15 sampai 30 menit.' }}
    </p>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h6 class="m-0 fw-bold">Kirim Notifikasi</h6></div>
                <div class="card-body">
                    @include('partials.galat')
                    <form action="{{ route('admin.siaran.store') }}" method="POST" data-konfirmasi="Kirim notifikasi ini ke semua pembeli sekarang?">
                        @csrf
                        @include('partials.isian-siaran')
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-paper-plane me-1"></i> Kirim ke Semua Pembeli</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h6 class="m-0 fw-bold">Riwayat dan Pengajuan Mitra</h6></div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Notifikasi</th>
                                    <th>Pengirim</th>
                                    <th>Status</th>
                                    <th style="min-width: 190px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($daftar as $siaran)
                                    <tr>
                                        <td class="text-break">
                                            <strong class="text-dark">{{ $siaran->judul }}</strong>
                                            <div class="small text-muted" style="white-space: pre-wrap;">{{ $siaran->isi }}</div>
                                        </td>
                                        <td class="small">
                                            {{ $siaran->pengirim() }}
                                            @if ($siaran->mitra?->status_akun === 'Diblokir')
                                                <span class="badge bg-danger">Diblokir</span>
                                            @endif
                                            @if ($siaran->admin)
                                                <div class="text-muted">oleh {{ $siaran->admin->nama_lengkap }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @include('partials.status-persetujuan', ['status' => $siaran->status])
                                            <div class="small text-muted mt-1">{{ ($siaran->terbit_pada ?? $siaran->created_at)->translatedFormat('d M Y, H:i') }}</div>
                                            @if ($siaran->catatan_admin)
                                                <div class="small text-break">Catatan: {{ $siaran->catatan_admin }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if (! $superAdmin)
                                                <span class="small text-muted">{{ $siaran->status === \App\Models\Siaran::MENUNGGU ? 'Diputuskan SuperAdmin' : '-' }}</span>
                                            @elseif ($siaran->status === \App\Models\Siaran::MENUNGGU)
                                                @include('admin._keputusan', ['aksi' => route('admin.siaran.putuskan', $siaran)])
                                            @else
                                                <form action="{{ route('admin.siaran.destroy', $siaran) }}" method="POST" data-konfirmasi="Hapus notifikasi {{ $siaran->judul }} dari daftar di aplikasi? Yang sudah muncul di layar ponsel tidak ikut hilang.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash-alt me-1"></i> Hapus</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">Belum ada notifikasi.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{ $daftar->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection
