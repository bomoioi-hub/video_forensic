'use strict';
/* Fungsi bersama seluruh halaman. */
window.VFA = {
    async request(url, options = {}) {
        const token = document.querySelector('meta[name=csrf-token]').content;
        const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': token, ...(options.headers || {})};
        if (options.json) { headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(options.json); }
        const response = await fetch(url, {credentials: 'same-origin', ...options, headers});
        const data = response.status === 204 ? null : await response.json().catch(() => null);
        if (!response.ok) {
            const detail = data && data.errors ? Object.values(data.errors).flat().join(' ') : data && data.message;
            const error = new Error(response.status === 419 ? 'Sesi berakhir. Muat ulang halaman.' : detail || `Permintaan gagal (${response.status}).`);
            error.status = response.status;
            throw error;
        }
        return data;
    },
    /* Semua teks disisipkan lewat textContent sehingga nama berkas tidak pernah ditafsirkan sebagai HTML. */
    el(tag, attributes = {}, ...children) {
        const node = document.createElement(tag);
        for (const [k, v] of Object.entries(attributes)) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') node.className = v;
            else if (k === 'text') node.textContent = v;
            else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
            else node.setAttribute(k, v === true ? '' : v);
        }
        node.append(...children.filter((c) => c !== null && c !== undefined));
        return node;
    },
    error(e) { Swal.fire({icon: 'error', title: 'Tidak berhasil', text: e.message, confirmButtonColor: '#12305a'}); },
    number(v, digits = 3) { return v === null || v === undefined ? '–' : Number(v).toLocaleString('id-ID', {maximumFractionDigits: digits}); },
};

document.addEventListener('click', (e) => {
    const sidebar = document.getElementById('sidebar');
    if (e.target.closest('[data-toggle-sidebar]')) sidebar.classList.toggle('open');
    else if (sidebar && sidebar.classList.contains('open') && !e.target.closest('#sidebar')) sidebar.classList.remove('open');
});

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!form.dataset.confirm || form.dataset.confirmed) return;
    e.preventDefault();
    Swal.fire({icon: 'question', text: form.dataset.confirm, showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: '#12305a'})
        .then((r) => { if (r.isConfirmed) { form.dataset.confirmed = '1'; form.submit(); } });
});

document.querySelectorAll('[data-verify]').forEach((button) => button.addEventListener('click', async () => {
    button.disabled = true;
    Swal.fire({title: 'Menghitung SHA-256…', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
    try {
        const r = await VFA.request(button.dataset.verify, {method: 'POST'});
        const box = VFA.el('div', {class: 'text-start'}, VFA.el('p', {text: r.message}),
            VFA.el('div', {class: 'small', text: 'Hash penerimaan'}), VFA.el('div', {class: 'hash mb-2', text: r.expected}),
            VFA.el('div', {class: 'small', text: 'Hash terhitung'}), VFA.el('div', {class: 'hash', text: r.computed}));
        await Swal.fire({icon: r.ok ? 'success' : 'error', title: r.ok ? 'Barang bukti utuh' : 'HASH BERBEDA', html: box, background: r.ok ? '#fff' : '#fdecea', confirmButtonColor: r.ok ? '#12305a' : '#b42318', width: 620});
        location.reload();
    } catch (e) { VFA.error(e); } finally { button.disabled = false; }
}));

document.querySelectorAll('[data-chain]').forEach((button) => button.addEventListener('click', async () => {
    button.disabled = true;
    try {
        const r = await VFA.request(button.dataset.chain, {method: 'POST'});
        Swal.fire({icon: r.ok ? 'success' : 'error', title: r.ok ? 'Rantai utuh' : 'Rantai bermasalah', text: r.ok ? `${r.checked} catatan diperiksa dan seluruhnya sesuai.` : `${r.problem}${r.broken_id ? ` (catatan ID ${r.broken_id})` : ''}`, confirmButtonColor: '#12305a'});
    } catch (e) { VFA.error(e); } finally { button.disabled = false; }
}));

if (document.querySelector('[data-autoreload]')) setTimeout(() => location.reload(), 4000);

if (window.jQuery && jQuery.fn.DataTable) {
    jQuery('.datatable').each(function () {
        jQuery(this).DataTable({pageLength: 25, language: {search: 'Cari:', lengthMenu: 'Tampilkan _MENU_ baris', info: '_START_–_END_ dari _TOTAL_', infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_)', zeroRecords: 'Tidak ada yang cocok', emptyTable: 'Belum ada data'}});
    });
}
