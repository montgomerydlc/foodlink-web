{{-- Memilih titik toko di peta OpenStreetMap. "Cari dari alamat" membaca isian #alamat di formulir yang sama. --}}
<div class="mb-3" id="lokasi" data-peta-lokasi>
    <span class="form-label d-block">Lokasi Toko di Peta</span>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-sm btn-outline-success" data-cari-alamat><i class="fas fa-search me-1"></i> Cari dari alamat</button>
        <button type="button" class="btn btn-sm btn-outline-success" data-lokasi-saya><i class="fas fa-location-arrow me-1"></i> Gunakan lokasi saya</button>
    </div>
    <div data-peta class="rounded border" style="height: 280px; isolation: isolate;"></div>
    <input type="hidden" name="latitude" value="{{ old('latitude', $mitra?->latitude) }}">
    <input type="hidden" name="longitude" value="{{ old('longitude', $mitra?->longitude) }}">
    <div class="form-text" data-status aria-live="polite">Klik peta di letak toko, atau geser penandanya. Pembeli melihat toko yang terdekat lebih dulu.</div>
    @if ($errors->hasAny('latitude', 'longitude'))
        <div class="small text-danger">{{ $errors->first('latitude') ?: $errors->first('longitude') }}</div>
    @endif
</div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" defer></script>
<script src="{{ asset('js/peta-lokasi.js') }}" defer></script>
