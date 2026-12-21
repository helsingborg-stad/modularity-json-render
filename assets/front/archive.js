(() => {
    'use strict';

    function mount(root) {
        const labels = window.modJsonArchiveLabels;
        const client = root.hasAttribute('js-filter-container');
        const size = Number(root.dataset.size);
        const body = root.querySelector('[data-mjr-archive-body]');
        const controls = [...root.querySelectorAll('[data-mjr-param]')];
        const output = root.querySelector('[data-mjr-output] [data-js-pagination-container]');
        const status = root.querySelector('[role=status]');
        const pager = root.querySelector('[data-mjr-pages]');
        const pageTemplate = pager?.querySelector('[data-js-pagination-index]')?.cloneNode(true);
        const tabs = [...root.querySelectorAll('[role=tab]')];
        const presets = [...root.querySelectorAll('[data-mjr-preset]')];
        const search = root.querySelector('[js-filter-input]');
        const searchField = controls.find(field => field.dataset.mjrParam === 'client');
        const facets = [...root.querySelectorAll('[data-js-filter-item]')];
        const formatter = new Intl.NumberFormat(document.documentElement.lang || undefined);
        let page = 1;
        let tab = 0;
        let pending;
        let timer;
        let resetting = false;
        if (!output) return;

        const reset = root.querySelector('[data-mjr-reset]');
        const retry = root.querySelector('[data-mjr-retry]');
        if (reset) {
            const slot = reset.parentElement;
            reset.classList.remove('u-width--100@xs');
            status.after(reset);
            slot.remove();
        }
        retry?.querySelector('button')?.addEventListener('click', () => render());

        function updatePager(count, total, next) {
            const amount = total ?? count;
            status.textContent = !count ? labels.empty : formatter.format(amount) + ' ' + (amount === 1 ? labels.record : labels.records);
            if (!pager) return;
            pager.hidden = page === 1 && !next;
            const prev = pager.querySelector('[data-js-pagination-prev]');
            const forward = pager.querySelector('[data-js-pagination-next]');
            prev.disabled = page === 1;
            forward.disabled = !next;
            const pages = pager.querySelector('[js-table-pagination--links]');
            const last = total === null ? page : Math.ceil(total / size);
            const first = total === null ? page : Math.max(1, Math.min(page - 1, last - 2));
            pages.replaceChildren();
            for (let i = first; i <= Math.min(last, first + 2); i++) {
                const link = pageTemplate.cloneNode(true);
                link.dataset.jsPaginationIndex = i;
                const button = link.querySelector('.c-button');
                button.querySelector('.c-button__label-text').textContent = i;
                button.classList.toggle('c-button__filled--primary', i === page);
                button.classList.toggle('c-button__filled--default', i !== page);
                if (i === page) button.setAttribute('aria-current', 'page');
                else button.removeAttribute('aria-current');
                pages.append(link);
            }
        }

        function localResults() {
            const matching = [...output.querySelectorAll('[js-filter-item]')].filter(item =>
                !facets[item.dataset.jsonRecordIndex]?.classList.contains('u-display--none'));
            const visible = new Set(pager ? matching.slice((page - 1) * size, page * size) : matching);
            for (const item of output.querySelectorAll('[js-filter-item]')) item.hidden = !visible.has(item);
            updatePager(matching.length, matching.length, page * size < matching.length);
        }

        async function render() {
            clearTimeout(timer);
            if (retry) retry.hidden = true;
            if (reset) reset.disabled = !tab && !controls.some(field => field.value);
            if (client) {
                // Municipio Filter treats its input as a regular expression. User input is literal.
                const preset = presets[tab];
                const term = searchField?.value ?? (preset?.dataset.mjrPreset === 'client' ? preset.value : '');
                search.value = term
                    .replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                search.dispatchEvent(new Event('input'));
                localResults();
                return;
            }

            pending?.abort();
            const request = new AbortController();
            pending = request;
            const params = {};
            for (const field of controls) {
                params[field.dataset.mjrParam] = field.tagName === 'SELECT' ? field.value.replace(/^opt-/, '') : field.value;
            }
            const url = new URL(root.dataset.endpoint, location.href);
            url.searchParams.set('id', root.dataset.mjrArchive);
            url.searchParams.set('filters', JSON.stringify(params));
            url.searchParams.set('tabIndex', tab);
            url.searchParams.set('pageIndex', page);
            output.setAttribute('aria-busy', 'true');
            status.textContent = labels.loading;
            try {
                const response = await fetch(url, { signal: request.signal });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (request.signal.aborted) return;
                output.innerHTML = data.html;
                updatePager(data.count, data.total, data.next);
            } catch {
                if (request.signal.aborted) return;
                output.replaceChildren();
                status.textContent = labels.error;
                if (retry) retry.hidden = false;
                if (pager) pager.hidden = true;
            } finally {
                if (!request.signal.aborted) output.setAttribute('aria-busy', 'false');
            }
        }

        function applyTab(index) {
            tab = index;
            page = 1;
            tabs.forEach((button, i) => {
                const active = index === i;
                button.setAttribute('aria-selected', String(active));
                button.setAttribute('aria-expanded', String(active));
                button.tabIndex = active ? 0 : -1;
                const panel = document.getElementById(button.getAttribute('aria-controls'));
                panel?.setAttribute('aria-hidden', String(!active));
                if (active && panel) panel.append(body);
            });
            const selected = tabs[index];
            if (selected) {
                const header = selected.parentElement;
                const bounds = header.getBoundingClientRect();
                const target = selected.getBoundingClientRect();
                if (target.left < bounds.left) header.scrollLeft += target.left - bounds.left;
                if (target.right > bounds.right) header.scrollLeft += target.right - bounds.right;
            }
            if (client && presets[index]) {
                const preset = presets[index];
                resetting = true;
                for (const field of controls) {
                    const value = field.dataset.mjrParam === preset.dataset.mjrPreset ? preset.value : '';
                    if (field.tagName === 'SELECT') {
                        field.value = [...field.options].find(option => option.text.trim() === value)?.value || '';
                        field.dispatchEvent(new Event('change'));
                    } else {
                        field.value = value;
                    }
                }
                resetting = false;
            }
            render();
        }

        tabs.forEach((button, i) => {
            button.addEventListener('click', () => applyTab(i));
            button.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const target = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                    : (i + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                tabs[target].focus();
                tabs[target].click();
            });
        });
        root.querySelector('form')?.addEventListener('submit', event => {
            event.preventDefault();
            page = 1;
            render();
        });
        for (const field of controls) {
            field.addEventListener(field.tagName === 'SELECT' ? 'change' : 'input', () => {
                if (resetting) return;
                pending?.abort();
                page = 1;
                clearTimeout(timer);
                // Run after SelectFilter updates its matching classes.
                timer = setTimeout(render, client || field.tagName === 'SELECT' ? 0 : 300);
            });
        }
        reset?.addEventListener('click', event => {
            event.preventDefault();
            resetting = true;
            for (const field of controls) {
                field.value = '';
                if (field.tagName === 'SELECT') field.dispatchEvent(new Event('change'));
            }
            resetting = false;
            applyTab(0);
        });
        pager?.addEventListener('click', event => {
            event.preventDefault();
            const button = event.target.closest('[data-js-pagination-prev],[data-js-pagination-next],[data-js-pagination-index]');
            if (!button || button.disabled || output.getAttribute('aria-busy') === 'true') return;
            const target = Number(button.dataset.jsPaginationIndex) || page + (button.hasAttribute('data-js-pagination-next') ? 1 : -1);
            if (page === target || target < 1) return;
            page = target;
            render();
        });
        applyTab(0);
        // Municipio may initialise its filters later than the module.
        if (client && document.readyState !== 'complete') {
            window.addEventListener('load', () => {
                for (const field of controls) {
                    if (field.tagName === 'SELECT' && field.value) field.dispatchEvent(new Event('change'));
                }
                render();
            }, { once: true });
        }
    }

    const init = () => document.querySelectorAll('[data-mjr-archive]').forEach(mount);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
