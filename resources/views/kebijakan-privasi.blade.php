<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Kebijakan Privasi - FoodLink</title>
    <meta name="description" content="Kebijakan Privasi FoodLink untuk pengguna aplikasi Android, mitra usaha, dan pengunjung situs web FoodLink." />

    <link rel="icon" href="{{ asset('images/favicon-192x192-rounded.png') }}" sizes="192x192" type="image/png">

    @vite(['resources/js/app.js'])

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/page-transitions.css') }}" rel="stylesheet">

    <style>
        :root {
            --fl-green: #4DB43F;
            --fl-green-dark: #3aa233;
            --fl-bg: #f5fbf6;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 88px;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: var(--fl-bg);
            color: #0f172a;
            line-height: 1.7;
            letter-spacing: -0.01em;
            -webkit-font-smoothing: antialiased;
        }

        .text-fl-green { color: var(--fl-green) !important; }
        .bg-fl-green-subtle { background-color: rgba(77, 180, 63, 0.12) !important; }

        .navbar-sticky-custom {
            box-shadow: 0 1px 0 rgba(6, 20, 10, 0.06);
        }

        .btn-fl-outline {
            background-color: transparent;
            border: 1px solid var(--fl-green);
            color: var(--fl-green);
            padding: 0.55rem 1.1rem;
            font-weight: 600;
            border-radius: 0.65rem;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .btn-fl-outline:hover,
        .btn-fl-outline:focus-visible {
            background-color: var(--fl-green);
            color: #ffffff;
        }

        .policy-container {
            max-width: 820px;
        }

        .policy-card {
            background-color: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 1rem;
            box-shadow: 0 10px 28px -18px rgba(6, 20, 10, 0.18);
        }

        .pasal-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.35rem;
            height: 2.35rem;
            padding: 0 0.55rem;
            border-radius: 0.6rem;
            background-color: rgba(77, 180, 63, 0.14);
            color: #2f7d25;
            font-weight: 700;
            font-size: 0.875rem;
            flex-shrink: 0;
        }

        .policy-list {
            padding-left: 1.15rem;
            margin-bottom: 0;
        }

        .policy-list li + li {
            margin-top: 0.5rem;
        }

        .toc-chip {
            display: inline-block;
            padding: 0.38rem 0.8rem;
            border-radius: 999px;
            background-color: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.1);
            color: #334155;
            font-size: 0.85rem;
            font-weight: 500;
            text-decoration: none;
            transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
        }

        .toc-chip:hover,
        .toc-chip:focus-visible {
            border-color: var(--fl-green);
            color: #2f7d25;
            background-color: rgba(77, 180, 63, 0.08);
        }

        footer {
            background-color: #0f1410;
            border-top-left-radius: 1.5rem;
            border-top-right-radius: 1.5rem;
        }

        footer a {
            display: inline-block;
            transition: color 0.2s ease, transform 0.2s ease;
        }

        footer a:hover {
            color: #ffffff !important;
            transform: translateX(4px);
        }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

    <nav class="navbar navbar-expand-lg navbar-light sticky-top navbar-sticky-custom py-3 bg-white">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-3" href="{{ route('welcome') }}">
                <img src="{{ asset('images/logo_foodlink_hijau_tanpa_background.png') }}" alt="FoodLink Logo" class="img-fluid" style="max-height: 40px;">
                <div class="lh-1">
                    <div class="fw-semibold">FoodLink</div>
                    <div class="text-muted" style="font-size: 0.75rem;">Ekosistem Ekonomi Sirkular</div>
                </div>
            </a>

            <div class="ms-auto">
                <a href="{{ route('welcome') }}" class="btn btn-fl-outline btn-sm text-decoration-none">
                    &larr; Kembali ke Beranda
                </a>
            </div>
        </div>
    </nav>

    <main class="container policy-container py-4 py-md-5 flex-grow-1">
        <header class="mb-4">
            <div class="d-inline-flex align-items-center gap-2 bg-fl-green-subtle text-fl-green px-3 py-1 rounded-pill small fw-semibold mb-3">
                Privasi &amp; Keamanan
            </div>
            <h1 class="h2 fw-bold mb-2">Kebijakan Privasi FoodLink</h1>
            <p class="text-secondary mb-3">
                Keamanan data Anda adalah janji kami. Halaman ini menjelaskan bagaimana FoodLink mengelola data pengguna aplikasi Android maupun mitra usaha di situs web.
            </p>
            <div class="small text-muted">
                Pembaruan terakhir: 26 Desember 2026
            </div>
        </header>

        <nav aria-label="Daftar Pasal Kebijakan Privasi" class="d-flex flex-wrap gap-2 mb-4">
            <a href="#pasal-01" class="toc-chip">01. Informasi Pribadi</a>
            <a href="#pasal-02" class="toc-chip">02. Keamanan</a>
            <a href="#pasal-03" class="toc-chip">03. Data Pesanan</a>
            <a href="#pasal-04" class="toc-chip">04. Lokasi</a>
            <a href="#pasal-05" class="toc-chip">05. Pihak Ketiga</a>
            <a href="#pasal-06" class="toc-chip">06. Kendali &amp; Hapus Akun</a>
        </nav>

        <div class="d-flex flex-column gap-3 gap-md-4">

            <!-- Pasal 01 -->
            <section id="pasal-01" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">01</span>
                    <h2 class="h5 fw-bold mb-0">Informasi Pribadi</h2>
                </div>
                <p class="text-secondary mb-2">
                    Kami menyimpan nama, email, nomor telepon, dan jenis kelamin yang Anda isi saat mendaftar atau memperbarui profil, serta riwayat pesanan dan saldo Foodlink Points Anda. Data ini dipakai untuk menjalankan akun dan pesanan Anda.
                </p>
                <p class="text-secondary mb-0">
                    Khusus bagi <strong>Mitra Usaha</strong> yang mendaftar dan mengelola toko di situs web, kami juga menyimpan nama usaha, email bisnis, nomor telepon, kategori usaha, deskripsi, jam operasional, <strong>alamat toko beserta titik koordinat di peta</strong>, <strong>foto yang diunggah</strong> (logo toko, foto header toko, foto produk, gambar slide promosi, serta berkas bukti sanggahan bila akun diblokir), dan data rekening bank untuk keperluan pencairan dana.
                </p>
            </section>

            <!-- Pasal 02 -->
            <section id="pasal-02" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">02</span>
                    <h2 class="h5 fw-bold mb-0">Keamanan</h2>
                </div>
                <p class="text-secondary mb-2">
                    Data dikirim lewat koneksi terenkripsi (HTTPS). Password akun pembeli, mitra, maupun pengelola disimpan dalam bentuk teracak (<em>hash</em> satu arah), sehingga tidak bisa dibaca siapa pun, termasuk tim kami.
                </p>
                <p class="text-secondary mb-0">
                    Akses aplikasi Android dilindungi token autentikasi yang hanya disimpan selama sesi aktif, sesi situs web dilindungi validasi CSRF dan header keamanan browser, serta berkas bukti sanggahan mitra disimpan dalam keadaan terenkripsi. Kami juga membatasi percobaan masuk yang gagal berulang kali untuk mencegah penyalahgunaan akun.
                </p>
            </section>

            <!-- Pasal 03 -->
            <section id="pasal-03" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">03</span>
                    <h2 class="h5 fw-bold mb-0">Penggunaan Data Pesanan</h2>
                </div>
                <p class="text-secondary mb-2">
                    Riwayat pesanan dipakai untuk menghitung Foodlink Points dan menampilkan ulang transaksi beserta kode pengambilan Anda. Toko tempat Anda memesan melihat nama Anda dan isi pesanannya untuk menyiapkan serta memverifikasi pesanan saat diambil.
                </p>
                <p class="text-secondary mb-2">
                    Ulasan yang Anda kirim setelah pesanan selesai dapat dilihat pengguna lain dengan nama yang disamarkan (misalnya inisial nama belakang). Laporan Anda tentang toko atau produk hanya dibaca oleh admin FoodLink, dan nama Anda tidak diberitahukan ke tokonya.
                </p>
                <p class="text-secondary mb-0">
                    Data transaksi juga diolah secara agregat untuk menampilkan ringkasan penjualan di halaman Insight Mitra. Data pribadi Anda tidak dijual kepada pihak ketiga.
                </p>
            </section>

            <!-- Pasal 04 -->
            <section id="pasal-04" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">04</span>
                    <h2 class="h5 fw-bold mb-0">Lokasi</h2>
                </div>
                <p class="text-secondary mb-2">
                    <strong>Aplikasi Android (Pembeli):</strong> Bila Anda mengizinkan akses lokasi, lokasi ponsel dipakai langsung di ponsel Anda sendiri untuk menghitung jarak dan mengurutkan toko dari yang terdekat. Lokasi perangkat Anda tidak dikirim ke server kami dan tidak disimpan. Izin lokasi bisa dicabut kapan saja di pengaturan ponsel Anda.
                </p>
                <p class="text-secondary mb-0">
                    <strong>Situs Web (Mitra):</strong> Mitra wajib menandai titik lokasi toko di peta saat mendaftar dan dapat memperbaruinya di profil toko agar pembeli dapat melihat letak toko terdekat. Peta pada situs web Mitra menggunakan <strong>OpenStreetMap</strong> dan pencarian alamat <strong>Nominatim</strong>; tombol lokasi browser hanya dipakai untuk menempatkan penanda di formulir sebelum Anda menyimpannya.
                </p>
            </section>

            <!-- Pasal 05 -->
            <section id="pasal-05" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">05</span>
                    <h2 class="h5 fw-bold mb-0">Layanan Pihak Ketiga</h2>
                </div>
                <ul class="policy-list text-secondary">
                    <li>
                        <strong>Midtrans:</strong> Memproses pembayaran pesanan dan pengisian saldo (<em>top-up</em>) Foodlink Points secara aman.
                    </li>
                    <li>
                        <strong>Firebase (Google):</strong> Notifikasi pemberitahuan di aplikasi Android dapat dikirim melalui layanan Firebase Cloud Messaging bila Anda mengizinkan notifikasi.
                    </li>
                    <li>
                        <strong>Google Maps &amp; OpenStreetMap:</strong> Petunjuk arah menuju toko dari aplikasi Android dibuka melalui aplikasi atau situs <strong>Google Maps</strong>, sedangkan pemilihan titik lokasi toko di situs web Mitra menggunakan peta <strong>OpenStreetMap</strong>.
                    </li>
                    <li>
                        <strong>FoodLink AI:</strong> Pesan yang Anda kirim ke FoodLink AI (di aplikasi Android maupun situs web) serta ringkasan statistik toko di halaman Insight Mitra diteruskan ke penyedia layanan AI (<strong>CosmosIn</strong>) untuk dijawab. Jangan menuliskan password atau data rahasia di percakapan AI.
                    </li>
                    <li>
                        <strong>Google Analytics:</strong> Situs web produksi menggunakan Google Analytics untuk statistik kunjungan halaman secara umum.
                    </li>
                </ul>
            </section>

            <!-- Pasal 06 -->
            <section id="pasal-06" class="policy-card p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="pasal-badge">06</span>
                    <h2 id="hapus-akun" class="h5 fw-bold mb-0">Kendali Anda &amp; Cara Menghapus Akun</h2>
                </div>
                <p class="text-secondary mb-2">
                    Anda bisa memperbarui profil dari menu <strong>Pengaturan Akun</strong> di aplikasi Android (atau menu <strong>Profil</strong> di portal web bagi Mitra). Perubahan email atau kata sandi mewajibkan konfirmasi kata sandi saat ini.
                </p>
                <div class="bg-fl-green-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold text-dark mb-2">Cara Menghapus Akun Pelanggan secara Permanen:</div>
                    <ol class="policy-list text-secondary mb-0">
                        <li>Buka aplikasi Android FoodLink, masuk ke menu <strong>Profil &rarr; Keamanan Akun</strong>.</li>
                        <li>Pilih <strong>Hapus Akun Permanen</strong>, lalu masukkan kata sandi Anda untuk konfirmasi (pastikan tidak ada pesanan yang masih berjalan).</li>
                        <li>Setelah dihapus, data pribadi Anda (nama, email, nomor telepon, jenis kelamin, foto profil), sisa Foodlink Points, token akses, serta riwayat chat FoodLink AI akan hilang permanen. Catatan pesanan tetap disimpan tanpa identitas pribadi (<em>Pengguna Dihapus</em>) untuk keperluan pembukuan mitra dan platform.</li>
                    </ol>
                </div>
                <p class="text-secondary mb-0">
                    Jika Anda sudah menghapus aplikasi Android dari ponsel dan tetap ingin mengajukan penghapusan akun, atau jika Anda adalah <strong>Mitra Usaha</strong> yang ingin menutup akun toko, silakan kirim permintaan melalui email ke <a href="mailto:foodlinkmeal@gmail.com" class="text-fl-green fw-semibold text-decoration-none">foodlinkmeal@gmail.com</a> dari alamat email yang terdaftar.
                </p>
            </section>

            <!-- Kontak -->
            <section id="kontak-privasi" class="policy-card p-3 p-sm-4">
                <h2 class="h6 fw-bold mb-2">Hubungi Kami</h2>
                <p class="text-secondary mb-2">
                    Apabila Anda memiliki pertanyaan mengenai kebijakan privasi ini atau ingin mengajukan permintaan terkait data akun Anda, hubungi tim FoodLink melalui:
                </p>
                <ul class="list-unstyled text-secondary small mb-0 d-flex flex-column gap-1">
                    <li>Email: <a href="mailto:foodlinkmeal@gmail.com" class="text-fl-green fw-semibold text-decoration-none">foodlinkmeal@gmail.com</a></li>
                    <li>Telepon / WhatsApp: <a href="tel:+6288215502344" class="text-fl-green fw-semibold text-decoration-none">+62 882 1550 2344</a></li>
                    <li>Lokasi: Yogyakarta, Indonesia</li>
                </ul>
            </section>

        </div>
    </main>

    <footer id="kontak" class="text-white pt-5 pb-4 px-4 mt-5">
        <div class="container">
            <div class="row g-4 align-items-start">
                <div class="col-md-5">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="{{ asset('images/logo_foodlink_putih_tanpa_background.png') }}" alt="FoodLink Logo" class="img-fluid" style="max-height: 42px;">
                        <div class="lh-1">
                            <div class="fw-semibold">FoodLink</div>
                            <div class="small text-white-50">Platform inovatif ekosistem ekonomi sirkular</div>
                        </div>
                    </div>
                    <div class="small text-white-50 d-flex flex-column gap-1">
                        <div>foodlinkmeal@gmail.com</div>
                        <div>+62 882 1550 2344</div>
                        <div>Yogyakarta, Indonesia</div>
                    </div>
                </div>

                <div class="col-6 col-md-3 offset-md-1">
                    <h5 class="h6 fw-bold mb-3">Tautan</h5>
                    <ul class="list-unstyled small text-white-50 d-flex flex-column gap-2">
                        <li><a href="{{ route('welcome') }}" class="text-reset text-decoration-none">Beranda</a></li>
                        <li><a href="{{ route('chat.ai') }}" class="text-reset text-decoration-none">FoodLink AI</a></li>
                        <li><a href="{{ route('mitra.login') }}" class="text-reset text-decoration-none">Portal Mitra</a></li>
                    </ul>
                </div>

                <div class="col-6 col-md-3">
                    <h5 class="h6 fw-bold mb-3">Legal</h5>
                    <ul class="list-unstyled small text-white-50 d-flex flex-column gap-2">
                        <li><a href="{{ route('kebijakan-privasi') }}" class="text-reset text-decoration-none text-white">Kebijakan Privasi</a></li>
                    </ul>
                </div>
            </div>

            <div class="border-top border-secondary border-opacity-25 mt-4 pt-4 text-center small text-white-50">
                &copy; 2026 FoodLink. All rights reserved.
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/page-transitions.js') }}"></script>
</body>
</html>
