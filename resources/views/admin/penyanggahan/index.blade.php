@extends('admin.layouts.app')

@section('title', 'Daftar Sanggahan Blokir')

@section('content')
<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary">Daftar Sanggahan Akun Mitra</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                <thead>
                    <tr>
                        <th>Mitra</th>
                        <th>Tanggal</th>
                        <th>Alasan Sanggahan</th>
                        <th>Bukti</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sanggahanList as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->mitra->nama_mitra }}</strong>
                            <div class="small text-muted text-break">{{ $item->mitra->email_bisnis }}</div>
                            <div class="small text-muted">{{ $item->mitra->nomor_telepon }}</div>
                        </td>
                        <td>{{ $item->created_at->translatedFormat('d M Y') }}</td>
                        <td>
                            {{ Str::limit($item->alasan_sanggah, 50) }}

                            @if(strlen($item->alasan_sanggah) > 50)
                                <a href="#" class="text-primary text-decoration-none small fw-bold ms-1" data-bs-toggle="modal" data-bs-target="#modalAlasan{{ $item->sanggahan_id }}">
                                    [Lihat Selengkapnya]
                                </a>

                                @push('modals')
                                <div class="modal fade" id="modalAlasan{{ $item->sanggahan_id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title fs-6 fw-bold">Alasan Sanggahan Lengkap</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="p-3 bg-light rounded border">
                                                    <p class="mb-0 text-break" style="white-space: pre-wrap;">{{ $item->alasan_sanggah }}</p>
                                                </div>
                                            </div>
                                            <div class="modal-footer py-1">
                                                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @endpush
                            @endif
                        </td>
                        <td>
                            {{-- Tombol Modal Lihat Bukti --}}
                            @if($item->bukti_files)
                                <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#modalBukti{{ $item->sanggahan_id }}">
                                    Lihat {{ count($item->bukti_files) }} File
                                </button>
                            @else
                                <small class="text-muted">Tanpa lampiran</small>
                            @endif
                        </td>
                        <td>
                            @if($item->status == 'Pending') <span class="badge bg-warning">Pending</span>
                            @elseif($item->status == 'Disetujui') <span class="badge bg-success">Disetujui (Akun Aktif)</span>
                            @else <span class="badge bg-danger">Ditolak</span>
                            @endif
                        </td>
                        <td>
                            @if($item->status == 'Pending')
                                <form action="{{ route('admin.penyanggahan.update', $item->sanggahan_id) }}" method="POST" style="min-width: 150px;">
                                    @csrf
                                    @method('PUT')
                                    <textarea name="catatan_admin" class="form-control form-control-sm mb-2" rows="2" maxlength="500" placeholder="Catatan untuk mitra (opsional, ikut dikirim lewat email)"></textarea>
                                    <button type="submit" name="action" value="approve" class="btn btn-success btn-sm" onclick="return confirm('Terima sanggahan dan aktifkan kembali akun?')">Terima</button>
                                    <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm" onclick="return confirm('Tolak sanggahan? Mitra tetap diblokir.')">Tolak</button>
                                </form>
                            @elseif($item->catatan_admin)
                                <small class="text-muted">Catatan: {{ $item->catatan_admin }}</small>
                            @endif
                        </td>
                    </tr>

                    @push('modals')
                    <div class="modal fade" id="modalBukti{{ $item->sanggahan_id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h5 class="modal-title fw-bold text-dark">
                                        <i class="fas fa-folder-open me-2 text-primary"></i>
                                        Bukti Sanggahan: {{ $item->mitra->nama_mitra }}
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body bg-white">

                                    <div class="alert alert-secondary mb-4 border-0 shadow-sm">
                                        <h6 class="alert-heading fw-bold"><i class="fas fa-quote-left me-2"></i>Alasan Lengkap:</h6>
                                        <p class="mb-0" style="white-space: pre-wrap;">{{ $item->alasan_sanggah }}</p>
                                    </div>

                                    <h6 class="fw-bold mb-3 border-bottom pb-2">Lampiran Bukti ({{ count($item->bukti_files ?? []) }})</h6>

                                    <div class="row g-3">
                                        @if($item->bukti_files)
                                            @foreach($item->bukti_files as $urutan => $file)
                                                @php
                                                    // Bukti lama hanya berisi alamat berkas, yang baru berisi nama dan jenisnya.
                                                    $nama = is_array($file) ? $file['nama'] : basename($file);
                                                    $mime = is_array($file) ? $file['mime'] : (Str::endsWith(strtolower($file), '.pdf') ? 'application/pdf' : 'image/*');
                                                    $url = route('admin.penyanggahan.bukti', [$item->sanggahan_id, $urutan]);
                                                @endphp
                                                <div class="col-md-4 col-sm-6">
                                                    <div class="card h-100 border shadow-sm text-center">
                                                        @if (Str::startsWith($mime, 'image/'))
                                                            {{-- Dimuat hanya saat jendela ini dibuka. --}}
                                                            <div class="ratio ratio-16x9 bg-light border-bottom">
                                                                <img src="{{ $url }}" loading="lazy" class="object-fit-cover rounded-top" alt="{{ $nama }}">
                                                            </div>
                                                        @else
                                                            <div class="p-4 bg-light rounded-top">
                                                                <i class="fas fa-file-pdf fa-3x text-danger"></i>
                                                            </div>
                                                        @endif
                                                        <div class="card-body p-2">
                                                            <small class="d-block text-truncate text-muted mb-2">{{ $nama }}</small>
                                                            <a href="{{ $url }}" target="_blank" class="btn btn-sm btn-outline-primary w-100">
                                                                <i class="fas fa-eye me-1"></i> Buka
                                                            </a>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        @else
                                            <div class="col-12 text-center py-4 text-muted">
                                                <i class="fas fa-folder-open fa-2x mb-2"></i>
                                                <p>Tidak ada file bukti yang dilampirkan.</p>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="modal-footer bg-light">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endpush
                    @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada sanggahan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $sanggahanList->links() }}
    </div>
</div>
@endsection
