{{-- Isi: $status dari kolom status_verifikasi --}}
@switch ($status)
    @case ('Verified') <span class="badge bg-success">Disetujui</span> @break
    @case ('Rejected') <span class="badge bg-danger">Ditolak</span> @break
    @case ('Pending') <span class="badge bg-warning text-dark">Menunggu</span> @break
    @default <span class="badge bg-secondary">{{ $status }}</span>
@endswitch
