// Memilih titik toko di peta: klik, geser penanda, lokasi perangkat, atau dicari dari alamat.
// Titiknya disimpan di isian tersembunyi latitude dan longitude.
document.addEventListener('DOMContentLoaded', function () {
    const wadah = document.querySelector('[data-peta-lokasi]');
    const lintang = wadah.querySelector('[name=latitude]');
    const bujur = wadah.querySelector('[name=longitude]');
    const status = wadah.querySelector('[data-status]');
    const alamat = document.getElementById('alamat');
    const INDONESIA = [[-11, 95], [6, 141]];
    // Batas dari Nominatim: paling banyak satu permintaan per detik.
    const JEDA_PENCARIAN = 1100;

    let peta = null;
    let penanda = null;
    // Naik setiap kali titiknya ditentukan dengan cara lain, supaya hasil pencarian yang terlambat tidak menimpanya.
    let pencarian = 0;

    function tulis(pesan, galat = false) {
        status.textContent = pesan;
        status.classList.toggle('text-danger', galat);
    }

    function pilih(lat, lng) {
        lintang.value = Number(lat).toFixed(7);
        bujur.value = Number(lng).toFixed(7);
        if (!peta) return;
        if (!penanda) {
            penanda = L.marker([lat, lng], { draggable: true }).addTo(peta);
            penanda.on('dragend', () => tandai(penanda.getLatLng()));
        }
        penanda.setLatLng([lat, lng]);
    }

    /** Titik yang dipilih langsung di peta. */
    function tandai(titik) {
        pencarian++;
        pilih(titik.lat, titik.lng);
        tulis('Lokasi toko sudah ditandai.');
    }

    function menuju(lat, lng, dekat) {
        pilih(lat, lng);
        peta?.setView([lat, lng], dekat);
    }

    if (window.L) {
        peta = L.map(wadah.querySelector('[data-peta]'), { scrollWheelZoom: false });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
        }).addTo(peta);
        peta.on('click', (event) => tandai(event.latlng));

        if (lintang.value && bujur.value) menuju(lintang.value, bujur.value, 17);
        else peta.fitBounds(INDONESIA);
    } else {
        tulis('Peta tidak bisa dimuat. Gunakan tombol di atas, atau muat ulang halaman ini.', true);
    }

    wadah.querySelector('[data-lokasi-saya]').addEventListener('click', function () {
        if (!navigator.geolocation) return tulis('Perangkat ini tidak mendukung pencarian lokasi.', true);
        const nomor = ++pencarian;
        tulis('Mencari lokasi Anda...');
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                if (nomor !== pencarian) return;
                menuju(coords.latitude, coords.longitude, 18);
                tulis('Lokasi Anda sudah ditandai. Geser penandanya bila belum tepat di toko.');
            },
            () => {
                if (nomor !== pencarian) return;
                tulis('Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser, atau klik petanya langsung.', true);
            },
            { enableHighAccuracy: true, timeout: 15000 },
        );
    });

    async function cari(teks) {
        const parameter = new URLSearchParams({ q: teks, format: 'jsonv2', limit: 1, countrycodes: 'id', 'accept-language': 'id' });
        const respons = await fetch('https://nominatim.openstreetmap.org/search?' + parameter);
        if (!respons.ok) throw new Error('Nominatim ' + respons.status);
        return (await respons.json())[0];
    }

    wadah.querySelector('[data-cari-alamat]').addEventListener('click', async function () {
        const bagian = alamat.value.split(/[,\n]/).map((b) => b.trim()).filter(Boolean);
        if (!bagian.length) {
            alamat.focus();
            return tulis('Isi alamat lengkapnya dulu.', true);
        }

        const nomor = ++pencarian;
        this.disabled = true;
        tulis('Mencari alamat di peta...');
        try {
            // Alamat yang terlalu rinci (RT, RW, patokan) sering tidak dikenal, jadi dari depan dipersingkat bertahap.
            for (let mulai = 0; mulai < Math.min(4, bagian.length); mulai++) {
                if (mulai) await new Promise((lanjut) => setTimeout(lanjut, JEDA_PENCARIAN));
                if (nomor !== pencarian) return;
                const hasil = await cari(bagian.slice(mulai).join(', '));
                if (nomor !== pencarian) return;
                if (hasil) {
                    menuju(hasil.lat, hasil.lon, mulai ? 14 : 17);
                    return tulis('Ditemukan di sekitar ' + hasil.display_name + '. Geser penandanya sampai tepat di toko Anda.');
                }
            }
            tulis('Alamat ini tidak ditemukan. Perbesar petanya lalu klik letak toko Anda.', true);
        } catch (kesalahan) {
            if (nomor === pencarian) tulis('Pencarian alamat sedang tidak bisa dipakai. Klik petanya langsung.', true);
        } finally {
            this.disabled = false;
        }
    });
});
