// Tanya dulu sebelum mengirim formulir yang punya atribut data-konfirmasi.
//
// Pesannya dititipkan di atribut data, bukan ditulis di dalam onsubmit="confirm('...')":
// nama toko atau nama user yang berisi tanda kutip bisa keluar dari teks itu dan
// menjadi kode yang dijalankan di browser admin.
document.addEventListener('submit', function (event) {
    const pesan = event.target.dataset.konfirmasi;

    if (pesan && !window.confirm(pesan)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
