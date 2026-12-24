{{-- Satu jendela blokir untuk semua baris. Isi: $id, $kolom (nama isian), $alasanBlokirOptions --}}
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="judul-{{ $id }}" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            @csrf
            @method('PATCH')
            <div class="modal-header">
                <h5 class="modal-title" id="judul-{{ $id }}">Blokir Akun</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p>Anda yakin ingin memblokir akun <strong data-isi="nama"></strong>?</p>
                <label for="alasan-{{ $id }}" class="form-label">Pilih Alasan Blokir:</label>
                <select name="{{ $kolom }}" id="alasan-{{ $id }}" class="form-select" required>
                    <option value="" disabled selected>-- Pilih Alasan --</option>
                    @foreach ($alasanBlokirOptions as $alasan)
                        <option value="{{ $alasan->alasan_id }}">{{ $alasan->alasan_text }}</option>
                    @endforeach
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Ya, Blokir Akun</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        document.getElementById(@json($id)).addEventListener('show.bs.modal', function (event) {
            const form = this.querySelector('form');
            form.reset();
            form.action = event.relatedTarget.dataset.url;
            this.querySelector('[data-isi="nama"]').textContent = event.relatedTarget.dataset.nama;
        });
    </script>
@endpush
