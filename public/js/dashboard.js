'use strict';
(() => {
    const data = JSON.parse(document.getElementById('chart-data').textContent);
    const navy = '#12305a', blue = '#7fa7dd';
    Chart.defaults.font.family = '"Segoe UI", system-ui, sans-serif';
    Chart.defaults.color = '#667085';
    Chart.defaults.maintainAspectRatio = false;
    const whole = {beginAtZero: true, ticks: {precision: 0}, grid: {color: '#eef1f5'}};
    const none = {grid: {display: false}};
    new Chart('c-monthly', {type: 'bar', data: {labels: data.months, datasets: [{label: 'Pemeriksaan selesai', data: data.analyses, backgroundColor: navy, borderRadius: 3}, {label: 'Kasus baru', data: data.cases, backgroundColor: blue, borderRadius: 3}]}, options: {scales: {y: whole, x: none}, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}}}});
    const bars = (id, values) => new Chart(id, {type: 'bar', data: {labels: Object.keys(values), datasets: [{data: Object.values(values), backgroundColor: navy, borderRadius: 3, maxBarThickness: 22}]}, options: {indexAxis: 'y', scales: {x: whole, y: none}, plugins: {legend: {display: false}}}});
    bars('c-formats', data.formats);
    bars('c-findings', data.findings);
    bars('c-results', data.results);
})();
