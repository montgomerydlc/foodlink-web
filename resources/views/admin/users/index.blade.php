@extends('admin.layouts.app')

@section('title', 'Manajemen User')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h3 mb-0 text-gray-800">Manajemen User Pelanggan</h2>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body">

            @if ($errors->has('alasan_blokir_id'))
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>{{ $errors->first('alasan_blokir_id') }}
                </div>
            @endif

            @include('komponen.cari', ['petunjuk' => 'Cari nama, email, atau nomor telepon'])

            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Nama User</th>
                            <th scope="col" class="d-none d-xl-table-cell">Jenis Kelamin</th>
                            <th scope="col">Email</th>
                            <th scope="col" class="text-end">Poin</th>
                            <th scope="col">Status Akun</th>
                            <th scope="col" class="d-none d-xl-table-cell">Tgl. Daftar</th>
                            <th scope="col" style="min-width: 120px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td>
                                    <strong class="text-dark">{{ $user->nama_lengkap }}</strong><br>
                                    <small class="text-muted">{{ $user->nomor_telepon ?? '-' }}</small>
                                </td>
                                <td class="d-none d-xl-table-cell">{{ $user->jenis_kelamin ?? '-' }}</td>
                                <td>{{ $user->email }}</td>
                                <td class="text-end">{{ number_format($user->poin_reward, 0, ',', '.') }}</td>
                                <td>
                                    @if ($user->akunAktif())
                                        <span class="badge bg-success">Aktif</span>
                                    @else
                                        <span class="badge bg-danger">{{ $user->status_akun }}</span>
                                        @if ($user->alasan_blokir)
                                            <small class="d-block text-danger mt-1">
                                                <i class="fas fa-info-circle me-1"></i>{{ $user->alasan_blokir }}
                                            </small>
                                        @endif
                                    @endif
                                </td>
                                <td class="d-none d-xl-table-cell">{{ $user->created_at->translatedFormat('d M Y') }}</td>
                                <td class="text-nowrap">
                                    <a href="{{ route('admin.users.edit', $user->user_id) }}" class="btn btn-primary btn-sm" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    @if ($user->akunAktif())
                                        <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalBlokirUser" title="Blokir Akun"
                                                data-url="{{ route('admin.users.block', $user->user_id) }}" data-nama="{{ $user->nama_lengkap }}">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    @else
                                        <form action="{{ route('admin.users.unblock', $user->user_id) }}" method="POST" class="d-inline"
                                              data-konfirmasi="Anda yakin ingin mengaktifkan kembali akun {{ $user->nama_lengkap }}?">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-success btn-sm" title="Aktifkan Akun">
                                                <i class="fas fa-check-circle"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4">
                                    <i class="fas fa-info-circle me-2"></i>
                                    {{ request()->filled('cari') ? 'Tidak ada user yang cocok dengan pencarian Anda.' : 'Belum ada data user.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $users->links() }}
        </div>
    </div>
@endsection

@push('modals')
    @include('admin._modal-blokir', ['id' => 'modalBlokirUser', 'kolom' => 'alasan_blokir_id'])
@endpush
