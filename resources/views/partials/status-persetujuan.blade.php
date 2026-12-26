<span class="badge bg-{{ ['Menunggu' => 'warning text-dark', 'Disetujui' => 'success', 'Ditolak' => 'danger'][$status] }}">{{ $status === 'Menunggu' ? 'Menunggu persetujuan' : $status }}</span>
