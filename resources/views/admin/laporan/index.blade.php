@extends('admin.layouts.app')

@section('title', 'Laporan Pembeli')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h3 mb-1 text-gray-800">Laporan Pembeli</h2>
            <p class="text-muted mb-0">Laporan tentang toko dan produk dari aplikasi. Nama pelapor tidak pernah diberitahukan ke mitra.</p>
        </div>
        <div class="btn-group" role="group" aria-label="Saring menurut status">
            @foreach ([null, ...\App\Models\Laporan::STATUS] as $pilihan)
                <a href="{{ route('admin.laporan.index', array_filter(['status' => $pilihan])) }}"
                   class="btn btn-sm {{ $pilihan === $status ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $pilihan ?? 'Semua' }}</a>
            @endforeach
        </div>
    </div>

    @include('partials.galat')

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Yang Dilaporkan</th>
                            <th>Alasan</th>
                            <th>Pelapor</th>
                            <th style="min-width: 230px;">Keputusan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($daftar as $laporan)
                            <tr>
                                <td class="text-break">
                                    @if ($laporan->tentangProduk())
                                        <div class="small text-muted">Produk</div>
                                        <strong class="text-dark">{{ $laporan->nama_produk }}</strong>
                                        @if (! $laporan->produk || $laporan->produk->trashed())
                                            <span class="badge bg-secondary">Sudah dihapus</span>
                                        @elseif ($laporan->produk->status_produk === 'Ditarik')
                                            <span class="badge bg-secondary">Sudah ditarik</span>
                                        @elseif ($laporan->produk->mitra_id !== $laporan->mitra_id)
                                            <span class="badge bg-secondary">Kini milik {{ $laporan->produk->mitra->nama_mitra }}</span>
                                        @endif
                                        <div class="small">di <a href="{{ route('admin.mitra.show', $laporan->mitra_id) }}">{{ $laporan->mitra->nama_mitra }}</a></div>
                                    @else
                                        <div class="small text-muted">Toko</div>
                                        <strong><a href="{{ route('admin.mitra.show', $laporan->mitra_id) }}">{{ $laporan->mitra->nama_mitra }}</a></strong>
                                    @endif
                                    <div class="small text-muted">
                                        {{ $jumlahPerMitra[$laporan->mitra_id] }} laporan untuk toko ini
                                        @if ($laporan->mitra->status_akun === 'Diblokir')
                                            <span class="badge bg-danger">Diblokir</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-break">
                                    {{ $laporan->teksAlasan() }}
                                    @if ($laporan->keterangan)
                                        <div class="small text-muted" style="white-space: pre-wrap;">{{ $laporan->keterangan }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $laporan->user->nama_lengkap }}
                                    <div class="text-muted text-break">{{ $laporan->user->email }}</div>
                                    <div class="text-muted">{{ $laporan->created_at->translatedFormat('d M Y, H:i') }}</div>
                                </td>
                                <td>
                                    @if ($laporan->status === \App\Models\Laporan::MENUNGGU)
                                        <form action="{{ route('admin.laporan.update', $laporan) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <textarea name="catatan_admin" class="form-control form-control-sm mb-2" rows="2" maxlength="500" aria-label="Catatan" placeholder="Catatan (ikut dikirim ke mitra bila ditindak)"></textarea>
                                            @if ($laporan->tentangProduk() && $laporan->produk && ! $laporan->produk->trashed() && $laporan->produk->status_produk !== 'Ditarik')
                                                <div class="form-check small mb-2">
                                                    <input type="checkbox" class="form-check-input" id="tarik{{ $laporan->laporan_id }}" name="tarik_produk" value="1">
                                                    <label for="tarik{{ $laporan->laporan_id }}" class="form-check-label">Tarik produk dari aplikasi</label>
                                                </div>
                                            @endif
                                            <button type="submit" name="keputusan" value="tindak" class="btn btn-danger btn-sm">Tindak</button>
                                            <button type="submit" name="keputusan" value="abaikan" class="btn btn-outline-secondary btn-sm">Abaikan</button>
                                        </form>
                                    @else
                                        <span class="badge bg-{{ $laporan->status === \App\Models\Laporan::DITINDAK ? 'success' : 'secondary' }}">{{ $laporan->status }}</span>
                                        <div class="small text-muted mt-1">
                                            {{ $laporan->admin->nama_lengkap ?? 'Admin' }}, {{ $laporan->diputuskan_pada->translatedFormat('d M Y, H:i') }}
                                        </div>
                                        @if ($laporan->catatan_admin)
                                            <div class="small text-break">Catatan: {{ $laporan->catatan_admin }}</div>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">{{ $status ? "Tidak ada laporan berstatus {$status}." : 'Belum ada laporan dari pembeli.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $daftar->links() }}
        </div>
    </div>
@endsection
