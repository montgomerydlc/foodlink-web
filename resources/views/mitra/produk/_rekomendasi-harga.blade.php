{{-- Saran harga di bawah isian harga. Dihitung ulang saat kategori, harga normal, atau tanggal kedaluwarsa berubah. --}}
<div class="border border-success border-opacity-25 bg-success bg-opacity-10 rounded p-3 mb-3 d-none" id="rekomendasiHarga" aria-live="polite"
     data-alamat="{{ route('mitra.produk.rekomendasi-harga') }}" data-produk="{{ $produk?->produk_id }}">
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="fas fa-lightbulb text-warning me-1"></i> <span data-judul></span></div>
            <div class="small text-dark" data-rentang></div>
        </div>
        <button type="button" class="btn btn-sm btn-success text-nowrap" data-pakai>Pakai harga ini</button>
    </div>
    <ul class="small text-muted mb-0 mt-1 ps-3" data-alasan></ul>
</div>
<script src="{{ asset('js/rekomendasi-harga.js') }}" defer></script>
