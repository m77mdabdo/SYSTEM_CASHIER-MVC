// Print button + auto-print when opened from the POS with ?print=1.
(() => {
    'use strict';
    document.querySelector('[data-print]')?.addEventListener('click', () => window.print());
    if (new URLSearchParams(window.location.search).get('print') === '1') {
        window.addEventListener('load', () => setTimeout(() => window.print(), 250));
    }
})();
