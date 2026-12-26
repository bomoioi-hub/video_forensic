'use strict';
(() => {
    const data = JSON.parse(document.getElementById('chart-data').textContent);
    Chart.defaults.font.family = '"Segoe UI", system-ui, sans-serif';
    Chart.defaults.locale = 'id-ID';
    Chart.defaults.color = '#6b6b70';
    Chart.defaults.maintainAspectRatio = false;
    /* Tahun hanya ditulis pada bulan pertama dan setiap Januari. */
    const labels = data.months.map((m, i) => { const [month, year] = m.split(' '); return i === 0 || month === 'Jan' ? [month, year] : month; });
    const bar = {borderRadius: 4, maxBarThickness: 24, categoryPercentage: 0.7};
    new Chart('c-monthly', {type: 'bar', data: {labels, datasets: [{label: 'Pemeriksaan selesai', data: data.analyses, backgroundColor: '#12305a', ...bar}, {label: 'Kasus baru', data: data.cases, backgroundColor: '#c4c4c8', ...bar}]},
        options: {interaction: {mode: 'index', intersect: false}, scales: {y: {beginAtZero: true, ticks: {precision: 0, maxTicksLimit: 6}, border: {display: false}, grid: {color: '#efeff0'}}, x: {ticks: {maxRotation: 0}, border: {color: '#dcdcde'}, grid: {display: false}}},
            plugins: {legend: {display: false}, tooltip: {callbacks: {title: (i) => data.months[i[0].dataIndex]}}}}});
})();
