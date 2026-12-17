'use strict';
(() => {
    const select = document.getElementById('classification'), box = document.getElementById('justification-box');
    if (select) {
        const update = () => { const other = select.value !== select.dataset.system; box.hidden = !other; box.querySelector('textarea').required = other; };
        select.addEventListener('change', update);
        update();
    }
    const waiting = document.querySelector('[data-report-status]');
    if (waiting) {
        const poll = async () => { try { if ((await VFA.request(waiting.dataset.reportStatus)).version !== 'pending') { location.reload(); return; } } catch { /* coba lagi */ } setTimeout(poll, 2000); };
        setTimeout(poll, 1500);
    }
    const print = document.querySelector('[data-print]');
    if (print) print.addEventListener('click', () => { const frame = document.querySelector(print.dataset.print); frame.contentWindow.focus(); frame.contentWindow.print(); });
})();
