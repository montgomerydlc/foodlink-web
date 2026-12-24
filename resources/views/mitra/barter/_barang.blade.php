{{-- Barang yang ditawarkan dalam sebuah barter. Isi: $tawaran --}}
@php
    $produk = $tawaran->produkDitawarkan;
    $manual = $produk ? null : (json_decode((string) $tawaran->deskripsi_barang_manual, true) ?: []);
    $foto = $produk ? $produk->urlFoto() : ($tawaran->foto_barang_manual ? Storage::url($tawaran->foto_barang_manual) : null);
@endphp
<div class="d-flex align-items-center">
    @if ($foto)
        <img src="{{ $foto }}" alt="Foto barang" style="width: 60px; height: 60px; object-fit: cover; border-radius: 8px;" class="me-3">
    @else
        <div class="d-flex align-items-center justify-content-center bg-light me-3" style="width: 60px; height: 60px; border-radius: 8px; color: #aaa;">
            <i class="fas fa-image"></i>
        </div>
    @endif
    <div>
        @if ($produk)
            <div class="fw-bold">{{ $produk->nama_produk }}</div>
            <span class="badge bg-primary bg-opacity-10 text-primary">Produk</span>
            <small class="text-muted ms-1">Jumlah: {{ $tawaran->jumlah_ditawarkan ?? 1 }}</small>
        @else
            <div class="fw-bold">{{ $tawaran->nama_barang_manual ?? 'Produk Dihapus' }}</div>
            <span class="badge bg-success bg-opacity-10 text-success">Manual</span>
            @isset($manual['harga_perkiraan'])
                <small class="text-muted ms-1">Perkiraan Rp {{ number_format($manual['harga_perkiraan'], 0, ',', '.') }}</small>
            @endisset
            @if (! empty($manual['deskripsi']))
                <small class="d-block text-muted">{{ Str::limit($manual['deskripsi'], 160) }}</small>
            @endif
            @if ($tawaran->bukti_struk)
                <a href="{{ Storage::url($tawaran->bukti_struk) }}" target="_blank" rel="noopener" class="small">Lihat bukti struk</a>
            @endif
        @endif
    </div>
</div>
