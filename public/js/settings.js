'use strict';
(() => {
    const mode = document.getElementById('assistant_mode');
    const update = () => document.querySelectorAll('[data-mode]').forEach((n) => { n.hidden = n.dataset.mode !== mode.value; });
    mode.addEventListener('change', update);
    update();
})();
