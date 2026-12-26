// Animasi saat halaman dibuka, dan layar "Loading" selama menunggu halaman berikutnya.
document.addEventListener('DOMContentLoaded', function() {
    // Tentukan elemen kontainer (untuk animasi fade-in onload)
    let container = document.getElementById('main-content') ||
                    document.getElementById('main-container') ||
                    document.getElementById('auth-form-container') ||
                    document.querySelector('main.container') ||
                    document.querySelector('main') ||
                    document.body;

    if (container && !container.classList.contains('page-transition-enter')) {
        container.classList.add('page-transition-enter');
    }
});

let penutupLoader;

// Fungsi global untuk menampilkan Premium Loader
window.showPremiumLoader = function(batasWaktu = 15000) {
    let loader = document.getElementById('fl-global-loader');
    if (!loader) {
        loader = document.createElement('div');
        loader.id = 'fl-global-loader';
        loader.className = 'fl-loader-overlay';
        loader.innerHTML = `
            <div class="fl-brand-pulse">
                <img src="/images/logo_foodlink_hijau_tanpa_background.png" alt="Foodlink" style="width: 48px; height: auto; object-fit: contain;">
            </div>
            <div class="fl-loader-text">Loading...</div>
        `;
        document.body.appendChild(loader);
    }

    // Memaksa browser merepaint sebelum menambah class
    requestAnimationFrame(() => {
        loader.classList.add('show');
    });

    // Bila halamannya tidak jadi berganti (koneksi putus, unduhan), layar tidak boleh terkunci selamanya.
    clearTimeout(penutupLoader);
    penutupLoader = setTimeout(window.hidePremiumLoader, batasWaktu);
};

window.hidePremiumLoader = function() {
    clearTimeout(penutupLoader);
    document.getElementById('fl-global-loader')?.classList.remove('show');
};

// Modal di dalam elemen yang memakai "transform" atau "backdrop-filter" (kartu dan isi halaman)
// tertutup oleh lapisan gelapnya sendiri, sehingga layar terlihat beku dan tidak bisa diklik.
// Karena itu setiap modal dipindahkan ke <body> tepat sebelum tampil.
document.addEventListener('show.bs.modal', function (event) {
    if (event.target.parentElement !== document.body) {
        document.body.appendChild(event.target);
    }
});

/** Tautan yang benar-benar mengganti halaman ini, bukan unduhan, jangkar, email, atau tab baru. */
function menggantiHalaman(tautan) {
    const target = tautan.getAttribute('target');
    const diHalamanIni = tautan.getAttribute('href').startsWith('#')
        || (tautan.hash !== '' && tautan.href.split('#')[0] === window.location.href.split('#')[0]);

    return (!target || target === '_self')
        && !diHalamanIni
        && /^https?:$/.test(tautan.protocol)
        && !tautan.hasAttribute('download')
        && !tautan.hasAttribute('data-tanpa-loader')
        && !tautan.hasAttribute('data-bs-toggle');
}

// Dipasang di window supaya diperiksa paling akhir: klik atau kiriman formulir yang sudah
// dibatalkan skrip halamannya tidak memunculkan layar Loading yang tidak pernah hilang.
window.addEventListener('click', function (event) {
    const tautan = event.target.closest?.('a[href]');
    const klikBiasa = event.button === 0 && !(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey);

    if (tautan && klikBiasa && !event.defaultPrevented && menggantiHalaman(tautan)) {
        window.showPremiumLoader();
    }
});

window.addEventListener('submit', function (event) {
    if (!event.defaultPrevented && event.target.getAttribute('target') !== '_blank') {
        // Mengunggah foto lewat jaringan seluler bisa lama. Kalau layarnya sudah terbuka, formulirnya dikirim dua kali.
        window.showPremiumLoader(90000);
    }
});

// Hide loader jika pengguna menggunakan tombol BACK/FORWARD dari browser
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.hidePremiumLoader();
    }
});
