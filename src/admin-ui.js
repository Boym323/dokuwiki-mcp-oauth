/* Progressive enhancement; no requests, credentials or persisted state. */
(() => {
    'use strict';
    const root = document.getElementById('mcpoauth-admin');
    if (!root) return;
    const nav = root.querySelector('nav');
    const panes = [...root.querySelectorAll('[data-mcp-pane]')];
    if (nav && panes.length) {
        const links = [...nav.querySelectorAll('a[href^="#mcpoauth-"]')];
        function select(id) {
            const valid = id === 'all' || id === 'overview' || panes.some(p => p.dataset.mcpPane === id);
            if (!valid) id = 'overview';
            for (const p of panes) p.hidden = id !== 'all' && p.dataset.mcpPane !== id;
            for (const a of links) {
                const active = a.hash === '#mcpoauth-' + id;
                if (active) a.setAttribute('aria-current', 'true');
                else a.removeAttribute('aria-current');
            }
        }
        for (const a of links) a.addEventListener('click', () => select(a.hash.slice('#mcpoauth-'.length)));
        window.addEventListener('hashchange', () => select(location.hash.slice('#mcpoauth-'.length)));
        select(location.hash.startsWith('#mcpoauth-') ? location.hash.slice('#mcpoauth-'.length) : root.dataset.mcpDefault);
    }
    const filter = root.querySelector('.mcp-filter');
    if (filter) {
        filter.hidden = false;
        const search = filter.querySelector('[data-mcp-search]');
        const missing = filter.querySelector('[data-mcp-missing]');
        function update() {
            const query = search.value.trim().toLowerCase();
            for (const group of root.querySelectorAll('.mcp-format-group')) {
                let shown = 0;
                for (const row of group.querySelectorAll('[data-mcp-format]')) {
                    const visible = (!missing.checked || row.dataset.mcpReady === 'no') &&
                        (!query || row.textContent.toLowerCase().includes(query));
                    row.hidden = !visible;
                    if (visible) shown++;
                }
                group.hidden = !shown;
                if (shown && (query || missing.checked)) group.open = true;
            }
        }
        search.addEventListener('input', update);
        missing.addEventListener('change', update);
    }
})();
