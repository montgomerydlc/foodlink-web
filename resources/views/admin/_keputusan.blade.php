{{-- Keputusan SuperAdmin atas kiriman mitra. versi: isi yang sedang dilihat, bila isinya masih bisa diubah mitra. --}}
<form action="{{ $aksi }}" method="POST">
    @csrf
    @method('PATCH')
    @isset($versi)
        <input type="hidden" name="versi" value="{{ $versi }}">
    @endisset
    <textarea name="catatan_admin" class="form-control form-control-sm mb-2" rows="2" maxlength="500" aria-label="Catatan untuk mitra" placeholder="Catatan untuk mitra (wajib bila ditolak)"></textarea>
    <button type="submit" name="keputusan" value="setujui" class="btn btn-success btn-sm">Setujui</button>
    <button type="submit" name="keputusan" value="tolak" class="btn btn-outline-danger btn-sm">Tolak</button>
</form>
