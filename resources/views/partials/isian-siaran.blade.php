{{-- Isian notifikasi yang sama untuk admin dan mitra. Batas hurufnya mengikuti yang terbaca di jendela notifikasi ponsel. --}}
<div class="mb-3">
    <label for="judul" class="form-label fw-bold">Judul</label>
    <input type="text" id="judul" name="judul" class="form-control @error('judul') is-invalid @enderror"
           value="{{ old('judul') }}" maxlength="65" placeholder="Contoh: Flash sale sore ini" required>
    @error('judul')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="isi" class="form-label fw-bold">Isi</label>
    <textarea id="isi" name="isi" rows="4" class="form-control @error('isi') is-invalid @enderror" maxlength="240" required>{{ old('isi') }}</textarea>
    <div class="form-text">Paling banyak 240 huruf. Tulis manfaatnya di awal kalimat.</div>
    @error('isi')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
