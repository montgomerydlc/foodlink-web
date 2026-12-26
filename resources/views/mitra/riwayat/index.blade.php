@extends('mitra.layouts.app')

@section('title', 'Riwayat Transaksi')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Riwayat Transaksi Masuk</h2>
        <a href="{{ route('mitra.riwayat.export.excel') }}" class="btn btn-success shadow-sm" data-tanpa-loader>
            <i class="fas fa-file-excel fa-sm me-1"></i> Ekspor ke Excel
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body">

            @include('komponen.cari', ['petunjuk' => 'Cari kode, nama pembeli, atau produk'])

            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu Pesan</th>
                            <th>Kode</th>
                            <th>Pembeli</th>
                            <th>Detail Produk</th>
                            <th class="text-end">Total Poin</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transaksis as $transaksi)
                            <tr>
                                <td class="text-nowrap">{{ $transaksi->waktu_pemesanan->translatedFormat('d M Y, H:i') }}</td>
                                <td class="text-nowrap"><strong>{{ $transaksi->kode_unik_pengambilan }}</strong></td>
                                <td>{{ $transaksi->user->nama_lengkap ?? 'User Dihapus' }}</td>
                                <td>
                                    @foreach ($transaksi->detailTransaksi as $detail)
                                        <div class="small">{{ $detail->jumlah }}x {{ $detail->produk->nama_produk ?? 'Produk Dihapus' }}</div>
                                    @endforeach
                                </td>
                                <td class="text-end">{{ number_format($transaksi->total_harga_poin, 0, ',', '.') }}</td>
                                <td>
                                    @if ($transaksi->status_pemesanan === \App\Models\Transaksi::SELESAI)
                                        <span class="badge bg-success">Selesai</span>
                                    @else
                                        <span class="badge bg-danger">Dibatalkan</span>
                                        @if ($transaksi->alasan_batal)
                                            <small class="d-block text-muted">{{ $transaksi->alasan_batal }}</small>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    {{ request()->filled('cari') ? 'Tidak ada transaksi yang cocok dengan pencarian Anda.' : 'Belum ada riwayat transaksi.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $transaksis->links() }}
        </div>
    </div>
@endsection
