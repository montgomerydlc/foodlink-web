<?php
// app/Exports/RiwayatTransaksiExport.php

namespace App\Exports;

use App\Models\Transaksi;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class RiwayatTransaksiExport extends DefaultValueBinder implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithCustomValueBinder
{
    private const NAMA_STATUS = [
        Transaksi::PENDING => 'Belum Dibayar',
        Transaksi::PAID => 'Belum Diambil',
        Transaksi::SIAP_DIAMBIL => 'Siap Diambil',
    ];

    /**
     * Kita gunakan __construct untuk menerima ID Mitra dari Controller
     */
    public function __construct(protected int $mitraId)
    {
    }

    /**
     * Teks selalu disimpan sebagai teks. Tanpa ini nama pembeli yang diawali "="
     * akan dijalankan Excel sebagai rumus.
     */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * Query untuk mengambil data dari database.
     */
    public function query()
    {
        return Transaksi::query()
            ->where('mitra_id', $this->mitraId)
            ->with('user', 'detailTransaksi.produk') // Ambil relasi
            ->orderBy('waktu_pemesanan', 'desc')
            ->orderBy('transaksi_id', 'desc');
    }

    /**
     * Menentukan judul (header) kolom di file Excel.
     */
    public function headings(): array
    {
        return [
            'Waktu Pesan',
            'Kode Pesanan',
            'Nama Pembeli',
            'Email Pembeli',
            'Total Poin',
            'Potongan Voucher',
            'Pendapatan Bersih',
            'Status',
            'Detail Produk',
        ];
    }

    /**
     * Memetakan data dari $transaksi ke kolom Excel.
     *
     * @param Transaksi $transaksi
     */
    public function map($transaksi): array
    {
        $detailProduk = $transaksi->detailTransaksi
            ->map(fn ($detail) => $detail->jumlah . 'x ' . ($detail->produk?->nama_produk ?? 'Produk Dihapus'))
            ->implode('; ');

        return [
            $transaksi->waktu_pemesanan->translatedFormat('d M Y, H:i'),
            $transaksi->kodeUntukMitra(),
            $transaksi->user?->nama_lengkap ?? 'User Dihapus',
            $transaksi->user?->email ?? '-',
            $transaksi->total_harga_poin,
            $transaksi->potongan_voucher,
            $transaksi->pendapatan_bersih_mitra,
            self::NAMA_STATUS[$transaksi->status_pemesanan] ?? $transaksi->status_pemesanan,
            $detailProduk,
        ];
    }
}
