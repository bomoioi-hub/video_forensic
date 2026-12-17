'use strict';
(() => {
    const form = document.getElementById('upload-form');
    if (!form) return;
    const drop = document.getElementById('drop'), picker = document.getElementById('files'), list = document.getElementById('queue'), start = document.getElementById('start');
    const formats = form.dataset.formats.split(','), max = Number(form.dataset.max);
    const {el} = VFA;
    const items = [];
    let busy = false;
    const size = (n) => { let u = 0; while (n >= 1024 && u < 4) { n /= 1024; u++; } return `${n.toLocaleString('id-ID', {maximumFractionDigits: 1})} ${['B', 'KiB', 'MiB', 'GiB', 'TiB'][u]}`; };

    function add(files) {
        for (const file of files) {
            const ext = file.name.split('.').pop().toLowerCase();
            const problem = !formats.includes(ext) ? `Format .${ext} tidak didukung` : file.size > max ? 'Ukuran melebihi batas' : file.size === 0 ? 'Berkas kosong' : null;
            const item = {file, state: problem ? 'rejected' : 'ready'};
            item.number = el('input', {class: 'form-control form-control-sm', placeholder: 'Nomor barang bukti (otomatis)', 'aria-label': 'Nomor barang bukti', maxlength: 100});
            item.hash = el('input', {class: 'form-control form-control-sm hash', placeholder: 'SHA-256 dari penyerah (opsional)', 'aria-label': 'SHA-256 dari penyerah', pattern: '[0-9a-fA-F]{64}', maxlength: 64});
            item.bar = el('div', {class: 'progress-bar'});
            item.text = el('span', {class: problem ? 'text-danger small' : 'mute small', text: problem || 'Siap diunggah'});
            item.remove = el('button', {type: 'button', class: 'btn-close', 'aria-label': `Hapus ${file.name}`, onclick: () => { if (item.state === 'sending') { item.abort = true; return; } items.splice(items.indexOf(item), 1); item.node.remove(); refresh(); }});
            item.node = el('div', {class: 'border rounded p-3 mb-2'}, el('div', {class: 'd-flex gap-2'}, el('strong', {class: 'text-break', text: file.name}), el('span', {class: 'mute ms-auto text-nowrap', text: size(file.size)}), item.remove),
                problem ? null : el('div', {class: 'row g-2 my-1'}, el('div', {class: 'col-md-5'}, item.number), el('div', {class: 'col-md-7'}, item.hash)), problem ? null : el('div', {class: 'progress my-2', style: 'height:6px'}, item.bar), item.text);
            items.push(item);
            list.append(item.node);
        }
        refresh();
    }
    const refresh = () => { start.disabled = busy || !items.some((i) => i.state === 'ready' || i.state === 'failed'); };

    async function send(item) {
        item.state = 'sending';
        item.abort = false;
        item.text.className = 'mute small';
        const fields = Object.fromEntries(new FormData(form));
        // Sesi yang sudah terbuka dilanjutkan, bukan diulang dari awal.
        if (!item.session) item.session = await VFA.request(form.dataset.store, {method: 'POST', json: {...fields, name: item.file.name, size: item.file.size, evidence_number: item.number.value.trim() || null, source_sha256: item.hash.value.trim() || null}});
        const base = `${form.dataset.base}/${item.session.id}`;
        let offset = item.session.received, failures = 0;
        const began = performance.now(), first = offset;
        while (offset < item.file.size) {
            if (item.abort) { await VFA.request(base, {method: 'DELETE'}); item.session = null; throw new Error('Dibatalkan.'); }
            const chunk = item.file.slice(offset, offset + item.session.chunk);
            try {
                const r = await VFA.request(base, {method: 'PUT', body: chunk, headers: {'Content-Type': 'application/octet-stream', 'Upload-Offset': String(offset)}});
                if (r.received === offset && ++failures > 5) throw new Error('Server tidak menerima potongan berkas.');
                if (r.received !== offset) failures = 0;
                offset = item.session.received = r.received;
            } catch (e) {
                if ((e.status && e.status < 500) || ++failures > 5) throw e;
                item.text.textContent = `Koneksi terganggu, mencoba lagi (${failures})…`;
                await new Promise((done) => setTimeout(done, 1500 * failures));
                continue;
            }
            const percent = offset / item.file.size * 100, speed = (offset - first) / ((performance.now() - began) / 1000);
            item.bar.style.width = `${percent}%`;
            item.text.textContent = `${percent.toFixed(0)}% · ${size(speed)}/detik`;
        }
        item.text.textContent = 'Memeriksa isi berkas…';
        const done = await VFA.request(`${base}/complete`, {method: 'POST'});
        item.state = 'done';
        item.remove.remove();
        item.text.replaceChildren(el('a', {href: done.url, text: `${done.evidence} diterima`}), el('div', {class: 'hash', text: `SHA-256 ${done.sha256}`}));
    }

    start.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        busy = true;
        refresh();
        window.onbeforeunload = () => true;
        for (const item of items.filter((i) => i.state === 'ready' || i.state === 'failed')) {
            try { await send(item); } catch (e) { item.state = 'failed'; item.text.className = 'text-danger small'; item.text.textContent = `${e.message} Tekan Mulai unggah untuk mencoba lagi.`; if (e.status === 422 || e.status === 404) item.session = null; }
        }
        window.onbeforeunload = null;
        busy = false;
        refresh();
    });
    drop.addEventListener('click', () => picker.click());
    drop.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); picker.click(); } });
    picker.addEventListener('change', () => { add(picker.files); picker.value = ''; });
    for (const name of ['dragenter', 'dragover']) drop.addEventListener(name, (e) => { e.preventDefault(); drop.classList.add('over'); });
    for (const name of ['dragleave', 'drop']) drop.addEventListener(name, (e) => { e.preventDefault(); drop.classList.remove('over'); });
    drop.addEventListener('drop', (e) => add(e.dataTransfer.files));
    form.addEventListener('submit', (e) => e.preventDefault());
})();
