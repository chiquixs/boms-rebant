document.addEventListener('DOMContentLoaded', function () {
    const startDateInput = document.getElementById('startDate');
    const endDateInput = document.getElementById('endDate');

    if (!startDateInput || !endDateInput) return;

    const rupiah = function (n) {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency', currency: 'IDR', maximumFractionDigits: 0
        }).format(n);
    };

    const numberFormat = function (n) {
        return new Intl.NumberFormat('id-ID').format(n);
    };

    const formatDate = function (s) {
        return new Date(s + 'T00:00:00').toLocaleDateString('id-ID', {
            day: 'numeric', month: 'short', year: 'numeric'
        });
    };

    const escapeHTML = function (value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
        });
    };

    const setText = function (id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    };

    const setHTML = function (id, html) {
        const el = document.getElementById(id);
        if (el) el.innerHTML = html;
    };

    // Jika field status tidak ada, dianggap completed
    // (controller hanya mengirim order COMPLETED)
    const isCompleted = function (item) {
        const code = String(item.status_code || item.status || 'COMPLETED').toUpperCase();
        return code === 'COMPLETED' || item.status_class === 'completed';
    };

    const platformKey = function (name) {
        const n = String(name || '').toLowerCase();
        if (n.indexOf('tiktok') !== -1) return 'tiktok';
        if (n.indexOf('shopee') !== -1) return 'shopee';
        return 'other';
    };

    // Item per transaksi; jika tidak ada rincian, pakai satu baris gabungan
    const itemsOf = function (t) {
        return (t.items && t.items.length)
            ? t.items
            : [{ name: t.product, quantity: t.quantity, total: t.total }];
    };

    const sumTotal = function (list) {
        return list.reduce(function (s, i) { return s + Number(i.total || 0); }, 0);
    };

    let allTransactions = [];
    let completedTransactions = [];
    let isLoading = false;

    /* ---------- DATA ---------- */

    async function getFilteredTransactions() {
        const start = startDateInput.value;
        const end = endDateInput.value;

        if (!start || !end) {
            await window.appAlert({
                tone: 'warning',
                title: 'Tanggal Belum Lengkap',
                message: 'Silakan pilih tanggal awal dan tanggal akhir.',
            });
            return null;
        }

        if (start > end) {
            await window.appAlert({
                tone: 'warning',
                title: 'Rentang Tanggal Tidak Valid',
                message: 'Tanggal awal tidak boleh melebihi tanggal akhir.',
            });
            return null;
        }

        try {
            const response = await fetch(
                window.salesReportUrl + '?start=' + start + '&end=' + end,
                { headers: { 'Accept': 'application/json' } }
            );

            if (!response.ok) throw new Error('HTTP ' + response.status);

            return await response.json();
        } catch (error) {
            console.error('Gagal mengambil data penjualan:', error);
            return null;
        }
    }

    function showLoadError() {
        const message = '<div class="chart-empty">Data gagal dimuat. Coba lagi.</div>';

        setHTML('salesChart', message);
        setHTML('platformChart', message);
        setHTML('productTableBody', '<tr><td colspan="4" class="empty-table">Data gagal dimuat.</td></tr>');
        setHTML('transactionTableBody', '<tr><td colspan="7" class="empty-table">Data gagal dimuat.</td></tr>');
        setText('transactionCount', 'Menampilkan 0 transaksi');
    }

    function updatePeriodLabel() {
        setText('periodLabel',
            'Periode ' + formatDate(startDateInput.value) + ' – ' + formatDate(endDateInput.value));
    }

    /* ---------- RENDER LAYAR ---------- */

    function renderSummary(data, completed) {
        const revenue = sumTotal(data);
        const gmv = sumTotal(completed);
        const units = data.reduce(function (s, i) { return s + Number(i.quantity || 0); }, 0);
        const average = data.length > 0 ? revenue / data.length : 0;

        setText('totalGmv', rupiah(gmv));
        setText('totalRevenue', rupiah(revenue));
        setText('totalProducts', numberFormat(units));
        setText('totalTransactions', numberFormat(data.length));
        setText('averageOrderValue', rupiah(average));
    }

    function renderSalesChart(data) {
        if (data.length === 0) {
            setHTML('salesChart', '<div class="chart-empty">Tidak ada data penjualan pada periode ini.</div>');
            return;
        }

        const daily = {};
        data.forEach(function (item) {
            daily[item.date] = (daily[item.date] || 0) + Number(item.total || 0);
        });

        const dates = Object.keys(daily).sort();
        const max = Math.max(...Object.values(daily), 1);

        setHTML('salesChart', dates.map(function (date) {
            const revenue = daily[date];
            const height = Math.max((revenue / max) * 100, 3);
            const label = new Date(date + 'T00:00:00').toLocaleDateString('id-ID', {
                day: 'numeric', month: 'short'
            });

            return `
                <div class="chart-column">
                    <div class="chart-bar-area">
                        <div class="chart-bar" style="height: ${height}%;">
                            <span class="chart-bar-value">${numberFormat(revenue / 1000)}k</span>
                        </div>
                    </div>
                    <span class="chart-label">${label}</span>
                </div>
            `;
        }).join(''));
    }

    function platformTotals(list) {
        const by = {};
        list.forEach(function (item) {
            const name = item.platform || '-';
            by[name] = (by[name] || 0) + Number(item.total || 0);
        });

        return Object.keys(by)
            .map(function (name) { return { name: name, total: by[name] }; })
            .sort(function (a, b) { return b.total - a.total; });
    }

    function renderPlatformChart(completed) {
        const entries = platformTotals(completed);
        const grand = entries.reduce(function (s, e) { return s + e.total; }, 0);

        if (entries.length === 0 || grand === 0) {
            setHTML('platformChart', '<div class="chart-empty">Belum ada data platform dari transaksi completed.</div>');
            return;
        }

        setHTML('platformChart', entries.map(function (entry) {
            const key = platformKey(entry.name);
            const pct = (entry.total / grand) * 100;
            const otherDot = key === 'other' ? ' style="background:#6B8FB5"' : '';
            const otherFill = key === 'other' ? ';background:#6B8FB5' : '';

            return `
                <div class="platform-item">
                    <div class="platform-info">
                        <span class="platform-name">
                            <span class="platform-dot ${key}-dot"${otherDot}></span>
                            ${escapeHTML(entry.name)}
                        </span>
                        <span class="platform-value">${rupiah(entry.total)}</span>
                    </div>
                    <div class="platform-progress">
                        <div class="platform-progress-fill ${key}-fill"
                             style="width: ${pct}%${otherFill}"></div>
                    </div>
                    <span class="platform-percentage">${pct.toFixed(1)}% dari Total Omzet</span>
                </div>
            `;
        }).join(''));
    }

    function productTotals(data) {
        const products = {};

        data.forEach(function (t) {
            itemsOf(t).forEach(function (it) {
                if (!products[it.name]) products[it.name] = { quantity: 0, revenue: 0 };
                products[it.name].quantity += Number(it.quantity || 0);
                products[it.name].revenue += Number(it.total || 0);
            });
        });

        return Object.keys(products)
            .map(function (name) {
                return { name: name, quantity: products[name].quantity, revenue: products[name].revenue };
            })
            .sort(function (a, b) { return b.quantity - a.quantity; });
    }

    function renderProductTable(data) {
        const list = productTotals(data);

        if (list.length === 0) {
            setHTML('productTableBody',
                '<tr><td colspan="4" class="empty-table">Tidak ada data produk pada periode ini.</td></tr>');
            return;
        }

        setHTML('productTableBody', list.map(function (p, i) {
            return `
                <tr>
                    <td><span class="rank-number">${i + 1}</span></td>
                    <td class="product-name-cell">${escapeHTML(p.name)}</td>
                    <td>${numberFormat(p.quantity)} unit</td>
                    <td>${rupiah(p.revenue)}</td>
                </tr>
            `;
        }).join(''));
    }

    function renderTransactionTable(completed) {
        setHTML('paginationControls', '');

        if (completed.length === 0) {
            setHTML('transactionTableBody',
                '<tr><td colspan="7" class="empty-table">Tidak ada transaksi completed pada periode ini.</td></tr>');
            setText('transactionCount', 'Menampilkan 0 transaksi');
            return;
        }

        setHTML('transactionTableBody', completed.map(function (item) {
            const key = platformKey(item.platform);
            const platformClass = key === 'other' ? '' : key + '-pill';

            return `
                <tr>
                    <td class="product-name-cell">${escapeHTML(item.id)}</td>
                    <td>${formatDate(item.date)}</td>
                    <td>${escapeHTML(item.product)}</td>
                    <td><span class="platform-pill ${platformClass}">${escapeHTML(item.platform)}</span></td>
                    <td>${numberFormat(item.quantity)}</td>
                    <td>${rupiah(item.total)}</td>
                    <td><span class="status-completed">Completed</span></td>
                </tr>
            `;
        }).join(''));

        setText('transactionCount', 'Menampilkan ' + completed.length + ' transaksi');
    }

    function renderReportData(data) {
        allTransactions = data;
        completedTransactions = data.filter(isCompleted);

        updatePeriodLabel();
        renderSummary(allTransactions, completedTransactions);
        renderSalesChart(allTransactions);
        renderPlatformChart(completedTransactions);
        renderProductTable(allTransactions);
        renderTransactionTable(completedTransactions);
    }

    async function updateReport() {
        if (isLoading) return;
        isLoading = true;

        const applyButton = document.getElementById('applyFilter');
        if (applyButton) applyButton.disabled = true;

        try {
            const data = await getFilteredTransactions();

            if (data === null) {
                showLoadError();
                return;
            }

            renderReportData(data);
        } catch (error) {
            console.error('Gagal merender laporan penjualan:', error);
            showLoadError();
        } finally {
            isLoading = false;
            if (applyButton) applyButton.disabled = false;
        }
    }

    /* ---------- EXPORT CSV / EXCEL (per item produk) ---------- */

    const EXPORT_HEADERS = ['ID Transaksi', 'Tanggal', 'Platform', 'Produk', 'Jumlah', 'Subtotal', 'Status'];

    function exportRows(list) {
        const rows = [];

        list.forEach(function (t) {
            itemsOf(t).forEach(function (it) {
                rows.push([
                    t.id, t.date, t.platform, it.name,
                    it.quantity, it.total, t.status || 'Completed'
                ]);
            });
        });

        return rows;
    }

    function getFileName(extension) {
        return 'laporan-penjualan-' + startDateInput.value + '-sampai-' + endDateInput.value + '.' + extension;
    }

    function downloadBlob(blob, fileName) {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = url;
        link.download = fileName;

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        URL.revokeObjectURL(url);
    }

    function exportCSV() {
        if (completedTransactions.length === 0) {
            window.appAlert({
                tone: 'info',
                title: 'Belum Ada Data',
                message: 'Tidak ada transaksi completed untuk diekspor.',
            });
            return;
        }

        const csv = [EXPORT_HEADERS, ...exportRows(completedTransactions)]
            .map(function (row) {
                return row.map(function (v) {
                    return '"' + String(v).replace(/"/g, '""') + '"';
                }).join(',');
            })
            .join('\r\n');

        downloadBlob(new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' }), getFileName('csv'));
    }

    function exportExcel() {
        if (completedTransactions.length === 0) {
            window.appAlert({
                tone: 'info',
                title: 'Belum Ada Data',
                message: 'Tidak ada transaksi completed untuk diekspor.',
            });
            return;
        }

        const head = '<tr>' + EXPORT_HEADERS.map(function (h) { return '<th>' + h + '</th>'; }).join('') + '</tr>';

        const body = exportRows(completedTransactions).map(function (r) {
            return '<tr>' + r.map(function (v) { return '<td>' + escapeHTML(v) + '</td>'; }).join('') + '</tr>';
        }).join('');

        const html = `
            <html><head><meta charset="UTF-8"></head><body>
                <h2>Laporan Penjualan REBANT BOMS</h2>
                <p>Periode: ${escapeHTML(startDateInput.value)} sampai ${escapeHTML(endDateInput.value)}</p>
                <p>Total omzet (completed): ${sumTotal(completedTransactions)}</p>
                <table border="1"><thead>${head}</thead><tbody>${body}</tbody></table>
            </body></html>
        `;

        downloadBlob(
            new Blob([html], { type: 'application/vnd.ms-excel;charset=utf-8;' }),
            getFileName('xls')
        );
    }

    /* ---------- PDF: dicetak lewat iframe dengan CSS sendiri ---------- */

    const PRINT_CSS = `
        @page { size: A4 portrait; margin: 15mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: Arial, sans-serif; font-size: 10px; color: #242722; margin: 0; }
        .head { border-bottom: 2px solid #242722; padding-bottom: 8px; margin-bottom: 14px; }
        .head table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 18px; font-weight: 700; letter-spacing: 1px; }
        .brand small { display: block; font-size: 9px; font-weight: 400; color: #666; letter-spacing: 0; }
        .title { text-align: right; font-size: 13px; font-weight: 700; }
        .title small { display: block; font-size: 9px; font-weight: 400; color: #666; }
        h2 { font-size: 11px; margin: 16px 0 6px; border-bottom: 1px solid #BDBDBD; padding-bottom: 3px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
        .cards td { border: 1px solid #BDBDBD; padding: 8px; width: 20%; vertical-align: top; }
        .cards span { display: block; font-size: 8px; color: #666; }
        .cards strong { display: block; font-size: 12px; margin-top: 3px; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #EDEDED; text-align: left; padding: 5px 6px; font-size: 9px;
                        border-top: 1px solid #BDBDBD; border-bottom: 1px solid #BDBDBD; }
        table.grid td { padding: 4px 6px; border-bottom: 1px solid #E0E0E0; vertical-align: middle; }
        table.grid thead { display: table-header-group; }
        table.grid tr { page-break-inside: avoid; }
        .r { text-align: right; }
        .bar { background: #F0F0F0; height: 10px; width: 100%; }
        .bar i { display: block; height: 10px; background: #8C8C8C; }
        .bar i.tiktok { background: #BDBDBD; }
        .empty { color: #666; padding: 6px 0; }
        .sign { margin: 28px 0 0 auto; width: 200px; text-align: center; page-break-inside: avoid; }
    `;

    function buildPrintHtml(data, completed) {
        const revenue = sumTotal(data);
        const gmv = sumTotal(completed);
        const units = data.reduce(function (s, i) { return s + Number(i.quantity || 0); }, 0);
        const average = data.length ? revenue / data.length : 0;

        // Tren harian
        const daily = {};
        data.forEach(function (t) {
            daily[t.date] = (daily[t.date] || 0) + Number(t.total || 0);
        });
        const dailyKeys = Object.keys(daily).sort();
        const maxDaily = Math.max(...Object.values(daily), 1);

        const dailyHtml = dailyKeys.length
            ? `<table class="grid"><thead><tr><th style="width:90px">Tanggal</th><th>Omzet</th><th class="r" style="width:100px">Nilai</th></tr></thead><tbody>` +
              dailyKeys.map(function (d) {
                  const w = Math.max(daily[d] / maxDaily * 100, 2);
                  return `<tr><td>${formatDate(d)}</td>
                      <td><div class="bar"><i style="width:${w}%"></i></div></td>
                      <td class="r">${rupiah(daily[d])}</td></tr>`;
              }).join('') + `</tbody></table>`
            : `<div class="empty">Tidak ada data penjualan pada periode ini.</div>`;

        // Platform (completed)
        const platforms = platformTotals(completed);
        const platformTotal = Math.max(platforms.reduce(function (s, e) { return s + e.total; }, 0), 1);

        const platformHtml = platforms.length
            ? `<table class="grid"><thead><tr><th style="width:90px">Platform</th><th>Kontribusi</th><th class="r" style="width:100px">Omzet</th><th class="r" style="width:45px">%</th></tr></thead><tbody>` +
              platforms.map(function (p) {
                  const pct = p.total / platformTotal * 100;
                  const cls = platformKey(p.name) === 'tiktok' ? 'tiktok' : '';
                  return `<tr><td>${escapeHTML(p.name)}</td>
                      <td><div class="bar"><i class="${cls}" style="width:${pct}%"></i></div></td>
                      <td class="r">${rupiah(p.total)}</td>
                      <td class="r">${pct.toFixed(1)}%</td></tr>`;
              }).join('') + `</tbody></table>`
            : `<div class="empty">Belum ada data platform dari transaksi completed.</div>`;

        // Produk
        const products = productTotals(data);

        const productHtml = products.length
            ? `<table class="grid"><thead><tr><th style="width:35px">No</th><th>Nama Produk</th><th class="r" style="width:70px">Unit</th><th class="r" style="width:100px">Omzet</th></tr></thead><tbody>` +
              products.map(function (p, i) {
                  return `<tr><td>${i + 1}</td><td>${escapeHTML(p.name)}</td>
                      <td class="r">${numberFormat(p.quantity)}</td><td class="r">${rupiah(p.revenue)}</td></tr>`;
              }).join('') + `</tbody></table>`
            : `<div class="empty">Tidak ada data produk pada periode ini.</div>`;

        // Riwayat transaksi (completed)
        const trxHtml = completed.length
            ? `<table class="grid"><thead><tr><th style="width:80px">ID</th><th style="width:65px">Tanggal</th><th>Produk</th><th style="width:60px">Platform</th><th class="r" style="width:35px">Qty</th><th class="r" style="width:90px">Total</th></tr></thead><tbody>` +
              completed.map(function (t) {
                  return `<tr><td>${escapeHTML(t.id)}</td><td>${formatDate(t.date)}</td>
                      <td>${escapeHTML(t.product)}</td><td>${escapeHTML(t.platform)}</td>
                      <td class="r">${numberFormat(t.quantity)}</td><td class="r">${rupiah(t.total)}</td></tr>`;
              }).join('') + `</tbody></table>`
            : `<div class="empty">Tidak ada transaksi completed pada periode ini.</div>`;

        const today = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });

        return `<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">
            <title>Laporan Penjualan ${escapeHTML(startDateInput.value)} - ${escapeHTML(endDateInput.value)}</title>
            <style>${PRINT_CSS}</style></head><body>

            <div class="head"><table><tr>
                <td><div class="brand">REBANT BOMS<small>Business Operation Management System</small></div></td>
                <td><div class="title">LAPORAN PENJUALAN
                    <small>Periode ${formatDate(startDateInput.value)} – ${formatDate(endDateInput.value)}</small></div></td>
            </tr></table></div>

            <h2 style="margin-top:0">1. Ringkasan</h2>
            <table class="cards"><tr>
                <td><span>Omzet Completed</span><strong>${rupiah(gmv)}</strong></td>
                <td><span>Omzet Semua Status</span><strong>${rupiah(revenue)}</strong></td>
                <td><span>Produk Terjual</span><strong>${numberFormat(units)} unit</strong></td>
                <td><span>Total Transaksi</span><strong>${numberFormat(data.length)}</strong></td>
                <td><span>Rata-rata Transaksi</span><strong>${rupiah(average)}</strong></td>
            </tr></table>

            <h2>2. Tren Penjualan Harian</h2>${dailyHtml}
            <h2>3. Performa Platform (Completed)</h2>${platformHtml}
            <h2>4. Performa Produk</h2>${productHtml}
            <h2>5. Riwayat Transaksi (Completed)</h2>${trxHtml}

            <div class="sign">Malang, ${today}<br>Dicetak oleh,<br><br><br><br><strong>Business Owner</strong></div>
            </body></html>`;
    }

    function exportPDF() {
        if (allTransactions.length === 0) {
            window.appAlert({
                tone: 'info',
                title: 'Belum Ada Data',
                message: 'Tidak ada transaksi untuk diekspor.',
            });
            return;
        }

        const old = document.getElementById('printFrame');
        if (old) old.remove();

        const frame = document.createElement('iframe');
        frame.id = 'printFrame';
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
        document.body.appendChild(frame);

        const doc = frame.contentWindow.document;
        doc.open();
        doc.write(buildPrintHtml(allTransactions, completedTransactions));
        doc.close();

        // Beri waktu render sebelum dialog cetak dibuka
        setTimeout(function () {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        }, 300);
    }

    /* ---------- EVENT ---------- */

    const bind = function (id, handler) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', handler);
    };

    bind('applyFilter', updateReport);
    bind('exportCsv', exportCSV);
    bind('exportExcel', exportExcel);
    bind('exportPdf', exportPDF);

    if (Array.isArray(window.salesReportInitialData)) {
        renderReportData(window.salesReportInitialData);
    } else {
        updateReport();
    }
});