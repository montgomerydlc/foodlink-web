# FoodLink Web

Backend FoodLink: makanan berlebih dari mitra dijual murah atau didonasikan sebelum terbuang.

- **API** untuk aplikasi Android (`foodlink-customer`), lihat `routes/api.php`
- **Panel mitra** di `/mitra`, **panel admin dan superadmin** di `/admin`
- **Beranda** dan **chat AI** di `/` dan `/chat-ai`

Laravel 12, PHP 8.3, Postgres (Supabase), penyimpanan S3 (Supabase), Midtrans, dipasang di Vercel.

## Menjalankan di komputer sendiri

Butuh PHP 8.3 (ekstensi `gd`, `intl`, `zip`, `pdo_sqlite`), Composer, dan Node 20 atau lebih baru.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan storage:link
npx vite build
php artisan serve
```

`DemoSeeder` mengisi data contoh dan menampilkan password `superadmin` satu kali. Akun lainnya:

| Masuk sebagai | Alamat | Akun | Password |
| --- | --- | --- | --- |
| Mitra | `/mitra/login` | `mitra@contoh.test` | `rahasia-123` |
| Pembeli | aplikasi atau `/chat-ai` | `pembeli@contoh.test` | `rahasia-123` |

> **Jangan isi `.env` lokal dengan database atau kunci Midtrans produksi.** Perintah seperti
> `php artisan migrate` akan langsung mengubah data pelanggan. Perintah yang menghapus data
> (`migrate:fresh`, `db:wipe`, dan sejenisnya) ditolak bila database-nya bukan di komputer sendiri.

> `npm run build` dibuat untuk server: ia juga menjalankan `config:cache`, yang membuat perubahan
> `.env` tidak terbaca. Kalau telanjur, jalankan `php artisan optimize:clear`.

## Tes

```bash
composer test
```

Tes memakai SQLite di memori dan Midtrans tiruan, jadi tidak menyentuh data atau layanan
sungguhan. Untuk menjalankannya di Postgres lokal, buat database `foodlink_tes` lalu isi
variabel `TES_POSTGRES` dengan port-nya. GitHub Actions menjalankan keduanya di setiap push.

`tests/Feature/Halaman` membuka setiap halaman panel secara otomatis. Halaman baru ikut diperiksa
tanpa menambah tes: tidak error, teks pengguna di-escape, dan semua tautannya menuju rute yang ada.

## Aturan uang

Semua perhitungan ada di `app/Services/PesananService.php`:

1. Potongan voucher dikurangkan lebih dulu dan ditanggung mitra.
2. PPN dan potongan mitra dihitung dari harga setelah voucher.
3. Biaya layanan ditambahkan ke tagihan pembeli. Pesanan yang harganya nol benar-benar gratis.
4. Stok berkurang saat pesanan lunas. Uang dibagikan saat mitra memasukkan kode dari pembeli.
5. Pembayaran yang masuk untuk pesanan batal, sudah lunas, atau kehabisan stok kembali sebagai poin.

Persentase, biaya layanan, dan batas waktu bayar diatur SuperAdmin di menu Pengaturan. Setiap
perubahan poin tercatat di tabel `mutasi_poin`, setiap pembagian uang di `log_keuangan`.

## Memasang di Vercel

1. Isi Environment Variables seperti di `.env.example`. Yang sering terlewat: `APP_URL`,
   `CRON_SECRET`, dan `MAIL_*` (tanpa itu email lupa kata sandi tidak terkirim).
   Nilai yang sudah ada di `vercel.json` tidak perlu diisi lagi. Jangan mengganti `APP_KEY` yang
   sudah dipakai: bukti sanggahan dienkripsi dengannya. Bila terpaksa, simpan kunci lamanya di
   `APP_PREVIOUS_KEYS`.
2. Jalankan `php artisan migrate --force` ke database produksi **tepat sebelum** versi baru dipasang.
   Cadangkan dulu database-nya.
3. Di dashboard Midtrans, isi Payment Notification URL dengan
   `https://<domain>/api/transaksi/midtrans-callback`. Alamat itu menerima pesanan dan top-up.

Pekerjaan harian dipanggil Vercel Cron lewat `vercel.json`: membatalkan pesanan yang tidak dibayar,
membersihkan token lama, dan mengenkripsi bukti sanggahan dari versi lama yang masih bisa dibuka
siapa saja. Di server biasa, jalankan penjadwal Laravel (`php artisan schedule:run`) setiap menit
lewat cron, atau `php artisan foodlink:harian` untuk menjalankannya sekarang. Enkripsi bukti lama
hanya berjalan lewat `/api/cron/harian`, karena harus memakai `APP_KEY` milik server.
