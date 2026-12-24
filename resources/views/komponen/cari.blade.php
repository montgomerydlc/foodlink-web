{{-- Kotak pencarian untuk daftar yang dibagi per halaman. Isi: $petunjuk --}}
<form method="GET" class="d-flex align-items-center gap-2 mb-3" role="search" style="max-width: 440px;">
    <input type="search" name="cari" value="{{ request('cari') }}" class="form-control" placeholder="{{ $petunjuk }}" aria-label="{{ $petunjuk }}">
    <button type="submit" class="btn btn-outline-secondary" title="Cari">
        <i class="fas fa-search"></i><span class="visually-hidden">Cari</span>
    </button>
    @if (request()->filled('cari'))
        <a href="{{ url()->current() }}" class="btn btn-link text-decoration-none px-1">Reset</a>
    @endif
</form>
