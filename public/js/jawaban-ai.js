// Menampilkan jawaban asisten AI: Markdown, tabel, grafik, dan simulator margin.
// Dipakai bersama oleh halaman Chat AI dan halaman Insight mitra. Butuh marked, DOMPurify, dan Chart.js.
window.JawabanAi = (function () {
    const JENIS_GRAFIK = ['bar', 'line', 'pie', 'doughnut'];
    const HIJAU = '#3d9231';

    // Teks dari AI maupun pengguna tidak boleh menjadi kode HTML di halaman ini.
    function aman(teks) {
        const wadah = document.createElement('div');
        wadah.textContent = teks ?? '';
        return wadah.innerHTML.replace(/"/g, '&quot;');
    }

    function markdownAman(teks) {
        if (!window.marked || !window.DOMPurify) return aman(teks).replace(/\n/g, '<br>');
        // Jawaban AI tidak perlu gambar luar, gaya sendiri, atau formulir.
        return DOMPurify.sanitize(marked.parse(teks), { FORBID_TAGS: ['img', 'style', 'form'], FORBID_ATTR: ['style'] });
    }

    // Anti-LaTeX Cleaner (Mencegah tampilan rumus matematika rusak seperti $$\text{...}$$)
    function cleanAntiLatex(text) {
        if (!text) return '';
        let res = text;
        res = res.replace(/\\text\{([^}]+)\}/g, '$1');
        res = res.replace(/\\mathbf\{([^}]+)\}/g, '$1');
        res = res.replace(/\\mathrm\{([^}]+)\}/g, '$1');
        res = res.replace(/\\times/g, '×');
        res = res.replace(/\\div/g, '÷');
        res = res.replace(/\\frac\{([^}]+)\}\{([^}]+)\}/g, '($1 / $2)');
        res = res.replace(/\$\$([\s\S]*?)\$\$/g, '$1');
        res = res.replace(/\\\[([\s\S]*?)\\\]/g, '$1');
        res = res.replace(/\\\(([\s\S]*?)\\\)/g, '$1');
        res = res.replace(/\$([^\$\n]+)\$/g, '$1');
        res = res.replace(/\\\&/g, '&');
        return res;
    }

    // Extract Chart & Calculator Code Blocks to JSON
    function extractAndProcessWidgets(text) {
        let clean = cleanAntiLatex(text);
        const charts = [];
        const calculators = [];

        // Match ```chart { ... } ```
        clean = clean.replace(/```(?:chart|json:chart)\s*([\s\S]*?)\s*```/gi, function(match, jsonStr) {
            try {
                const chartData = JSON.parse(jsonStr.trim());
                if (!Array.isArray(chartData?.data)) return match;
                const id = 'chart-' + Math.random().toString(36).substr(2, 9);
                charts.push({ id, data: chartData });
                return `<div class="ai-chart-placeholder" id="${id}"></div>`;
            } catch (e) {
                return match;
            }
        });

        // Match ```calculator { ... } ```
        clean = clean.replace(/```(?:calculator|json:calculator)\s*([\s\S]*?)\s*```/gi, function(match, jsonStr) {
            try {
                const calcData = JSON.parse(jsonStr.trim());
                if (!calcData) return match;
                const id = 'calc-' + Math.random().toString(36).substr(2, 9);
                calculators.push({ id, data: calcData });
                return `<div class="ai-calc-placeholder" id="${id}"></div>`;
            } catch (e) {
                return match;
            }
        });

        return { markdownText: clean, charts, calculators };
    }

    // Post-Process Widgets (Render Chart.js, Simulator Slider, and Tables)
    function postProcessInteractiveWidgets(container, charts, calculators, judulTabel) {
        // 1. Render Chart.js
        charts.forEach(c => {
            const el = container.querySelector('#' + c.id);
            if (!el) return;
            const card = document.createElement('div');
            card.className = 'ai-chart-card';
            // Jenis yang tidak dikenal membuat Chart.js gagal, jadi digambar sebagai batang.
            const jenis = JENIS_GRAFIK.includes(c.data.type || 'doughnut') ? (c.data.type || 'doughnut') : 'bar';
            const isBar = jenis === 'bar';
            const bersumbu = isBar || jenis === 'line';
            const satuan = c.data.satuan || 'Rp';
            const angka = (n) => satuan === 'Rp'
                ? 'Rp ' + Number(n).toLocaleString('id-ID')
                : Number(n).toLocaleString('id-ID') + ' ' + satuan;
            card.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success bg-opacity-10 text-success p-2 rounded-circle">
                            <i class="fas ${bersumbu ? 'fa-chart-' + jenis : 'fa-chart-pie'}"></i>
                        </span>
                        <span class="chart-title">${aman(c.data.title || 'Grafik Komposisi Biaya & Margin')}</span>
                    </div>
                    <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.72rem;">
                        <i class="fas fa-chart-simple text-success me-1"></i> Interaktif
                    </span>
                </div>
                <div style="position: relative; height: 260px; max-width: 100%;">
                    <canvas></canvas>
                </div>
            `;
            el.replaceWith(card);

            const ctx = card.querySelector('canvas');
            if (window.Chart) {
                new Chart(ctx, {
                    type: jenis,
                    data: {
                        labels: c.data.labels || [],
                        datasets: [{
                            label: satuan === 'Rp' ? 'Nominal (Rp)' : satuan,
                            data: c.data.data.map(Number),
                            // Batang membandingkan panjangnya, jadi satu warna saja sudah cukup.
                            backgroundColor: c.data.colors || (bersumbu ? HIJAU : [
                                '#4DB43F', '#38bdf8', '#fbbf24', '#a855f7', '#f43f5e'
                            ]),
                            borderWidth: 2,
                            borderColor: jenis === 'line' ? HIJAU : '#ffffff',
                            borderRadius: isBar ? 8 : 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: bersumbu ? 0 : '60%',
                        plugins: {
                            legend: {
                                display: !bersumbu,
                                position: 'bottom',
                                labels: {
                                    boxWidth: 14,
                                    padding: 12,
                                    font: { family: 'Inter', size: 12, weight: '500' }
                                }
                            },
                            tooltip: {
                                backgroundColor: 'rgba(15, 23, 42, 0.9)',
                                padding: 10,
                                cornerRadius: 8,
                                callbacks: {
                                    label: function(context) {
                                        const val = context.raw || 0;
                                        const formatted = angka(val);
                                        if (!bersumbu) {
                                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                            const pct = total > 0 ? Math.round((val / total) * 100) : 0;
                                            return ` ${context.label}: ${formatted} (${pct}%)`;
                                        }
                                        return ` ${context.label}: ${formatted}`;
                                    }
                                }
                            }
                        },
                        scales: bersumbu ? {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: angka
                                },
                                grid: { color: '#f1f5f9' }
                            },
                            x: { grid: { display: false } }
                        } : {}
                    }
                });
            }
        });

        // 2. Render Live Profit Simulator (Calculator Widget)
        calculators.forEach(calc => {
            const el = container.querySelector('#' + calc.id);
            if (!el) return;
            const hpp = Number(calc.data.hpp) || 0;
            const defaultMargin = Number(calc.data.defaultMargin) || 40;
            const menu = calc.data.menu || 'Menu Kuliner';

            const card = document.createElement('div');
            card.className = 'ai-calculator-card';
            card.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success bg-opacity-10 text-success p-2 rounded-circle">
                            <i class="fas fa-calculator"></i>
                        </span>
                        <span class="calc-title">Simulator Margin & Laba: ${aman(menu)}</span>
                    </div>
                    <span class="badge bg-success text-white px-2 py-1" style="font-size: 0.75rem;">
                        Modal HPP: Rp ${hpp.toLocaleString('id-ID')}
                    </span>
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold text-muted mb-0">Geser Target Margin Keuntungan:</label>
                        <span class="badge bg-dark px-2 py-1 fs-6 calc-margin-val">${defaultMargin}%</span>
                    </div>
                    <input type="range" class="form-range calc-slider" min="10" max="75" step="5" value="${defaultMargin}">
                    <div class="d-flex justify-content-between text-muted" style="font-size: 0.7rem;">
                        <span>10% (Promo/Volume)</span>
                        <span>40% (Ideal F&B)</span>
                        <span>75% (Premium)</span>
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input calc-ojol-switch" type="checkbox" id="switch-${calc.id}">
                    <label class="form-check-label small text-muted" for="switch-${calc.id}">
                        Hitung harga khusus Ojek Online / GrabFood / GoFood (Komisi 20%)
                    </label>
                </div>
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="calc-stat-box">
                            <div class="text-muted" style="font-size: 0.7rem;">Harga Jual Ideal</div>
                            <div class="fw-bold text-success fs-6 calc-res-price">Rp 0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="calc-stat-box">
                            <div class="text-muted" style="font-size: 0.7rem;">Laba Kotor / Porsi</div>
                            <div class="fw-bold text-primary fs-6 calc-res-profit">Rp 0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="calc-stat-box">
                            <div class="text-muted" style="font-size: 0.7rem;">Profit (100 Porsi)</div>
                            <div class="fw-bold text-dark fs-6 calc-res-total">Rp 0</div>
                        </div>
                    </div>
                </div>
            `;
            el.replaceWith(card);

            const slider = card.querySelector('.calc-slider');
            const marginVal = card.querySelector('.calc-margin-val');
            const ojolSwitch = card.querySelector('.calc-ojol-switch');
            const resPrice = card.querySelector('.calc-res-price');
            const resProfit = card.querySelector('.calc-res-profit');
            const resTotal = card.querySelector('.calc-res-total');

            function updateCalc() {
                const m = Number(slider.value) / 100;
                marginVal.textContent = slider.value + '%';
                let idealPrice = hpp / (1 - m);
                let profit = idealPrice - hpp;
                if (ojolSwitch.checked) {
                    idealPrice = idealPrice / 0.8;
                    profit = (idealPrice * 0.8) - hpp;
                }
                const roundedPrice = Math.ceil(idealPrice / 500) * 500;
                const roundedProfit = Math.round(profit);
                resPrice.textContent = 'Rp ' + roundedPrice.toLocaleString('id-ID');
                resProfit.textContent = 'Rp ' + roundedProfit.toLocaleString('id-ID');
                resTotal.textContent = 'Rp ' + (roundedProfit * 100).toLocaleString('id-ID');
            }

            slider.addEventListener('input', updateCalc);
            ojolSwitch.addEventListener('change', updateCalc);
            updateCalc();
        });

        // 3. Tables Enhancement (Add copy button, sticky wrapper, and row highlight)
        const tables = container.querySelectorAll('table');
        tables.forEach(table => {
            if (table.closest('.interactive-table-card')) return;
            const card = document.createElement('div');
            card.className = 'interactive-table-card';
            card.innerHTML = `
                <div class="interactive-table-header">
                    <span><i class="fas fa-table-list text-success me-2"></i>${aman(judulTabel)}</span>
                    <button type="button" class="btn-copy-table" title="Salin data tabel">
                        <i class="fas fa-copy"></i> <span>Salin Tabel</span>
                    </button>
                </div>
                <div class="table-responsive"></div>
            `;
            table.parentNode.insertBefore(card, table);
            const responsiveDiv = card.querySelector('.table-responsive');
            table.classList.add('table', 'table-hover', 'align-middle');
            responsiveDiv.appendChild(table);

            // Highlight Total HPP row
            table.querySelectorAll('tbody tr').forEach(tr => {
                if (/total\s*hpp|hpp\s*per\s*porsi|total\s*biaya/i.test(tr.textContent)) {
                    tr.classList.add('row-total-hpp');
                }
            });

            // Copy Table to Clipboard as TSV
            const copyBtn = card.querySelector('.btn-copy-table');
            copyBtn.addEventListener('click', () => {
                let tsv = '';
                table.querySelectorAll('tr').forEach(tr => {
                    const rowData = [];
                    tr.querySelectorAll('th, td').forEach(cell => {
                        rowData.push(cell.innerText.trim());
                    });
                    tsv += rowData.join('\t') + '\n';
                });
                navigator.clipboard.writeText(tsv).then(() => {
                    const orig = copyBtn.innerHTML;
                    copyBtn.innerHTML = '<i class="fas fa-check text-success"></i> <span>Tersalin!</span>';
                    setTimeout(() => { copyBtn.innerHTML = orig; }, 2000);
                });
            });
        });
    }

    /** Elemennya harus sudah ada di halaman, karena grafik mengikuti ukuran tempatnya. */
    function tampilkan(elemen, teks, { judulTabel = 'Tabel Rincian Biaya & HPP' } = {}) {
        const { markdownText, charts, calculators } = extractAndProcessWidgets(teks);
        elemen.innerHTML = markdownAman(markdownText);
        postProcessInteractiveWidgets(elemen, charts, calculators, judulTabel);
    }

    return { aman, tampilkan };
})();
