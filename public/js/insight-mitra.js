// Grafik dan asisten AI di halaman Insight mitra.
document.addEventListener('DOMContentLoaded', function () {
    const data = JSON.parse(document.getElementById('dataInsight').textContent);
    const HIJAU = '#3d9231';
    const REDUP = '#c3d3c0';

    const rupiah = (n) => 'Rp ' + Number(n).toLocaleString('id-ID');
    const ringkas = (n) => n >= 1e6 ? (n / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'
        : n >= 1e3 ? (n / 1e3).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' rb' : String(n);

    function batang(kanvas, label, nilai, warna, tulisNilai, tulisSumbu) {
        if (!kanvas || !window.Chart) return;
        new Chart(kanvas, {
            type: 'bar',
            data: { labels: label, datasets: [{ data: nilai, backgroundColor: warna, maxBarThickness: 24, borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'bottom' }] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: { displayColors: false, padding: 10, callbacks: { label: (titik) => tulisNilai(titik.raw) } },
                },
                scales: {
                    x: { grid: { display: false }, border: { color: '#dfe7dd' }, ticks: { color: '#64748b', maxRotation: 0, autoSkipPadding: 12 } },
                    y: { beginAtZero: true, grid: { color: '#eef3ed' }, border: { display: false }, ticks: { color: '#64748b', precision: 0, maxTicksLimit: 5, callback: tulisSumbu } },
                },
            },
        });
    }

    batang(document.getElementById('grafikPendapatan'), data.pendapatan.label, data.pendapatan.nilai, HIJAU, rupiah, ringkas);
    // Dua jam tersibuk diberi warna penuh, sisanya hanya pembanding.
    batang(
        document.getElementById('grafikJam'),
        data.jam.map((_, jam) => String(jam).padStart(2, '0') + '.00'),
        data.jam,
        data.jam.map((_, jam) => jam === data.jamRamai || jam === data.jamRamai + 1 ? HIJAU : REDUP),
        (n) => n + ' pesanan',
        (n) => n,
    );

    // --- Asisten AI ---
    const percakapan = document.getElementById('aiPercakapan');
    const formulir = document.getElementById('aiFormulir');
    const isian = document.getElementById('aiPesan');
    const sisa = document.getElementById('aiSisa');
    const tombol = [...document.querySelectorAll('#aiContoh button'), formulir.querySelector('button')];
    const riwayat = [];
    let sesi = null;
    let menunggu = false;

    function tulisSisa(jatah) {
        if (jatah) sisa.textContent = jatah.remaining + ' pesan tersisa hari ini';
    }

    function gelembung(kelas) {
        const elemen = document.createElement('div');
        elemen.className = 'insight-pesan ' + kelas;
        percakapan.appendChild(elemen);
        percakapan.scrollTop = percakapan.scrollHeight;
        return elemen;
    }

    async function tanya(pesan) {
        if (!pesan || menunggu) return;
        menunggu = true;
        tombol.forEach((t) => { t.disabled = true; });
        gelembung('saya').textContent = pesan;
        isian.value = '';
        const jawaban = gelembung('');
        jawaban.textContent = 'Membaca data toko...';

        try {
            const respons = await fetch('/api/chat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ message: pesan, history: riwayat.slice(-6), session_id: sesi, konteks: 'insight' }),
            });
            const isi = await respons.json();
            tulisSisa(isi.limit);
            if (isi.success) {
                sesi = isi.session_id;
                riwayat.push({ role: 'user', content: pesan }, { role: 'assistant', content: isi.reply });
                jawaban.classList.add('berisi');
                JawabanAi.tampilkan(jawaban, isi.reply, { judulTabel: 'Tabel' });
            } else {
                jawaban.textContent = isi.message || 'Asisten sedang tidak bisa menjawab.';
            }
        } catch (kesalahan) {
            jawaban.textContent = 'Koneksi terputus. Silakan coba lagi.';
        } finally {
            menunggu = false;
            tombol.forEach((t) => { t.disabled = false; });
            // Jawaban panjang dibaca dari awalnya, bukan dari akhirnya.
            percakapan.scrollTop = jawaban.offsetTop - percakapan.offsetTop - 60;
        }
    }

    formulir.addEventListener('submit', function (event) {
        event.preventDefault();
        tanya(isian.value.trim());
    });
    document.getElementById('aiContoh').addEventListener('click', function (event) {
        const pilihan = event.target.closest('button');
        if (pilihan) tanya(pilihan.dataset.pertanyaan);
    });

    fetch('/api/chat/limit').then((r) => r.json()).then((isi) => tulisSisa(isi.limit)).catch(() => {});
});
