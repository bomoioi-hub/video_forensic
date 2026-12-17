'use strict';
(() => {
    const box = document.getElementById('progress');
    if (!box) return;
    const poll = async () => {
        try {
            const r = await VFA.request(box.dataset.url);
            if (!['queued', 'running'].includes(r.status)) { location.reload(); return; }
            box.querySelector('[data-stage]').textContent = r.stage || 'Menunggu';
            box.querySelector('[data-percent]').textContent = `${VFA.number(r.progress, 0)}%`;
            box.querySelector('.progress-bar').style.width = `${r.progress}%`;
            if (r.hint) box.querySelector('[data-hint]').textContent = r.hint;
        } catch (e) { box.querySelector('[data-hint]').textContent = e.message; }
        setTimeout(poll, 2000);
    };
    setTimeout(poll, 1000);
})();
