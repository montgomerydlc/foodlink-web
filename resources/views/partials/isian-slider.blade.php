{{-- Isian slider yang sama untuk SuperAdmin dan mitra. --}}
<div class="mb-3">
    <label for="judul" class="form-label fw-bold">Judul</label>
    <input type="text" id="judul" name="judul" class="form-control @error('judul') is-invalid @enderror"
           value="{{ old('judul', $slider->judul) }}" maxlength="100" placeholder="Contoh: Roti hangat diskon 50% setiap sore" required>
    @error('judul')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="deskripsi" class="form-label fw-bold">Deskripsi</label>
    <textarea id="deskripsi" name="deskripsi" rows="5" class="form-control @error('deskripsi') is-invalid @enderror"
              maxlength="{{ \App\Models\Slider::MAKS_DESKRIPSI }}" required>{{ old('deskripsi', $slider->deskripsi) }}</textarea>
    <div class="form-text">Muncul bersama gambarnya saat pembeli mengetuk slider.</div>
    @error('deskripsi')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label for="gambar" class="form-label fw-bold">Gambar</label>
    <div class="ratio ratio-16x9 bg-light rounded border mb-2 overflow-hidden" style="max-width: 480px;">
        <img id="pratinjauGambar" alt="Pratinjau slider" @if ($slider->gambar) src="{{ $slider->urlGambar() }}" @endif
             class="object-fit-cover {{ $slider->gambar ? '' : 'd-none' }}">
    </div>
    <input type="file" id="gambar" name="gambar" class="form-control @error('gambar') is-invalid @enderror"
           accept="image/jpeg,image/png,image/webp" @required(! $slider->gambar)>
    <div class="form-text">Ukuran terbaik 1280 × 720 piksel (16:9), JPG, PNG, atau WEBP. Foto yang besar dikecilkan otomatis.{{ $slider->gambar ? ' Kosongkan bila tidak ingin mengganti.' : '' }}</div>
    @error('gambar')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<script>
    document.getElementById('gambar').addEventListener('change', function () {
        const pratinjau = document.getElementById('pratinjauGambar');
        if (!this.files[0]) return;
        pratinjau.src = URL.createObjectURL(this.files[0]);
        pratinjau.classList.remove('d-none');
    });
</script>
