@extends('mitra.layouts.app')
@section('title', 'Insight Toko')

@php
    $rupiah = fn (int $nilai) => 'Rp ' . number_format($nilai, 0, ',', '.');
    $kartu = [
        ['Pendapatan bersih', $rupiah($r['pendapatan']), $r['pendapatan_naik'], $r['pesanan'] > 0 ? 'Rata-rata ' . $rupiah($r['rata_rata_pesanan']) . ' per pesanan' : 'Sudah dipotong biaya mitra'],
        ['Pesanan lunas', number_format($r['pesanan'], 0, ',', '.'), $r['pesanan_naik'], $r['batal'] > 0 ? "{$r['batal']} pesanan batal" : 'Tidak ada yang batal'],
        ['Porsi terjual', number_format($r['porsi'], 0, ',', '.'), $r['porsi_naik'], 'Makanan yang tidak terbuang'],
        ['Pembeli', number_format($r['pembeli'], 0, ',', '.'), null, "{$r['pembeli_kembali']} orang memesan lebih dari sekali"],
    ];
@endphp

@section('content')
<div class="insight">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="fw-bold text-dark mb-1">Insight Toko</h3>
            <p class="text-muted mb-0">Ringkasan penjualan {{ $mitra->nama_mitra }} sejak {{ $r['dari']->translatedFormat('d F Y') }}.</p>
        </div>
        <div class="btn-group" role="group" aria-label="Pilih periode">
            @foreach ($pilihanHari as $hari)
                <a href="{{ route('mitra.insight', ['hari' => $hari]) }}" @if ($hari === $r['hari']) aria-current="true" @endif
                   class="btn {{ $hari === $r['hari'] ? 'btn-success' : 'btn-light border' }}">{{ $hari }} hari</a>
            @endforeach
        </div>
    </div>

    {{-- Angka utama --}}
    <div class="row g-3 mb-4">
        @foreach ($kartu as [$label, $nilai, $naik, $keterangan])
            <div class="col-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="small text-muted mb-1">{{ $label }}</div>
                        <div class="insight-angka text-dark">{{ $nilai }}</div>
                        @if ($naik !== null)
                            <div class="small fw-semibold {{ $naik < 0 ? 'text-danger' : 'text-success' }}">
                                <i class="fas fa-arrow-{{ $naik < 0 ? 'down' : 'up' }} me-1" aria-hidden="true"></i>{{ abs($naik) }}% {{ $naik < 0 ? 'turun' : 'naik' }}
                                <span class="fw-normal text-muted">dari {{ $r['hari'] }} hari sebelumnya</span>
                            </div>
                        @endif
                        <div class="small text-muted">{{ $keterangan }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        {{-- Saran --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="fw-bold mb-0"><i class="fas fa-lightbulb text-warning me-2"></i>Saran untuk Toko Anda</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($saran as $s)
                        <div class="list-group-item bg-transparent d-flex gap-3 py-3">
                            <i class="fas {{ $s['ikon'] }} fa-lg text-{{ $s['warna'] }} mt-1" style="width: 24px;" aria-hidden="true"></i>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">{{ $s['judul'] }}</div>
                                <p class="small text-muted mb-2">{{ $s['isi'] }}</p>
                                <a href="{{ $s['tautan'] }}" class="btn btn-sm btn-outline-success">{{ $s['tombol'] }}</a>
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-5 px-4">
                            <i class="fas fa-check-circle fa-2x text-success mb-3"></i>
                            <p class="mb-0">Semuanya terlihat baik. Tanya asisten AI di samping untuk ide berikutnya.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Asisten AI --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0"><i class="fas fa-robot text-success me-2"></i>Asisten AI</h5>
                    <span class="small text-muted" id="aiSisa"></span>
                </div>
                <div class="card-body d-flex flex-column p-3">
                    <div class="insight-chat" id="aiPercakapan" aria-live="polite">
                        <div class="insight-pesan">Halo! Saya sudah membaca data {{ \App\Services\InsightMitraService::HARI_BAWAAN }} hari terakhir toko Anda. Mau saya bantu analisis apa?</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 my-3" id="aiContoh">
                        @foreach ([
                            'Beri 3 saran paling berdampak' => 'Analisis data toko saya, lalu beri 3 saran paling berdampak untuk minggu depan.',
                            'Kenapa penjualan berubah?' => 'Jelaskan perubahan pendapatan dan pesanan saya dibanding periode sebelumnya, dan kemungkinan penyebabnya.',
                            'Produk mana yang ditambah?' => 'Produk mana yang sebaiknya saya perbanyak atau kurangi? Sertakan grafik porsi terjual.',
                            'Buatkan teks promosi' => 'Buatkan judul dan isi notifikasi promosi singkat untuk produk terlaris saya.',
                        ] as $tombol => $pertanyaan)
                            <button type="button" class="btn btn-sm btn-light border rounded-pill" data-pertanyaan="{{ $pertanyaan }}">{{ $tombol }}</button>
                        @endforeach
                    </div>
                    <form id="aiFormulir" class="input-group">
                        @csrf
                        <input type="text" class="form-control" id="aiPesan" maxlength="1000" autocomplete="off" placeholder="Tanya tentang penjualan Anda..." aria-label="Pertanyaan untuk asisten AI">
                        <button type="submit" class="btn btn-success" aria-label="Kirim"><i class="fas fa-paper-plane"></i></button>
                    </form>
                    <div class="small text-muted mt-2">Jawaban AI bisa keliru, jadi periksa lagi sebelum mengambil keputusan besar. <a href="{{ route('chat.ai') }}">Riwayat percakapan</a></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Pendapatan --}}
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header"><h5 class="fw-bold mb-0">Pendapatan Bersih per {{ $r['grafik']['per_minggu'] ? 'Minggu' : 'Hari' }}</h5></div>
                <div class="card-body">
                    @if ($r['pendapatan'] > 0)
                        <div class="insight-grafik"><canvas id="grafikPendapatan" role="img" aria-label="Grafik batang pendapatan bersih, rinciannya ada di tabel di bawah"></canvas></div>
                        <details class="mt-3">
                            <summary class="small text-muted">Lihat sebagai tabel</summary>
                            <div class="table-responsive insight-tabel mt-2">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th>{{ $r['grafik']['per_minggu'] ? 'Minggu mulai' : 'Tanggal' }}</th><th class="text-end">Pendapatan bersih</th></tr></thead>
                                    <tbody>
                                        @foreach ($r['grafik']['label'] as $i => $label)
                                            <tr><td>{{ $label }}</td><td class="text-end">{{ $rupiah($r['grafik']['nilai'][$i]) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @else
                        <p class="text-center text-muted py-5 mb-0">Belum ada pesanan lunas dalam {{ $r['hari'] }} hari terakhir.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Terlaris --}}
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="fw-bold mb-0">Produk Terlaris</h5></div>
                <div class="card-body">
                    @forelse ($r['terlaris'] as $produk)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="text-dark text-truncate" title="{{ $produk['nama'] }}">{{ $produk['nama'] }}</span>
                                <span class="fw-semibold text-dark text-nowrap">{{ $produk['porsi'] }} porsi</span>
                            </div>
                            <div class="insight-batang"><span style="width: {{ max(2, (int) round($produk['porsi'] / $r['terlaris'][0]['porsi'] * 100)) }}%"></span></div>
                            <div class="small text-muted">{{ $produk['penjualan'] > 0 ? $rupiah($produk['penjualan']) : 'Donasi' }}</div>
                        </div>
                    @empty
                        <p class="text-center text-muted py-5 mb-0">Belum ada produk yang terjual.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Jam ramai --}}
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header"><h5 class="fw-bold mb-0">Jam Pembeli Memesan</h5></div>
                <div class="card-body">
                    @if ($r['jam_ramai'])
                        <p class="text-muted small">Paling ramai pukul <strong class="text-dark">{{ $r['jam_ramai'] }}</strong>.</p>
                        <div class="insight-grafik insight-grafik-pendek"><canvas id="grafikJam" role="img" aria-label="Grafik batang jumlah pesanan per jam, rinciannya ada di tabel di bawah"></canvas></div>
                        <details class="mt-3">
                            <summary class="small text-muted">Lihat sebagai tabel</summary>
                            <div class="table-responsive insight-tabel mt-2">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th>Jam</th><th class="text-end">Pesanan</th></tr></thead>
                                    <tbody>
                                        @foreach ($r['jam'] as $jam => $jumlah)
                                            @if ($jumlah > 0)
                                                <tr><td>{{ sprintf('%02d.00', $jam) }}</td><td class="text-end">{{ $jumlah }}</td></tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @else
                        <p class="text-center text-muted py-5 mb-0">Butuh minimal 5 pesanan supaya jam ramainya terlihat.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Segera kedaluwarsa --}}
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="fw-bold mb-0">Segera Kedaluwarsa</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($r['segera_kedaluwarsa']->take(10) as $produk)
                        <a href="{{ route('mitra.produk.edit', $produk->produk_id) }}" class="list-group-item list-group-item-action bg-transparent">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="text-dark text-truncate">{{ $produk->nama_produk }}</span>
                                <span class="fw-semibold text-nowrap">{{ $produk->stok_tersisa }} sisa</span>
                            </div>
                            <div class="small text-muted">{{ $produk->waktu_kadaluarsa->translatedFormat('d M, H:i') }} ({{ $produk->waktu_kadaluarsa->diffForHumans() }})</div>
                        </a>
                    @empty
                        <p class="text-center text-muted py-5 px-3 mb-0">Tidak ada produk yang kedaluwarsa dalam 2 hari.</p>
                    @endforelse
                    @if ($r['segera_kedaluwarsa']->count() > 10)
                        <a href="{{ route('mitra.produk.index') }}" class="list-group-item list-group-item-action bg-transparent small text-muted">dan {{ $r['segera_kedaluwarsa']->count() - 10 }} produk lain</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="dataInsight">@json(['pendapatan' => $r['grafik'], 'jam' => $r['jam'], 'jamRamai' => $r['jam_ramai'] ? (int) $r['jam_ramai'] : null])</script>
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('css/jawaban-ai.css') }}">
<style>
    .insight-angka { font-size: 1.6rem; font-weight: 700; line-height: 1.3; }
    .insight-grafik { position: relative; height: 260px; }
    .insight-grafik-pendek { height: 200px; }
    .insight-tabel { max-height: 260px; overflow-y: auto; }
    .insight-tabel td:last-child { font-variant-numeric: tabular-nums; }
    .insight-batang { height: 8px; border-radius: 4px; background: #e6f3e4; margin: 6px 0 4px; }
    .insight-batang > span { display: block; height: 100%; border-radius: 0 4px 4px 0; background: #3d9231; }
    /* Setinggi kartu saran di sebelahnya, tidak ikut memanjang bersama percakapannya. */
    .insight-chat { flex: 1 1 0; min-height: 340px; overflow-y: auto; display: flex; flex-direction: column; gap: .75rem; }
    .insight-pesan { max-width: 92%; padding: .7rem .95rem; border-radius: .9rem; background: #f4f9f5; color: #1e293b; font-size: .93rem; align-self: flex-start; overflow-wrap: anywhere; }
    .insight-pesan.saya { background: #3d9231; color: #fff; align-self: flex-end; }
    .insight-pesan.berisi { width: 92%; }
    .insight-pesan > :last-child { margin-bottom: 0; }
    @media (max-width: 575.98px) { .insight-angka { font-size: 1.2rem; } }
</style>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/marked@15.0.12/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.2.6/dist/purify.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3"></script>
<script src="{{ asset('js/jawaban-ai.js') }}"></script>
<script src="{{ asset('js/insight-mitra.js') }}"></script>
@endsection
