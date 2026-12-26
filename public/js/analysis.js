'use strict';
(() => {
    const ws = document.getElementById('workspace'), {el} = VFA;
    const $ = (id) => document.getElementById(id);
    const player = $('player'), image = $('frame-image'), input = $('frame-number'), pan = $('pan'), lanes = $('lanes');
    const count = Number(ws.dataset.count), first = Number(ws.dataset.first), last = Number(ws.dataset.last), span = Math.max(last - first, 0.001);
    const events = JSON.parse($('timeline-data').textContent);
    const time = (s) => { const ms = Math.round(s * 1000), p = (n, w = 2) => String(n).padStart(w, '0'); return `${p(Math.floor(ms / 3600000))}:${p(Math.floor(ms / 60000) % 60)}:${p(Math.floor(ms / 1000) % 60)}.${p(ms % 1000, 3)}`; };
    let current = null, zoom = 1, ticket = 0;

    /* ---- Penampil frame ---- */
    async function open(number, seek = true) {
        number = Math.min(Math.max(0, Math.round(number)), count - 1);
        input.value = number;
        const mine = ++ticket;
        $('frame-time').textContent = 'Memuat…';
        try {
            const f = await VFA.request(`${ws.dataset.frames}/${number}`);
            if (mine !== ticket) return;
            current = f;
            image.src = f.image;
            $('frame-time').textContent = f.time;
            const m = f.metrics;
            const cells = {Adegan: f.scene ?? '–', Jenis: `${f.type}${f.key ? ' (keyframe)' : ''}`, Resolusi: `${f.width}×${f.height}`, 'Ukuran (byte)': VFA.number(f.bytes, 0), Kecerahan: VFA.number(m.luma, 1), Beda: VFA.number(m.mad, 2), SSIM: VFA.number(m.ssim), Gerak: VFA.number(m.flow, 2), pHash: f.phash || '–'};
            const extra = [['Temuan pada frame ini', f.findings.map((v) => v.title).join(', ')], ['Catatan', f.note]].filter(([, v]) => v);
            $('frame-info').replaceChildren(el('dl', {class: 'metrics'}, ...Object.entries(cells).map(([k, v]) => el('div', {}, el('dt', {text: k}), el('dd', {text: v})))),
                ...extra.map(([k, v]) => el('div', {class: 'small mt-2'}, el('span', {class: 'mute', text: `${k}: `}), v)));
            $('frame-download').href = `${f.image}?download=1`;
            if ($('frame-mark')) $('frame-mark').firstElementChild.className = `bi bi-bookmark${f.bookmarked ? '-fill text-primary' : ''}`;
            if (seek && player.readyState) player.currentTime = Math.max(0, f.seconds - first) + 0.001;
            cursor(f.seconds);
        } catch (e) { if (mine === ticket) $('frame-time').textContent = e.message; }
    }
    document.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => open(Number(input.value) + Number(b.dataset.step))));
    input.addEventListener('change', () => open(Number(input.value)));
    image.addEventListener('error', () => { if (image.getAttribute('src')) $('frame-time').textContent = 'Gambar frame tidak dapat dimuat. Periksa mesin analisis.'; });

    function setZoom(z) {
        zoom = Math.min(8, Math.max(1, z));
        pan.classList.toggle('zoomed', zoom > 1);
        image.style.width = zoom > 1 ? `${pan.clientWidth * zoom}px` : '';
    }
    $('zoom-in').addEventListener('click', () => setZoom(zoom * 1.5));
    $('zoom-out').addEventListener('click', () => setZoom(zoom / 1.5));
    let drag = null;
    pan.addEventListener('pointerdown', (e) => { if (zoom > 1) { e.preventDefault(); drag = {x: e.clientX + pan.scrollLeft, y: e.clientY + pan.scrollTop}; pan.setPointerCapture(e.pointerId); } });
    pan.addEventListener('pointermove', (e) => { if (drag) { pan.scrollLeft = drag.x - e.clientX; pan.scrollTop = drag.y - e.clientY; } });
    pan.addEventListener('pointerup', () => { drag = null; });

    if ($('frame-mark')) $('frame-mark').addEventListener('click', async () => {
        if (!current) return;
        const r = await Swal.fire({title: current.bookmarked ? `Frame ${current.frame} sudah ditandai` : `Tandai frame ${current.frame}`, input: 'textarea', inputValue: current.note || '', inputLabel: 'Catatan (dicetak pada laporan)', showCancelButton: true, showDenyButton: current.bookmarked, confirmButtonText: 'Simpan', denyButtonText: 'Hapus tanda', cancelButtonText: 'Batal', confirmButtonColor: '#12305a'});
        if (r.isDismissed) return;
        try { await VFA.request(`${ws.dataset.frames}/${current.frame}/bookmark`, {method: 'POST', json: {marked: !r.isDenied, note: r.isDenied ? null : r.value}}); await open(current.frame, false); gallery(page); } catch (e) { VFA.error(e); }
    });

    /* ---- Timeline ---- */
    const names = {scene: 'Adegan', visual: 'Visual', audio: 'Audio', metadata: 'Metadata', deepfake: 'Deepfake'};
    const x = (t) => Math.min(100, Math.max(0, (t - first) / span * 100));
    const tracks = [], playhead = el('b');
    const row = (name, kind, track) => { const line = el('div', {class: 'cursor'}); track.append(line); tracks.push(line); lanes.append(el('div', {class: `lane ${kind}`}, el('div', {class: 'lane-name', text: name}), track)); return line; };
    const seekable = (track) => { track.addEventListener('click', (ev) => { const box = track.getBoundingClientRect(); jump(first + (ev.clientX - box.left) / box.width * span); }); return track; };
    /* Penggaris waktu: tiap angka tepat pada posisinya, dan kepala putar membawa kode waktunya. */
    row('', 'ruler', seekable(el('div', {class: 'lane-track'}, ...[0, 0.25, 0.5, 0.75, 1].map((p) => el('span', {class: `tick${p === 1 ? ' end' : ''}`, style: `left:${p * 100}%`, text: time(first + span * p)}))))).append(playhead);
    const strip = JSON.parse(lanes.dataset.strip);
    if (strip.length) row('Cuplikan', 'film', seekable(el('div', {class: 'lane-track'}, ...strip.map((f) => el('img', {src: f.src, alt: '', title: `Frame ${f.frame}`, draggable: 'false'})))));
    for (const [key, label] of Object.entries(names)) {
        const track = el('div', {class: 'lane-track'});
        const rank = {info: 0, low: 1, medium: 2, high: 3};
        for (const e of events.filter((v) => v.lane === key).sort((a, b) => rank[a.severity] - rank[b.severity])) { // yang berat di atas
            const scene = key === 'scene';
            const mark = el('button', {class: `mark ${scene ? 'scene' : `mark-${e.severity}`}`, title: `${e.title} · ${time(e.start)}${e.frame === null ? '' : ` · f${e.frame}`}`, 'aria-label': `${e.title} pada ${time(e.start)}`, style: `left:${x(e.start)}%;width:${Math.max(0, x(e.end) - x(e.start))}%`, text: scene ? e.scene : ''});
            mark.addEventListener('click', (ev) => { ev.stopPropagation(); open(e.frame ?? 0); if (e.finding) highlight(e.finding); });
            track.append(mark);
        }
        seekable(track);
        const line = el('div', {class: 'cursor'});
        track.append(line);
        tracks.push(line);
        lanes.append(el('div', {class: 'lane', 'data-lane': key}, el('div', {class: 'lane-name', text: label}), track));
    }
    const cursor = (t) => {
        playhead.textContent = time(t);
        tracks.forEach((c) => { c.style.left = `${x(t)}%`; c.classList.toggle('flip', x(t) > 80); });
    };
    const jump = async (t) => open(await frameAt(t));
    player.addEventListener('timeupdate', () => { if (!player.paused) cursor(player.currentTime + first); });
    $('grab').addEventListener('click', () => { player.pause(); jump(player.currentTime + first); });

    /* Waktu -> nomor frame: tebakan dari frame rate, lalu dikoreksi dengan timestamp sebenarnya (aman untuk VFR). */
    async function frameAt(t) {
        let lo = 0, hi = count - 1, guess = Math.round((t - first) / span * (count - 1));
        for (let i = 0; i < 12 && lo < hi; i++) {
            guess = Math.min(hi, Math.max(lo, guess));
            const f = await VFA.request(`${ws.dataset.frames}/${guess}`);
            const delta = t - f.seconds, step = span / Math.max(1, count - 1);
            if (Math.abs(delta) <= step * 0.6) return guess;
            if (delta > 0) lo = guess + 1; else hi = guess - 1;
            guess += Math.round(delta / step) || Math.sign(delta);
        }
        return Math.min(count - 1, Math.max(0, guess));
    }
    function highlight(id) {
        const node = $(`finding-${id}`);
        if (!node) return;
        bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-tab=overview]')).show();
        node.animate([{background: '#e9e9eb'}, {background: '#fff'}], 1600);
        node.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    }
    document.querySelectorAll('[data-lane-filter]').forEach((c) => c.addEventListener('change', () => {
        const key = c.dataset.laneFilter;
        lanes.querySelector(`[data-lane=${key}]`).hidden = !c.checked;
        lanes.querySelector(`[data-lane=${key}]`).style.display = c.checked ? '' : 'none';
        document.querySelectorAll(`[data-domain=${key}]`).forEach((n) => { n.style.display = c.checked ? '' : 'none'; });
    }));
    document.addEventListener('click', (e) => { const b = e.target.closest('[data-goto]'); if (b) { open(Number(b.dataset.goto)); ws.scrollIntoView({behavior: 'smooth'}); } });

    /* ---- Galeri dan perbandingan ---- */
    let page = 1, pages = 1;
    async function gallery(p = 1) {
        try {
            const r = await VFA.request(`${ws.dataset.frames}?page=${p}&filter=${$('gallery-filter').value}`);
            page = r.page; pages = r.pages;
            const reason = {scene: 'Adegan', finding: 'Temuan', finding_context: 'Pembanding', interval: 'Berkala', bookmark: 'Ditandai'};
            $('gallery').replaceChildren(...r.data.map((f) => el('button', {class: 'thumb', title: f.note || '', onclick: () => { open(f.frame); ws.scrollIntoView({behavior: 'smooth'}); }}, el('img', {src: f.thumb, alt: `Frame ${f.frame}`, loading: 'lazy'}), el('span', {class: 'mono', text: `${f.time.slice(3)} f${f.frame}`}), el('span', {class: 'mute pt-0', text: f.bookmarked ? 'Ditandai' : reason[f.reason] || f.reason}))));
            if (!r.total) $('gallery').append(el('div', {class: 'mute', text: 'Tidak ada frame pada saringan ini.'}));
            $('page-info').textContent = `Halaman ${page} dari ${pages} (${r.total} frame)`;
            $('prev-page').disabled = page <= 1; $('next-page').disabled = page >= pages;
        } catch (e) { $('gallery').textContent = e.message; }
    }
    $('gallery-filter').addEventListener('change', () => gallery(1));
    $('prev-page').addEventListener('click', () => gallery(page - 1));
    $('next-page').addEventListener('click', () => gallery(page + 1));
    $('compare-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const out = $('compare-result'), button = e.target.querySelector('button');
        button.disabled = true;
        out.textContent = 'Menghitung…';
        try {
            const r = await VFA.request(`${ws.dataset.frames}/compare`, {method: 'POST', json: Object.fromEntries(new FormData(e.target))});
            const pic = (src, label) => el('div', {class: 'col-md-4'}, el('img', {class: 'img-fluid rounded border', src, alt: label}), el('div', {class: 'small mute', text: label}));
            out.replaceChildren(el('div', {class: 'row g-2'}, pic(r.a, 'Frame A'), pic(r.b, 'Frame B'), pic(r.difference, 'Peta selisih (dinormalkan)')),
                el('p', {class: 'mt-2 mb-0', text: r.identical ? 'Kedua frame identik piksel demi piksel.' : `SSIM ${VFA.number(r.ssim, 4)} · PSNR ${VFA.number(r.psnr, 2)} dB · beda rata-rata ${VFA.number(r.mean_difference, 2)} · beda maksimum ${r.max_difference} · jarak histogram ${VFA.number(r.hist_distance)} · jarak pHash ${r.hash_distance} dari 64`}));
        } catch (err) { out.textContent = err.message; } finally { button.disabled = false; }
    });

    /* ---- Catatan temuan ---- */
    document.querySelectorAll('[data-save-note]').forEach((b) => b.addEventListener('click', async () => {
        const field = b.previousElementSibling;
        b.disabled = true;
        try { await VFA.request(field.dataset.note, {method: 'POST', json: {note: field.value}}); b.textContent = 'Tersimpan'; setTimeout(() => { b.textContent = 'Simpan'; }, 1500); } catch (e) { VFA.error(e); } finally { b.disabled = false; }
    }));

    /* ---- Grafik ---- */
    Chart.defaults.locale = 'id-ID';
    Chart.defaults.color = '#6b6b70';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.animation = false;
    let series = null;
    const drawn = new Set();
    const line = (canvas, t, values, extra = {}) => new Chart(canvas, {type: 'line', data: {datasets: [{data: t.map((v, i) => ({x: v, y: values[i]})), borderColor: '#12305a', borderWidth: 1.2, pointRadius: 0, pointHitRadius: 6}]},
        options: {parsing: false, interaction: {mode: 'nearest', axis: 'x', intersect: false}, scales: {x: {type: 'linear', min: t[0], max: t[t.length - 1], ticks: {callback: (v) => `${VFA.number(v, 2)} s`}, grid: {display: false}}, y: {grid: {color: '#efeff0'}}}, plugins: {legend: {display: false}, tooltip: {callbacks: {title: (i) => time(i[0].parsed.x)}}}, onClick: (e, hit, chart) => jump(chart.scales.x.getValueForPixel(e.x)), ...extra}});
    async function charts(tab) {
        if (drawn.has(tab) || !['methods', 'audio'].includes(tab)) return;
        drawn.add(tab);
        try { series ??= await VFA.request(ws.dataset.series); } catch (e) { VFA.error(e); return; }
        if (tab === 'methods') document.querySelectorAll('canvas[data-series]').forEach((c) => line(c, series.series.time, series.series[c.dataset.series]));
        if (tab === 'audio' && series.waveform && $('waveform')) {
            const w = series.waveform, points = (a) => w.t.map((v, i) => ({x: v, y: a[i]}));
            new Chart('waveform', {type: 'line', data: {datasets: [{data: points(w.max), borderColor: '#12305a', borderWidth: 0.6, pointRadius: 0, fill: 1, backgroundColor: '#12305a'}, {data: points(w.min), borderColor: '#12305a', borderWidth: 0.6, pointRadius: 0}]}, options: {parsing: false, events: ['click'], scales: {x: {type: 'linear', min: w.t[0], max: w.t[w.t.length - 1], grid: {display: false}, ticks: {callback: (v) => `${VFA.number(v, 2)} s`}}, y: {min: -1, max: 1, grid: {color: '#efeff0'}}}, plugins: {legend: {display: false}, tooltip: {enabled: false}}, onClick: (e, hit, chart) => jump(chart.scales.x.getValueForPixel(e.x))}});
            line('rms', series.rms.t, series.rms.db);
        }
    }
    document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('shown.bs.tab', () => { charts(b.dataset.tab); history.replaceState(null, '', `?tab=${b.dataset.tab}`); }));

    /* ---- Asisten ---- */
    async function ask(topic, question) {
        const chat = $('chat'), wait = el('div', {class: 'msg mute', text: 'Menyusun jawaban…'});
        chat.append(wait);
        chat.scrollTop = chat.scrollHeight;
        try {
            const r = await VFA.request($('topics').dataset.url, {method: 'POST', json: {topic, question}});
            wait.replaceWith(el('div', {class: 'msg'}, el('div', {class: 'q', text: r.question}), ...r.warnings.map((w) => el('div', {class: 'text-danger small', text: w})), document.createTextNode(r.answer)));
        } catch (e) { wait.textContent = e.message; }
        chat.scrollTop = chat.scrollHeight;
    }
    $('topics').addEventListener('click', (e) => { if (e.target.dataset.topic) ask(e.target.dataset.topic, null); });
    $('ask').addEventListener('submit', (e) => { e.preventDefault(); const q = e.target.question.value.trim(); if (q) { ask('summary', q); e.target.reset(); } });

    const strongest = events.find((e) => e.severity === 'high') || events.find((e) => e.severity === 'medium');
    open(strongest ? strongest.frame : 0, false);
    gallery(1);
    charts(document.querySelector('[data-tab].active').dataset.tab);
})();
