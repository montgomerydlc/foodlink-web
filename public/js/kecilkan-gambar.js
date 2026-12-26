// Foto ponsel biasanya lebih dari 3 MB, padahal server menolak foto di atas 1 sampai 2 MB, dan kiriman di atas
// 4,5 MB sudah ditolak Vercel dengan halaman galat berbahasa Inggris. Jadi foto besar dikecilkan dulu di browser.
(function () {
    const BATAS_FOTO = 1024 * 1024;
    const BATAS_KIRIMAN = 4 * 1024 * 1024;
    const SISI_TERPANJANG = 1600;
    const disiapkan = new Map();

    async function kecilkan(berkas) {
        if (!berkas.type.startsWith('image/') || berkas.size <= BATAS_FOTO) return berkas;

        const gambar = await createImageBitmap(berkas, { imageOrientation: 'from-image' });
        const skala = Math.min(1, SISI_TERPANJANG / Math.max(gambar.width, gambar.height));
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.round(gambar.width * skala);
        kanvas.height = Math.round(gambar.height * skala);
        const kuas = kanvas.getContext('2d');
        // JPEG tidak mengenal transparan. Tanpa alas putih, bagian yang transparan menjadi hitam.
        kuas.fillStyle = '#ffffff';
        kuas.fillRect(0, 0, kanvas.width, kanvas.height);
        kuas.drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
        gambar.close();

        let hasil = null;
        for (const mutu of [0.85, 0.7, 0.5]) {
            hasil = await new Promise((selesai) => kanvas.toBlob(selesai, 'image/jpeg', mutu));
            if (hasil.size <= BATAS_FOTO) break;
        }
        return new File([hasil], berkas.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    }

    /** Selama ada pesan di isiannya, browser menahan formulirnya dan menampilkan pesan itu. */
    function periksaUkuran(isian) {
        const semua = isian.form ? [...isian.form.querySelectorAll('input[type=file]')] : [isian];
        const jumlah = semua.flatMap((i) => [...i.files]).reduce((total, berkas) => total + berkas.size, 0);
        const terlaluBesar = jumlah > BATAS_KIRIMAN;

        semua.filter((i) => !disiapkan.has(i)).forEach((i) => {
            i.setCustomValidity(terlaluBesar && i.files.length ? 'Ukuran semua berkas paling banyak 4 MB. Pilih berkas yang lebih kecil.' : '');
        });
        if (terlaluBesar) isian.reportValidity();
    }

    document.addEventListener('change', async function (event) {
        const isian = event.target;
        if (!isian.matches('input[type=file]')) return;

        const pilihan = [...isian.files];
        disiapkan.set(isian, pilihan);
        isian.setCustomValidity('Foto sedang disiapkan. Coba lagi sebentar lagi.');
        const hasil = new DataTransfer();
        for (const berkas of pilihan) {
            // Yang tidak bisa dibuka browser dikirim apa adanya, nanti server yang menjelaskan masalahnya.
            hasil.items.add(await kecilkan(berkas).catch(() => berkas));
        }

        // Selagi disiapkan, pengguna bisa saja sudah memilih berkas lain.
        if (disiapkan.get(isian) !== pilihan) return;
        disiapkan.delete(isian);
        if (hasil.files.length) isian.files = hasil.files;
        periksaUkuran(isian);
    });
})();
