@extends('mitra.layouts.app')

@section('title', 'Pesanan Masuk')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Pesanan Masuk</h2>
    </div>

    <p class="text-muted">
        Pesanan di bawah ini sudah dibayar. Saat pembeli datang, minta <strong>kode pengambilan</strong> yang ada di
        aplikasinya lalu masukkan lewat tombol <strong>Serahkan</strong>. Saldo Anda bertambah setelah kodenya cocok.
    </p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>{{ $errors->first() }}
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body px-2 px-md-3">

            @include('komponen.cari', ['petunjuk' => 'Cari nama pembeli atau produk'])

            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Pesanan</th>
                            <th>Produk & Waktu Ambil</th>
                            <th class="text-end d-none d-md-table-cell">Pendapatan Anda</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transaksis as $transaksi)
                            @php
                                $pembeli = $transaksi->user->nama_lengkap ?? 'User Dihapus';
                                $produk = $transaksi->detailTransaksi->pluck('produk')->filter();
                                $ambilMulai = $produk->max('waktu_ambil_mulai');
                                $ambilSelesai = $produk->min('waktu_ambil_selesai');
                                $pendapatan = number_format($transaksi->pendapatan_bersih_mitra, 0, ',', '.') . ' Poin';
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $pembeli }}</strong>
                                    {{-- Kode lengkapnya sengaja tidak ditampilkan: hanya pembeli yang memegangnya. --}}
                                    <div class="small text-nowrap">{{ $transaksi->kodeUntukMitra() }}</div>
                                    <div class="small text-muted">{{ $transaksi->waktu_pemesanan->translatedFormat('d M Y, H:i') }}</div>
                                    <div class="small d-md-none">{{ $pendapatan }}</div>
                                </td>
                                <td>
                                    @foreach ($transaksi->detailTransaksi as $detail)
                                        <div>{{ $detail->jumlah }}x {{ $detail->produk->nama_produk ?? 'Produk Dihapus' }}</div>
                                    @endforeach
                                    @if ($ambilMulai && $ambilSelesai)
                                        <div class="small text-muted">
                                            <span class="text-nowrap">{{ $ambilMulai->translatedFormat('d M, H:i') }}</span> &ndash; <span class="text-nowrap">{{ $ambilSelesai->translatedFormat('d M, H:i') }}</span>
                                        </div>
                                        @if ($ambilSelesai->isPast())
                                            <span class="badge bg-danger">Lewat waktu ambil</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-end text-nowrap d-none d-md-table-cell">
                                    {{ $pendapatan }}
                                    @if ($transaksi->potongan_voucher > 0)
                                        <small class="d-block text-muted">Voucher -{{ number_format($transaksi->potongan_voucher, 0, ',', '.') }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-grid d-xl-flex gap-1">
                                        <button type="button" class="btn btn-success btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#modalSerahkan"
                                                data-url="{{ route('mitra.riwayat.konfirmasi', $transaksi->transaksi_id) }}" data-pembeli="{{ $pembeli }}">
                                            <i class="fas fa-check me-1 d-none d-md-inline"></i>Serahkan
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalBatalkan"
                                                data-url="{{ route('mitra.riwayat.batalkan', $transaksi->transaksi_id) }}" data-pembeli="{{ $pembeli }}">
                                            Batalkan
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">
                                    {{ request()->filled('cari') ? 'Tidak ada pesanan yang cocok dengan pencarian Anda.' : 'Belum ada pesanan yang perlu disiapkan.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $transaksis->links() }}
        </div>
    </div>

    {{-- Serahkan pesanan --}}
    <div class="modal fade" id="modalSerahkan" tabindex="-1" aria-labelledby="judulSerahkan" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title" id="judulSerahkan">Serahkan Pesanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="kode" class="form-label">Kode pengambilan dari <strong data-isi="pembeli"></strong></label>
                    <input type="text" id="kode" name="kode" class="form-control form-control-lg text-uppercase text-center" maxlength="50"
                           autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Contoh: K7M2QX" required>
                    <div class="form-text">Kode ada di halaman detail pesanan pada aplikasi pembeli. Huruf besar atau kecil tidak berpengaruh.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-success">Cocokkan & Selesaikan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Batalkan pesanan --}}
    <div class="modal fade" id="modalBatalkan" tabindex="-1" aria-labelledby="judulBatalkan" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title" id="judulBatalkan">Batalkan Pesanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p>Pesanan <strong data-isi="pembeli"></strong> akan dibatalkan dan pembayarannya kembali penuh ke pembeli sebagai poin.</p>
                    <label for="alasan" class="form-label">Alasan (terlihat oleh pembeli, boleh kosong)</label>
                    <input type="text" id="alasan" name="alasan" class="form-control" maxlength="150" placeholder="Contoh: stok rusak">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-danger">Batalkan Pesanan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        // Satu jendela dipakai bersama semua baris, isinya mengikuti tombol yang ditekan.
        document.querySelectorAll('#modalSerahkan, #modalBatalkan').forEach(function (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                const tombol = event.relatedTarget;
                const form = modal.querySelector('form');
                form.reset();
                form.action = tombol.dataset.url;
                modal.querySelector('[data-isi="pembeli"]').textContent = tombol.dataset.pembeli;
            });
            modal.addEventListener('shown.bs.modal', function () {
                modal.querySelector('input[type="text"]').focus();
            });
        });
    </script>
@endsection
