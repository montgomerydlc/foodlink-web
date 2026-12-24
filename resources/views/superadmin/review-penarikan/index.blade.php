@extends('admin.layouts.app')

@section('title', 'Review Penarikan Mitra')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Review Penarikan Dana Mitra</h2>
        <a href="{{ route('admin.pemasukan.index') }}" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left fa-sm me-1"></i> Kembali ke Pemasukan
        </a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal Diajukan</th>
                            <th>Nama Mitra</th>
                            <th>Jumlah (Poin)</th>
                            <th>Rekening Tujuan</th>
                            <th>Status</th>
                            <th style="min-width: 150px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penarikanMitra as $penarikan)
                            <tr>
                                <td>{{ $penarikan->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td>
                                    <strong>{{ $penarikan->penarikanable->nama_mitra ?? 'Mitra Dihapus' }}</strong>
                                </td>
                                <td>{{ number_format($penarikan->jumlah, 0, ',', '.') }}</td>
                                <td class="small">
                                    {{ $penarikan->rekeningBank->nama_bank }}
                                    <br>
                                    {{ $penarikan->rekeningBank->nomor_rekening }}
                                    <br>
                                    (a.n {{ $penarikan->rekeningBank->nama_pemilik }})
                                </td>
                                <td>
                                    @if($penarikan->status == 'Pending')
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    @elseif($penarikan->status == 'Selesai')
                                        <span class="badge bg-success">Selesai</span>
                                    @elseif($penarikan->status == 'Ditolak')
                                        <span class="badge bg-danger">Ditolak</span>
                                    @else
                                        <span class="badge bg-secondary">{{ $penarikan->status }}</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if($penarikan->status == 'Pending')
                                        <form action="{{ route('admin.review.penarikan.update', $penarikan->penarikan_id) }}" method="POST" class="d-inline"
                                              onsubmit="return confirm('Anda yakin ingin SETUJUI penarikan ini? (Pastikan Anda sudah transfer manual)');">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-success btn-sm" title="Setujui">
                                                <i class="fas fa-check"></i> Setujui
                                            </button>
                                        </form>

                                        <button type="button" class="btn btn-danger btn-sm"
                                                data-bs-toggle="modal" data-bs-target="#rejectModal-{{ $penarikan->penarikan_id }}" title="Tolak">
                                            <i class="fas fa-times"></i> Tolak
                                        </button>
                                    @else
                                        <span class="text-muted fst-italic">Telah diproses</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center">Belum ada permintaan penarikan dana dari mitra.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $penarikanMitra->links() }}
        </div>
    </div>

    @push('modals')
    @foreach ($penarikanMitra as $penarikan)
        @if($penarikan->status == 'Pending')
        <div class="modal fade" id="rejectModal-{{ $penarikan->penarikan_id }}" tabindex="-1" aria-labelledby="rejectModalLabel-{{ $penarikan->penarikan_id }}" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectModalLabel-{{ $penarikan->penarikan_id }}">Tolak Penarikan Mitra</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('admin.review.penarikan.update', $penarikan->penarikan_id) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="action" value="reject">
                        <div class="modal-body">
                            <p>Anda akan menolak penarikan sebesar <strong>{{ number_format($penarikan->jumlah, 0, ',', '.') }} Poin</strong>
                               dari <strong>{{ $penarikan->penarikanable->nama_mitra ?? 'Mitra' }}</strong>.
                               Saldo akan dikembalikan ke Mitra.
                            </p>
                            <div class="mb-3">
                                <label for="catatan_admin_{{ $penarikan->penarikan_id }}" class="form-label">Alasan Penolakan (Opsional):</label>
                                <textarea name="catatan_admin" id="catatan_admin_{{ $penarikan->penarikan_id }}" class="form-control" rows="3" maxlength="500"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-danger">Ya, Tolak Penarikan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif
    @endforeach
    @endpush

@endsection
