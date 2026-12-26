// Rekomendasi harga jual di formulir produk mitra. Mitra tetap bebas mengisi harga lain.
document.addEventListener('DOMContentLoaded', function () {
    const kotak = document.getElementById('rekomendasiHarga');
    const bagian = (nama) => kotak.querySelector('[data-' + nama + ']');
    const isian = (id) => document.getElementById(id);
    const rupiah = (n) => 'Rp ' + Number(n).toLocaleString('id-ID');

    let penunda = null;
    let permintaan = 0;
    let harga = null;

    function tampilkan(saran) {
        const sejenis = saran.harga_normal_sejenis;
        harga = saran.harga;
        kotak.classList.toggle('d-none', harga === null && !sejenis && !saran.alasan.length);

        const teksSejenis = sejenis ? `Harga normal produk sejenis di FoodLink ${rupiah(sejenis.min)} sampai ${rupiah(sejenis.maks)}.` : '';
        if (harga === null) {
            bagian('judul').textContent = saran.alasan.length ? 'Belum ada rekomendasi harga jual' : 'Isi harga normal untuk melihat rekomendasi harga jual';
            bagian('rentang').textContent = teksSejenis;
        } else {
            bagian('judul').textContent = `Rekomendasi harga jual ${rupiah(harga)} (potongan ${saran.potongan}%)`;
            bagian('rentang').textContent = `Kisaran yang wajar ${rupiah(saran.rentang.min)} sampai ${rupiah(saran.rentang.maks)}.`;
        }

        const alasan = harga !== null && teksSejenis ? [...saran.alasan, teksSejenis] : saran.alasan;
        bagian('alasan').replaceChildren(...alasan.map((teks) => {
            const butir = document.createElement('li');
            butir.textContent = teks;
            return butir;
        }));
        perbaruiTombol();
    }

    function perbaruiTombol() {
        const dipakai = Number(isian('harga_diskon').value) === harga;
        bagian('pakai').classList.toggle('d-none', harga === null);
        bagian('pakai').disabled = dipakai;
        bagian('pakai').textContent = dipakai ? 'Sudah dipakai' : 'Pakai harga ini';
    }

    async function perbarui() {
        const nomor = ++permintaan;
        if (!isian('kategori_id').value || isian('tipe_penawaran').value === 'Donasi') {
            kotak.classList.add('d-none');
            return;
        }

        const parameter = new URLSearchParams({
            kategori_id: isian('kategori_id').value,
            harga_normal: Math.max(0, Math.round(Number(isian('harga_normal').value) || 0)),
            waktu_kadaluarsa: isian('waktu_kadaluarsa').value,
            produk_id: kotak.dataset.produk,
        });
        try {
            const respons = await fetch(kotak.dataset.alamat + '?' + parameter, { headers: { Accept: 'application/json' } });
            // Jawaban yang datang terlambat tidak boleh menimpa yang lebih baru.
            if (nomor !== permintaan) return;
            if (respons.ok) tampilkan(await respons.json());
            else kotak.classList.add('d-none');
        } catch (kesalahan) {
            kotak.classList.add('d-none');
        }
    }

    ['kategori_id', 'tipe_penawaran', 'harga_normal', 'waktu_kadaluarsa'].forEach((id) => {
        isian(id).addEventListener('input', () => {
            clearTimeout(penunda);
            penunda = setTimeout(perbarui, 400);
        });
    });
    isian('harga_diskon').addEventListener('input', perbaruiTombol);
    bagian('pakai').addEventListener('click', () => {
        isian('harga_diskon').value = harga;
        perbaruiTombol();
    });

    perbarui();
});
