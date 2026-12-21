(() => {
    'use strict';

    const labels = window.modJsonExplorerLabels;
    if (!labels) return;
    const locale = document.documentElement.lang || undefined;
    const number = new Intl.NumberFormat(locale);
    const order = new Intl.Collator(locale, { numeric: true, sensitivity: 'base' });

    function mount(root) {
        const state = { view: '', filters: [], minimum: 1, sort: 0, descending: false };
        const controls = root.querySelector('[data-mjr-controls]');
        const status = root.querySelector('[data-mjr-status]');
        const results = root.querySelector('[data-mjr-results]');
        let result;
        let pending;

        async function load() {
            pending?.abort();
            const request = new AbortController();
            pending = request;
            status.textContent = labels.loading;
            results.setAttribute('aria-busy', 'true');
            try {
                const url = new URL(root.dataset.endpoint, window.location.href);
                url.searchParams.set('id', root.dataset.jsonExplorer);
                url.searchParams.set('view', state.view);
                url.searchParams.set('filters', JSON.stringify(state.filters));
                url.searchParams.set('minimum', state.minimum);
                url.searchParams.set('markup', '1');
                if (!result) url.searchParams.set('controls', '1');
                const response = await fetch(url, { signal: request.signal });
                const data = await response.json();
                if (!response.ok) throw new Error(data.code);
                if (request.signal.aborted) return;
                const initialize = !result;
                result = data;
                state.view = data.view;
                state.minimum = data.minimum;
                if (state.sort >= data.columns.length) state.sort = 0;
                if (initialize) bindControls();
                updateTabs();
                renderResults();
            } catch (error) {
                if (!request.signal.aborted) {
                    status.textContent = error.message === 'dataset_too_large' ? labels.tooLarge : labels.error;
                    results.replaceChildren();
                }
            } finally {
                if (!request.signal.aborted) results.setAttribute('aria-busy', 'false');
            }
        }

        function bindControls() {
            controls.innerHTML = result.controlsHtml;
            const form = controls.querySelector('[data-mjr-filter-form]');
            const selects = [...form.querySelectorAll('select[data-mjr-filter]')];
            const minimum = form.querySelector('input[data-mjr-minimum]');
            let resetting = false;
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                load();
            });
            selects.forEach((select, index) => {
                select.addEventListener('change', () => {
                    const valueIndex = Number(select.value.replace('choice-', ''));
                    state.filters[index] = select.value ? result.filters[index].options[valueIndex] || '' : '';
                    if (!resetting) load();
                });
            });
            minimum.addEventListener('change', () => {
                state.minimum = Math.min(10000, Math.max(result.floor, Math.trunc(minimum.valueAsNumber || result.floor)));
                minimum.value = state.minimum;
                load();
            });
            form.querySelector('[data-mjr-reset]').addEventListener('click', () => {
                state.filters = [];
                state.minimum = result.floor;
                resetting = true;
                selects.forEach((select) => {
                    select.value = '';
                    select.dispatchEvent(new Event('change'));
                });
                resetting = false;
                minimum.value = result.floor;
                load();
            });

            const tabs = [...controls.querySelectorAll('.c-tabs__button[role="tab"]')];
            const views = Object.keys(result.views);
            tabs.forEach((tab, index) => {
                tab.dataset.mjrView = views[index];
                tab.addEventListener('click', () => {
                    state.view = views[index];
                    state.sort = 0;
                    state.descending = false;
                    updateTabs();
                    load();
                });
                tab.addEventListener('keydown', (event) => {
                    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                    const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                        : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                    event.preventDefault();
                    tabs[next].focus();
                    tabs[next].click();
                });
            });
        }

        function updateTabs() {
            for (const tab of controls.querySelectorAll('[data-mjr-view]')) {
                const selected = tab.dataset.mjrView === state.view;
                tab.setAttribute('aria-selected', String(selected));
                tab.setAttribute('aria-expanded', String(selected));
                tab.tabIndex = selected ? 0 : -1;
                const panel = document.getElementById(tab.getAttribute('aria-controls'));
                panel?.setAttribute('aria-hidden', String(!selected));
                if (selected && panel) {
                    panel.append(status, results);
                }
            }
        }

        function renderResults() {
            const units = state.view === 'records'
                ? (result.count === 1 ? labels.record : labels.records)
                : (result.count === 1 ? labels.group : labels.groups);
            status.textContent = result.rows.length ? number.format(result.count) + ' ' + units : labels.empty;
            if (result.count > result.rows.length) {
                status.textContent += '. ' + labels.limited.replace('%s', number.format(result.rows.length));
            }
            results.innerHTML = result.resultsHtml;
            for (const button of results.querySelectorAll('[data-mjr-sort]')) {
                button.addEventListener('click', () => {
                    const index = Number(button.dataset.mjrSort);
                    state.descending = state.sort === index ? !state.descending : false;
                    state.sort = index;
                    sortRows();
                });
            }
            results.querySelector('select[data-mjr-record-sort]')?.addEventListener('change', (event) => {
                state.sort = Number(event.target.value.replace('sort-', ''));
                sortRows();
            });
            results.querySelector('[data-mjr-sort-direction]')?.addEventListener('click', () => {
                state.descending = !state.descending;
                sortRows();
            });
            sortRows();
        }

        function sortRows() {
            const container = results.querySelector('[data-mjr-rows]');
            if (!container) return;
            const rows = [...container.children].filter((row) => row.hasAttribute('data-json-record-index'));
            rows.sort((a, b) => {
                const first = result.rows[Number(a.dataset.jsonRecordIndex)][state.sort];
                const second = result.rows[Number(b.dataset.jsonRecordIndex)][state.sort];
                if (first === null || second === null) return Number(first === null) - Number(second === null);
                const ordering = typeof first === 'number' && typeof second === 'number'
                    ? first - second
                    : order.compare(String(first), String(second));
                return state.descending ? -ordering : ordering;
            }).forEach((row) => container.append(row));
            for (const button of results.querySelectorAll('[data-mjr-sort]')) {
                const heading = button.closest('th');
                if (heading) heading.setAttribute('scope', 'col');
                if (Number(button.dataset.mjrSort) === state.sort) {
                    heading?.setAttribute('aria-sort', state.descending ? 'descending' : 'ascending');
                } else {
                    heading?.removeAttribute('aria-sort');
                }
            }
            for (const heading of container.querySelectorAll('th')) heading.setAttribute('scope', 'row');
            results.querySelector('[data-mjr-sort-direction]')?.setAttribute('aria-pressed', String(state.descending));
        }

        load();
    }

    function init() {
        document.querySelectorAll('[data-json-explorer]').forEach(mount);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
