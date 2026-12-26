@extends('admin.layouts.app')
{{-- Pastikan ini menunjuk ke layout admin Anda yang benar --}}

@section('title', 'Detail Mitra: ' . $mitra->nama_mitra)

@section('content')

    <!-- Header Halaman -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Detail Mitra</h2>
    </div>

    <!-- Card Detail Mitra -->
    <div class="card border-0 shadow-sm rounded-3">

        <!-- Card Header -->
        <div class="card-header py-3 d-flex align-items-center gap-3">
            @if($mitra->logo_mitra)
                <img src="{{ str_starts_with($mitra->logo_mitra, 'data:image') ? $mitra->logo_mitra : Storage::url($mitra->logo_mitra) }}" alt="Logo" class="rounded-circle object-fit-cover shadow-sm" style="width: 50px; height: 50px;">
            @else
                <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-sm text-white" style="width: 50px; height: 50px; background-color: #4DB43F; font-size: 1.5rem;">
                    {{ substr($mitra->nama_mitra, 0, 1) }}
                </div>
            @endif
            <h5 class="mb-0 text-dark">{{ $mitra->nama_mitra }}</h5>
        </div>

        <!-- Card Body -->
        <div class="card-body">

            <!-- Description List untuk Data Mitra -->
            <dl class="row">

                <dt class="col-sm-3 text-muted">ID Mitra</dt>
                <dd class="col-sm-9">{{ $mitra->mitra_id }}</dd>

                <dt class="col-sm-3 text-muted">Email Bisnis</dt>
                <dd class="col-sm-9">{{ $mitra->email_bisnis }}</dd>

                <dt class="col-sm-3 text-muted">Kategori Usaha</dt>
                <dd class="col-sm-9">{{ $mitra->kategoriUsaha->nama_kategori ?? '-' }}</dd>

                <dt class="col-sm-3 text-muted">Nomor Telepon</dt>
                <dd class="col-sm-9">{{ $mitra->nomor_telepon }}</dd>

                <dt class="col-sm-3 text-muted">Alamat</dt>
                <dd class="col-sm-9">
                    <span style="white-space: pre-wrap;">{{ $mitra->alamat }}</span>
                    <a href="{{ $mitra->urlPeta() }}" target="_blank" rel="noopener" class="d-block small"><i class="fas fa-map-marker-alt me-1"></i>Buka di peta</a>
                    @unless ($mitra->punyaLokasi())
                        <small class="text-muted">Titik lokasinya belum ditandai, jadi toko ini tampil di urutan bawah pada daftar toko terdekat.</small>
                    @endunless
                </dd>

                @if ($mitra->foto_header)
                    <dt class="col-sm-3 text-muted">Foto Header</dt>
                    <dd class="col-sm-9"><img src="{{ $mitra->urlHeader() }}" alt="Foto header {{ $mitra->nama_mitra }}" loading="lazy" class="rounded object-fit-cover" style="width: 100%; max-width: 420px; aspect-ratio: 16 / 9;"></dd>
                @endif

                <dt class="col-sm-3 text-muted">Deskripsi</dt>
                <dd class="col-sm-9">{{ $mitra->deskripsi ?? '-' }}</dd>

                <hr class="my-3">

                <dt class="col-sm-3 text-muted">Status Verifikasi</dt>
                <dd class="col-sm-9">
                    @include('admin.mitra._status-verifikasi', ['status' => $mitra->status_verifikasi])
                </dd>

                <dt class="col-sm-3 text-muted">Status Akun</dt>
                <dd class="col-sm-9">
                    <span class="badge {{ $mitra->status_akun == 'Diblokir' ? 'bg-danger' : 'bg-success' }}">
                        {{ $mitra->status_akun }}
                    </span>
                    @if($mitra->status_akun == 'Diblokir' && $mitra->alasanBlokir)
                        <small class="d-block text-danger mt-1" style="cursor: help;" title="Alasan: {{ $mitra->alasanBlokir->alasan_text }}">
                            <i class="fas fa-info-circle me-1"></i>{{ $mitra->alasanBlokir->alasan_text }}
                        </small>
                    @endif
                </dd>

                <dt class="col-sm-3 text-muted">Tanggal Daftar</dt>
                <dd class="col-sm-9">{{ $mitra->created_at->translatedFormat('d M Y, H:i') }}</dd>

            </dl> <!-- End .row (Description List) -->

        </div> <!-- End .card-body -->

        <!-- Card Footer untuk Aksi -->
        <div class="card-footer bg-light d-flex justify-content-between align-items-center">

            <!-- Tombol Kembali -->
            <a href="{{ route('admin.mitra.index') }}" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar
            </a>

            <!-- Tombol Aksi -->
            <div class="d-flex gap-2">
                @if ($alasanTidakBisaDihapus === null)
                    <form action="{{ route('admin.mitra.destroy', $mitra->mitra_id) }}" method="POST"
                          data-konfirmasi="Hapus permanen mitra {{ $mitra->nama_mitra }} beserta produk dan vouchernya? Tindakan ini tidak bisa dibatalkan.">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger"><i class="fas fa-trash-alt me-1"></i> Hapus</button>
                    </form>
                @endif
                <a href="{{ route('admin.mitra.edit', $mitra->mitra_id) }}" class="btn btn-primary">
                    <i class="fas fa-edit me-1"></i> Edit Mitra Ini
                </a>
            </div>
        </div> <!-- End .card-footer -->

    </div> <!-- End .card -->

@endsection
