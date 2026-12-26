<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AlasanBlokirOption;
use App\Models\KategoriUsaha;
use App\Models\Mitra;
use App\Support\Berkas;
use App\Support\LokasiToko;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MitraVerificationController extends Controller
{
    public function index(Request $request)
    {
        $cari = trim((string) $request->query('cari', ''));

        $mitra = Mitra::with(['kategoriUsaha', 'alasanBlokir'])
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('nama_mitra', "%{$cari}%")
                ->orWhereLike('email_bisnis', "%{$cari}%")
                ->orWhereLike('nomor_telepon', "%{$cari}%")))
            // Yang menunggu verifikasi selalu di urutan teratas
            ->orderByRaw("CASE WHEN status_verifikasi = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        // Ambil juga pilihan alasan untuk dropdown di view
        $alasanBlokirOptions = AlasanBlokirOption::orderBy('alasan_text')->get();

        return view('admin.mitra.index', compact('mitra', 'alasanBlokirOptions'));
    }

    public function show(Mitra $mitra)
    {
        $mitra->load(['kategoriUsaha', 'alasanBlokir']);

        return view('admin.mitra.show', ['mitra' => $mitra, 'alasanTidakBisaDihapus' => $this->alasanTidakBisaDihapus($mitra)]);
    }

    public function edit(Mitra $mitra)
    {
        $kategoriUsaha = KategoriUsaha::orderBy('nama_kategori')->get();

        return view('admin.mitra.edit', compact('mitra', 'kategoriUsaha'));
    }

    public function update(Request $request, Mitra $mitra)
    {
        $data = $request->validate([
            'nama_mitra' => 'required|string|max:255',
            'email_bisnis' => 'required|email:rfc,filter|max:255|unique:mitra,email_bisnis,' . $mitra->mitra_id . ',mitra_id',
            'nomor_telepon' => 'required|string|max:20',
            'alamat' => 'required|string|max:500',
            'kategori_usaha_id' => 'required|integer|exists:kategori_usaha,kategori_usaha_id',
            'deskripsi' => 'nullable|string',
            'password_baru' => 'nullable|string|min:8|confirmed',
            ...LokasiToko::aturan(),
        ]);
        if (! isset($data['latitude'], $data['longitude'])) {
            unset($data['latitude'], $data['longitude']);
        }

        if (! empty($data['password_baru'])) {
            $mitra->password_hash = Hash::make($data['password_baru']);
        }
        unset($data['password_baru']);

        $mitra->fill($data);
        $mitra->save();

        return redirect()->route('admin.mitra.index')->with('success', 'Data Mitra berhasil diupdate.');
    }

    /**
     * Hapus mitra beserta produk dan vouchernya. Hanya untuk pendaftaran yang belum pernah
     * bertransaksi, karena menghapus mitra ikut menghapus seluruh riwayat pesanannya.
     */
    public function destroy(Mitra $mitra)
    {
        $alasan = $this->alasanTidakBisaDihapus($mitra);

        if ($alasan !== null) {
            return redirect()->route('admin.mitra.show', $mitra)->with('error', $alasan);
        }

        $nama = $mitra->nama_mitra;

        DB::transaction(function () use ($mitra) {
            foreach ($mitra->produk()->withTrashed()->get() as $produk) {
                $produk->hapusBerkasFoto();
                $produk->forceDelete();
            }

            $mitra->rekeningBanks()->delete();
            $mitra->delete();

            collect([$mitra->logo_mitra, $mitra->foto_header])->each(Berkas::hapus(...));
        });

        return redirect()->route('admin.mitra.index')->with('success', "Mitra {$nama} berhasil dihapus.");
    }

    private function alasanTidakBisaDihapus(Mitra $mitra): ?string
    {
        return match (true) {
            $mitra->transaksi()->exists() => 'Mitra ini sudah punya transaksi, jadi tidak bisa dihapus. Gunakan Blokir untuk menonaktifkannya.',
            $mitra->saldo_pemasukan > 0 => 'Mitra ini masih punya saldo, jadi tidak bisa dihapus.',
            $mitra->penarikanDana()->exists() => 'Mitra ini punya riwayat penarikan dana, jadi tidak bisa dihapus.',
            default => null,
        };
    }

    public function verify(Mitra $mitra)
    {
        $mitra->status_verifikasi = 'Verified';
        $mitra->save();

        return redirect()->route('admin.mitra.index')->with('success', $mitra->nama_mitra . ' berhasil diverifikasi.');
    }

    public function reject(Mitra $mitra)
    {
        $mitra->status_verifikasi = 'Rejected';
        $mitra->save();

        return redirect()->route('admin.mitra.index')->with('success', $mitra->nama_mitra . ' berhasil ditolak.');
    }

    /**
     * Blokir akun Mitra dengan memilih alasan.
     */
    public function block(Request $request, Mitra $mitra)
    {
        $data = $request->validate(
            ['alasan_blokir_option_id' => 'required|integer|exists:alasan_blokir_options,alasan_id'],
            ['alasan_blokir_option_id.required' => 'Anda harus memilih alasan pemblokiran.']
        );

        $mitra->status_akun = 'Diblokir';
        $mitra->alasan_blokir_option_id = $data['alasan_blokir_option_id'];
        $mitra->save();

        return redirect()->route('admin.mitra.index')->with('success', 'Akun ' . $mitra->nama_mitra . ' berhasil diblokir.');
    }

    /**
     * Aktifkan kembali akun Mitra.
     */
    public function unblock(Mitra $mitra)
    {
        $mitra->status_akun = 'Aktif';
        $mitra->alasan_blokir_option_id = null;
        $mitra->save();

        return redirect()->route('admin.mitra.index')->with('success', 'Akun ' . $mitra->nama_mitra . ' berhasil diaktifkan kembali.');
    }
}
