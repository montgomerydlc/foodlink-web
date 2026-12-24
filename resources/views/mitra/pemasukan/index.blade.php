@extends('mitra.layouts.app')

@section('title', 'Manajemen Pemasukan')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Manajemen Pemasukan</h2>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>Error!</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    {{-- Pindah halaman rincian tidak boleh melempar kembali ke tab pertama. --}}
    @php $bukaRincian = request()->has('hal_transaksi'); @endphp

    <div class="row">
        <div class="col-lg-5">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Saldo Anda</h6>
                </div>
                <div class="card-body">
                    <h1 class="display-6 fw-bold text-gray-800">{{ number_format($saldoSaatIni, 0, ',', '.') }} Poin</h1>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Total Pemasukan Bersih</span>
                        <strong>{{ number_format($totalPemasukan, 0, ',', '.') }} Poin</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Total Telah Ditarik</span>
                        <strong class="text-danger">- {{ number_format($totalDitarik, 0, ',', '.') }} Poin</strong>
                    </div>
                </div>
            </div>
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Ajukan Penarikan Dana</h6>
                </div>
                <div class="card-body">
                    <form action="{{ route('mitra.pemasukan.tarik') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label for="jumlah" class="form-label">Jumlah Penarikan (Poin)</label>
                            <input type="number" name="jumlah" id="jumlah" class="form-control"
                                   max="{{ $saldoSaatIni }}" min="20000"
                                   placeholder="Min. 20.000" required>
                            <div class="form-text">Saldo tersedia: {{ number_format($saldoSaatIni, 0, ',', '.') }} Poin</div>
                        </div>
                        <div class="mb-3">
                            <label for="rekening_bank_id" class="form-label">Tarik Ke Rekening</label>
                            <select name="rekening_bank_id" id="rekening_bank_id" class="form-select" required>
                                @if($rekeningBank->isEmpty())
                                    <option value="" disabled selected>Anda belum menambah rekening bank</option>
                                @else
                                    <option value="" disabled selected>-- Pilih Rekening --</option>
                                    @foreach($rekeningBank as $rekening)
                                        <option value="{{ $rekening->rekening_id }}">
                                            {{ $rekening->nama_bank }} - {{ $rekening->nomor_rekening }} (a.n {{ $rekening->nama_pemilik }})
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                            <div class="form-text">
                                <a href="{{ route('mitra.rekening-bank.index') }}">Kelola Rekening Bank Anda</a>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100" {{ $rekeningBank->isEmpty() || $saldoSaatIni < 20000 ? 'disabled' : '' }}>
                            Ajukan Penarikan
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 mb-4">

                <div class="card-header bg-white border-0 py-3">
                    <ul class="nav nav-tabs card-header-tabs" id="pemasukanTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $bukaRincian ? '' : 'active' }}" id="riwayat-tab" data-bs-toggle="tab" data-bs-target="#riwayat-penarikan-tab-pane" type="button" role="tab" aria-controls="riwayat-penarikan-tab-pane" aria-selected="{{ $bukaRincian ? 'false' : 'true' }}">
                                Riwayat Penarikan
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $bukaRincian ? 'active' : '' }}" id="rincian-tab" data-bs-toggle="tab" data-bs-target="#rincian-transaksi-tab-pane" type="button" role="tab" aria-controls="rincian-transaksi-tab-pane" aria-selected="{{ $bukaRincian ? 'true' : 'false' }}">
                                Rincian Pemasukan
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content pt-3" id="pemasukanTabContent">

                        <div class="tab-pane fade {{ $bukaRincian ? '' : 'show active' }}" id="riwayat-penarikan-tab-pane" role="tabpanel" aria-labelledby="riwayat-tab" tabindex="0">
                            <div class="table-responsive">
                                <table class="table table-sm table-striped" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Tanggal</th>
                                            <th>Jumlah (A)</th>
                                            <th>Pajak (B)</th>
                                            <th>Bersih (A - B)</th>
                                            <th>Rekening Tujuan</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($riwayatPenarikan as $penarikan)
                                            <tr>
                                                <td>{{ $penarikan->created_at->translatedFormat('d M Y') }}</td>
                                                <td>{{ number_format($penarikan->jumlah, 0, ',', '.') }}</td>
                                                <td class="text-danger">- {{ number_format($penarikan->potongan_pajak, 0, ',', '.') }}</td>
                                                <td class="fw-bold">{{ number_format($penarikan->jumlah - $penarikan->potongan_pajak, 0, ',', '.') }}</td>
                                                <td class="small">{{ $penarikan->rekeningBank->nama_bank }} - {{ $penarikan->rekeningBank->nomor_rekening }}</td>
                                                <td>
                                                    @if($penarikan->status == 'Pending')
                                                        <span class="badge bg-warning text-dark">Pending</span>

                                                    @elseif($penarikan->status == 'Selesai')
                                                        <span class="badge bg-success">Selesai</span>

                                                    @elseif($penarikan->status == 'Ditolak')
                                                        <span class="badge bg-danger">Ditolak</span>
                                                        <small class="d-block text-muted fst-italic">
                                                            {{ $penarikan->catatan_admin ?? 'Tidak ada alasan' }}
                                                        </small>

                                                    @else
                                                        <span class="badge bg-secondary">{{ $penarikan->status }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat penarikan.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            {{ $riwayatPenarikan->links() }}
                        </div>

                        <div class="tab-pane fade {{ $bukaRincian ? 'show active' : '' }}" id="rincian-transaksi-tab-pane" role="tabpanel" aria-labelledby="rincian-tab" tabindex="0">
                            <div class="table-responsive">
                                <table class="table table-striped" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Waktu</th>
                                            <th>Pembeli</th>
                                            <th>Status</th>
                                            <th class="text-end">Penjualan (A)</th>
                                            <th class="text-end">Voucher Anda (B)</th>
                                            <th class="text-end">Potongan FoodLink (C)</th>
                                            <th class="text-end">Pemasukan Bersih (A - B - C)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($rincianTransaksi as $tx)
                                            @php
                                                // Pesanan lama dari sebelum pembagian hasil dihitung saat checkout.
                                                $belumDihitung = $tx->pendapatan_bersih_mitra <= 0 && $tx->total_harga_poin > $tx->potongan_voucher;
                                            @endphp
                                            <tr>
                                                <td class="text-nowrap">{{ $tx->waktu_pemesanan->translatedFormat('d M Y, H:i') }}</td>
                                                <td>{{ $tx->user->nama_lengkap ?? 'User Dihapus' }}</td>
                                                <td>
                                                    @if ($tx->status_pemesanan === \App\Models\Transaksi::SELESAI)
                                                        <span class="badge bg-success">Selesai</span>
                                                    @else
                                                        <span class="badge bg-warning text-dark" title="Saldo bertambah setelah pesanan diambil">Belum Diambil</span>
                                                    @endif
                                                </td>
                                                <td class="text-end">{{ number_format($tx->total_harga_poin, 0, ',', '.') }}</td>
                                                <td class="text-end text-danger">{{ $tx->potongan_voucher > 0 ? '- ' . number_format($tx->potongan_voucher, 0, ',', '.') : '0' }}</td>
                                                @if ($belumDihitung)
                                                    <td colspan="2" class="text-end text-muted small">Dihitung saat pesanan selesai</td>
                                                @else
                                                    <td class="text-end text-danger">- {{ number_format($tx->potongan_pajak_mitra, 0, ',', '.') }}</td>
                                                    <td class="text-end fw-bold">{{ number_format($tx->pendapatan_bersih_mitra, 0, ',', '.') }}</td>
                                                @endif
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada penjualan.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            {{ $rincianTransaksi->links() }}
                        </div>
                        </div>
                </div>
            </div>
        </div>
        </div>

@endsection
