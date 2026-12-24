@extends('admin.layouts.app')
{{-- Pastikan ini menunjuk ke layout admin Anda yang benar --}}

@section('title', 'Manajemen Mitra')

@section('content')

    <!-- Header Halaman -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Manajemen Mitra</h2>
        {{-- <a href="#" class="btn btn-primary shadow-sm">
            <i class="fas fa-plus fa-sm me-1"></i> Tambah Mitra Baru
        </a> --}}
    </div>

    <!-- Card Utama untuk Tabel -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body">

            <!-- Tampilkan error validasi spesifik (jika ada) -->
            @if ($errors->has('alasan_blokir_option_id'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    {{ $errors->first('alasan_blokir_option_id') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @include('komponen.cari', ['petunjuk' => 'Cari nama, email, atau nomor telepon'])

            <!-- Wrapper Tabel Responsif -->
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle caption-top">
                    {{-- <caption>Total Mitra: {{ $mitra->count() }}</caption> --}}
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Nama Mitra</th>
                            <th scope="col" class="d-none d-xl-table-cell">Kategori Usaha</th>
                            <th scope="col">Status Verifikasi</th>
                            <th scope="col">Status Akun</th>
                            <th scope="col" class="d-none d-xl-table-cell">Tgl. Daftar</th>
                            <th scope="col" style="min-width: 210px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mitra as $m)
                            <tr>
                                <!-- Nama Mitra -->
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if($m->logo_mitra)
                                            <img src="{{ $m->urlLogo() }}" alt="Logo" class="rounded-circle object-fit-cover shadow-sm" style="width: 36px; height: 36px;">
                                        @else
                                            <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-sm text-white" style="width: 36px; height: 36px; background-color: #4DB43F; font-size: 0.9rem;">
                                                {{ substr($m->nama_mitra, 0, 1) }}
                                            </div>
                                        @endif
                                        <div>
                                            <strong class="text-dark">{{ $m->nama_mitra }}</strong><br>
                                            <small class="text-muted" style="font-size: 0.8rem;">{{ $m->email_bisnis }}</small>
                                        </div>
                                    </div>
                                </td>

                                <!-- Kategori -->
                                <td class="d-none d-xl-table-cell">{{ $m->kategoriUsaha->nama_kategori ?? '-' }}</td>

                                <!-- Status Verifikasi (dengan Badges) -->
                                <td>
                                    @include('admin.mitra._status-verifikasi', ['status' => $m->status_verifikasi])
                                </td>

                                <!-- Status Akun (dengan Badges) -->
                                <td>
                                    <span class="badge {{ $m->status_akun == 'Diblokir' ? 'bg-danger' : 'bg-success' }}">
                                        {{ $m->status_akun }}
                                    </span>
                                    @if($m->status_akun == 'Diblokir' && $m->alasanBlokir)
                                        <small class="d-block text-danger mt-1" style="cursor: help;" title="Alasan: {{ $m->alasanBlokir->alasan_text }}">
                                            <i class="fas fa-info-circle me-1"></i>{{ $m->alasanBlokir->alasan_text }}
                                        </small>
                                    @endif
                                </td>

                                <!-- Tanggal Daftar -->
                                <td class="d-none d-xl-table-cell">{{ $m->created_at->translatedFormat('d M Y') }}</td>

                                <!-- Tombol Aksi -->
                                <td class="text-nowrap">

                                    <!-- Aksi Verifikasi (jika pending) -->
                                    @if ($m->status_verifikasi !== 'Verified' && $m->status_akun == 'Aktif')
                                        <form method="POST" action="{{ route('admin.mitra.verify', $m->mitra_id) }}" class="d-inline" data-konfirmasi="Setujui verifikasi mitra {{ $m->nama_mitra }}?">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-success btn-sm" title="Setujui Verifikasi">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        @if ($m->status_verifikasi === 'Pending')
                                        <form method="POST" action="{{ route('admin.mitra.reject', $m->mitra_id) }}" class="d-inline" data-konfirmasi="Tolak verifikasi mitra {{ $m->nama_mitra }}?">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-danger btn-sm" title="Tolak Verifikasi">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                        @endif
                                    @endif

                                    <!-- Aksi Detail & Edit -->
                                    <a href="{{ route('admin.mitra.show', $m->mitra_id) }}" class="btn btn-info btn-sm text-white" title="Detail">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('admin.mitra.edit', $m->mitra_id) }}" class="btn btn-primary btn-sm" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <!-- Aksi Blokir / Aktifkan -->
                                    @if ($m->status_akun == 'Aktif')
                                        <!-- Tombol Pemicu Modal -->
                                        <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalBlokirMitra" title="Blokir Akun"
                                                data-url="{{ route('admin.mitra.block', $m->mitra_id) }}" data-nama="{{ $m->nama_mitra }}">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    @else
                                        <!-- Form Aktifkan -->
                                        <form action="{{ route('admin.mitra.unblock', $m->mitra_id) }}" method="POST" class="d-inline" data-konfirmasi="Anda yakin ingin mengaktifkan kembali akun {{ $m->nama_mitra }}?">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-success btn-sm" title="Aktifkan Akun">
                                                <i class="fas fa-check-circle"></i>
                                            </button>
                                        </form>
                                    @endif

                                </td>
                            </tr>



                        @empty
                            <!-- Tampilan Jika Tabel Kosong -->
                            <tr>
                                <td colspan="6" class="text-center py-4">
                                    <i class="fas fa-info-circle me-2"></i>
                                    {{ request()->filled('cari') ? 'Tidak ada mitra yang cocok dengan pencarian Anda.' : 'Belum ada mitra yang mendaftar.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div> <!-- End .table-responsive -->

            {{ $mitra->links() }}

        </div> <!-- End .card-body -->
    </div> <!-- End .card -->

@endsection

@push('modals')
    @include('admin._modal-blokir', ['id' => 'modalBlokirMitra', 'kolom' => 'alasan_blokir_option_id'])
@endpush
