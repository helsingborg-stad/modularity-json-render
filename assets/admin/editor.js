(() => {
    'use strict';

    const config = window.modJsonRender;
    if (!config) return;

    const { createElement: create, Fragment, useEffect, useRef, useState } = wp.element;
    const { Button, CheckboxControl, Notice, PanelBody, SearchControl, SelectControl, Spinner, TabPanel, TextControl, ToggleControl } = wp.components;
    const { InspectorControls } = wp.blockEditor;
    const { labels, options } = config;
    const t = (text) => config.strings[text] || text;
    const views = ['list', 'table', 'accordion', 'accordiontable', 'card', 'box', 'block', 'collection', 'compressed', 'newsitem'];
    const visualViews = views.slice(4);
    const operations = ['min', 'p10', 'median', 'mean', 'p90', 'max'];
    const defaults = { enabled: false, filters: [], groups: [], metrics: [], allowRows: false, minimum: 5 };
    const transferType = 'application/x-municipio-json-render';
    const pointer = (parts) => parts.map((part) => '/' + part.replaceAll('~', '~0').replaceAll('/', '~1')).join('');
    const parts = (path) => path === '' ? [] : path.slice(1).split('/').map((part) => part.replaceAll('~1', '/').replaceAll('~0', '~'));

    function legacySettings() {
        let map;
        try {
            map = JSON.parse(options.fieldMap || '{}') || {};
        } catch {
            map = {};
        }

        const asPointer = map.pathFormat === 'pointer';
        const fields = (group) => (Array.isArray(group) ? group : [])
            .filter((field) => typeof field?.item?.value === 'string')
            .map((field) => ({
                heading: field.heading ?? '',
                prefix: field.prefix ?? '',
                suffix: field.suffix ?? '',
                dateFormat: field.dateFormat ?? '',
                formatters: Array.isArray(field.formatters) ? field.formatters : [],
                item: { value: asPointer ? field.item.value : pointer(field.item.value.split('.')) },
            }));

        return {
            url: options.url || '',
            view: views.includes(options.view) ? options.view : 'list',
            explorer: options.explorer || defaults,
            columns: options.columns || 3,
            fieldMap: {
                pathFormat: 'pointer',
                itemContainer: asPointer ? map.itemContainer ?? '' : (map.itemContainer ? pointer([map.itemContainer]) : ''),
                heading: fields(map.heading),
                content: fields(map.content),
                appearance: map.appearance || {},
            },
        };
    }

    const initial = legacySettings();
    const formatterGroups = { 'Date and time': ['date', 'datetime', 'time'], 'Text': ['trim', 'ucfirst', 'upper', 'lower'], 'Numbers': ['number', 'percent', 'currency'], 'Boolean': ['boolean'] };
    const formatterNames = { date: 'Date', datetime: 'Date and time', time: 'Time', trim: 'Remove surrounding spaces', ucfirst: 'Uppercase first character', upper: 'Uppercase', lower: 'Lowercase', number: 'Number', percent: 'Percent', currency: 'Currency (SEK)', boolean: 'Yes or no' };

    function collections(value, prefix = []) {
        if (!value || typeof value !== 'object' || prefix.length >= 8) return [];
        return Object.entries(value).flatMap(([key, child]) => {
            const path = [...prefix, key];
            if (Array.isArray(child)) return [[pointer(path), path.join(' › ')]];
            return collections(child, path);
        });
    }

    function rowsOf(response, collection) {
        const data = readPath(response, collection);
        return Array.isArray(data) ? data : (data && typeof data === 'object' ? [data] : []);
    }

    function readPath(row, path) {
        return parts(path).reduce(
            (value, key) => value != null && typeof value === 'object' && Object.hasOwn(value, key) ? value[key] : undefined,
            row,
        );
    }

    function fields(rows) {
        const choices = new Map();

        function visit(value, prefix = []) {
            if (choices.size >= 300 || prefix.length >= 8) return;
            if (value !== null && typeof value === 'object') {
                for (const [key, child] of Object.entries(value).slice(0, 300)) visit(child, [...prefix, key]);
            } else {
                choices.set(pointer(prefix), prefix.join(' › ') || labels.item);
            }
        }

        rows.slice(0, 25).forEach((row) => visit(row));
        return choices;
    }

    const choices = (entries) => Array.from(entries, ([value, label]) => ({ value, label }));
    const validImageUrl = (value) => {
        if (typeof value !== 'string' || /\s/.test(value) || !/^https?:\/\//i.test(value)) return false;
        try { const url = new URL(value); return ['http:', 'https:'].includes(url.protocol) && Boolean(url.hostname); } catch { return false; }
    };

    function JsonRenderSettings({ attributes, setAttributes, blockEdit, isSelected }) {
        const settings = attributes.jsonRenderSettings || initial;
        const map = settings.fieldMap;
        const explorer = { ...defaults, ...settings.explorer };
        const supportsDetails = !['list', 'table'].includes(settings.view) || explorer.enabled;
        const [draftUrl, setDraftUrl] = useState(settings.url);
        const [response, setResponse] = useState();
        const [sampleIndex, setSampleIndex] = useState(0);
        const [sampleSearch, setSampleSearch] = useState('');
        const [expandedField, setExpandedField] = useState('');
        const [dimensionSearch, setDimensionSearch] = useState({ filters: '', groups: '' });
        const [target, setTarget] = useState('heading');
        const [dragging, setDragging] = useState(false);
        const [status, setStatus] = useState('');
        const pending = useRef();
        const configured = useRef(settings);
        configured.current = settings;

        useEffect(() => {
            setDraftUrl(settings.url);
        }, [settings.url]);

        useEffect(() => {
            if (settings.url) load(settings.url, false);
            return () => pending.current?.abort();
        }, []);

        function change(update) {
            setAttributes({ jsonRenderSettings: { ...settings, ...update } });
        }

        async function load(url, update = true) {
            const value = url.trim();
            try {
                const parsed = new URL(value);
                if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error();
            } catch {
                setStatus('invalidUrl');
                return;
            }

            pending.current?.abort();
            const request = new AbortController();
            pending.current = request;
            setStatus('loading');

            try {
                const result = await wp.apiFetch({
                    url: config.endpoint,
                    method: 'POST',
                    data: { id: Number(config.postId), url: value },
                    signal: request.signal,
                });
                if (request.signal.aborted) return;
                setResponse(result.data);
                setSampleIndex(0);
                setStatus('loaded');

                if (update) {
                    const current = configured.current;
                    const firstCollection = !current.url && !Array.isArray(result.data)
                        ? collections(result.data)[0]?.[0] ?? ''
                        : current.fieldMap.itemContainer;
                    setAttributes({ jsonRenderSettings: {
                        ...current,
                        url: value,
                        fieldMap: { ...current.fieldMap, itemContainer: firstCollection },
                    } });
                }
            } catch {
                if (!request.signal.aborted) setStatus('loadError');
            }
        }

        const rows = rowsOf(response, map.itemContainer);
        const available = fields(rows);
        const currentIndex = Math.min(sampleIndex, Math.max(0, rows.length - 1));
        const activeTarget = supportsDetails ? target : 'heading';
        const headingLimit = ['list', 'accordion'].includes(settings.view) && !explorer.enabled ? 1 : Infinity;

        function updateExplorer(update) {
            change({ explorer: { ...explorer, ...update } });
        }

        function addField(group, value, allowDuplicate = false) {
            if (!allowDuplicate && map[group].some((field) => field.item.value === value)) return;
            if (!available.has(value) || (group === 'content' && !supportsDetails)) return;
            const field = { item: { value }, heading: available.get(value), prefix: '', suffix: '', dateFormat: '' };
            const list = map[group];
            update(group, group === 'heading' && headingLimit === 1 ? [field, ...list.slice(1)] : [...list, field]);
        }
        const collectionsByPath = new Map([['', labels.root], ...collections(response)]);
        if (!collectionsByPath.has(map.itemContainer)) {
            collectionsByPath.set(map.itemContainer, parts(map.itemContainer).join(' › '));
        }

        function update(group, rows) {
            change({ fieldMap: { ...map, [group]: rows } });
        }

        function fieldRow(group, field, index, visible) {
            const id = 'mjr-' + group + '-' + index;
            const optionsByPath = new Map(available);
            if (!optionsByPath.has(field.item.value)) {
                optionsByPath.set(field.item.value, parts(field.item.value).join(' › ') || labels.item);
            }
            const edit = (properties) => update(group, map[group].map((row, position) =>
                position === index ? { ...row, ...properties } : row));
            const move = (offset) => {
                const rows = [...map[group]];
                [rows[index], rows[index + offset]] = [rows[index + offset], rows[index]];
                update(group, rows);
            };

            function text(key, label) {
                return create(TextControl, {
                    id: id + '-' + key, label, value: field[key], onChange: (value) => edit({ [key]: value }),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                });
            }

            const activeFormatters = [...(field.dateFormat ? [field.dateFormat === 'Y-m-d H:i' ? 'datetime' : 'date'] : []), ...(field.formatters || [])];
            const setFormatters = (formatters) => edit({ dateFormat: '', formatters });
            const currentSample = readPath(rows[currentIndex], field.item.value);
            const sample = currentSample == null || currentSample === '' ? rows.map((row) => readPath(row, field.item.value)).find((value) => value != null && value !== '') : currentSample;
            let formattedSample = sample;
            for (const formatter of activeFormatters) {
                if (formattedSample == null) break;
                if (typeof formattedSample === 'boolean' && formatter !== 'boolean') continue;
                const value = String(formattedSample);
                if (formatter === 'trim') formattedSample = value.trim();
                else if (formatter === 'upper') formattedSample = value.toLocaleUpperCase();
                else if (formatter === 'lower') formattedSample = value.toLocaleLowerCase();
                else if (formatter === 'ucfirst') { const chars = Array.from(value); formattedSample = (chars.shift() || '').toLocaleUpperCase() + chars.join(''); }
                else if (formatter === 'boolean' && typeof formattedSample === 'boolean') formattedSample = formattedSample ? labels.yes : labels.no;
                else if (['date', 'datetime', 'time'].includes(formatter) && /^\d{4}-\d{2}-\d{2}(?:$|T| )/.test(value) && !Number.isNaN(Date.parse(value)) && new Date(value.slice(0, 10) + 'T00:00:00Z').toISOString().slice(0, 10) === value.slice(0, 10)) { const utcValue = /^\d{4}-\d{2}-\d{2}$/.test(value) ? value + 'T00:00:00Z' : /(?:Z|[+-]\d{2}:?\d{2})$/i.test(value) ? value : value.replace(' ', 'T') + 'Z'; const iso = new Date(utcValue).toISOString(); formattedSample = formatter === 'date' ? iso.slice(0, 10) : formatter === 'time' ? iso.slice(11, 16) : iso.slice(0, 10) + ' ' + iso.slice(11, 16); }
                else if (['number', 'percent', 'currency'].includes(formatter) && value.trim() !== '' && Number.isFinite(Number(value))) formattedSample = Number(value).toLocaleString(config.locale.replace('_', '-'), { minimumFractionDigits: formatter === 'number' ? 0 : 2, maximumFractionDigits: formatter === 'number' ? 0 : 2 }) + (formatter === 'percent' ? '%' : formatter === 'currency' ? ' kr' : '');
            }
            return create('div', { className: 'mjr-field-settings' },
                create(SelectControl, {
                    id, label: labels.field, value: field.item.value, options: choices(optionsByPath),
                    onChange: (value) => edit({
                        item: { value },
                        heading: field.heading === optionsByPath.get(field.item.value) ? optionsByPath.get(value) : field.heading,
                    }),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                }),
                text('heading', labels.label),
                text('prefix', labels.prefix),
                text('suffix', labels.suffix),
                create('div', { className: 'mjr-formatters' },
                    create('strong', {}, t('Formatting')),
                    sample != null && typeof sample !== 'object' && create('p', { className: 'mjr-format-example' }, t('Example') + ': ' + String(formattedSample)),
                    ...activeFormatters.map((formatter, position) => create('div', { key: position, className: 'mjr-formatter-row' },
                        create('span', {}, t(formatterNames[formatter] || formatter)),
                        create(Button, { variant: 'tertiary', disabled: position === 0, label: labels.up, onClick: () => { const list = [...activeFormatters]; [list[position - 1], list[position]] = [list[position], list[position - 1]]; setFormatters(list); } }, '↑'),
                        create(Button, { variant: 'tertiary', disabled: position === activeFormatters.length - 1, label: labels.down, onClick: () => { const list = [...activeFormatters]; [list[position + 1], list[position]] = [list[position], list[position + 1]]; setFormatters(list); } }, '↓'),
                        create(Button, { variant: 'tertiary', isDestructive: true, label: t('Remove formatter'), onClick: () => setFormatters(activeFormatters.filter((_, i) => i !== position)) }, '×'))),
                    create('select', { value: '', 'aria-label': t('Add formatter'), disabled: activeFormatters.length >= 10, onChange: (event) => { if (event.target.value) setFormatters([...activeFormatters, event.target.value]); } },
                        create('option', { value: '' }, t('Add formatter')),
                        ...Object.entries(formatterGroups).filter(([groupName]) => sample == null || groupName === 'Text' || (groupName === 'Boolean' && typeof sample === 'boolean') || (groupName === 'Numbers' && typeof sample !== 'boolean' && sample !== '' && sample != null && Number.isFinite(Number(sample))) || (groupName === 'Date and time' && typeof sample === 'string' && /^\d{4}-\d{2}-\d{2}/.test(sample))).map(([groupName, entries]) => create('optgroup', { key: groupName, label: t(groupName) }, ...entries.map((name) => create('option', { key: name, value: name }, t(formatterNames[name]))))))),
            );
        }

        function groupPanel(group, limit) {
            const mapped = map[group].slice(0, limit);
            return create(PanelBody, { title: labels[group], initialOpen: true },
                ...mapped.map((field, index) => fieldRow(group, field, index, mapped.length)),
                mapped.length < limit && create(Button, {
                    id: 'mjr-add-' + group,
                    variant: 'secondary',
                    disabled: !available.size || mapped.length >= limit,
                    onClick: () => addField(group, available.keys().next().value, true),
                }, labels.add),
            );
        }

        function appearanceControls() {
            if (!visualViews.includes(settings.view)) return null;
            const appearance = map.appearance || {};
            const updateAppearance = (name, value) => change({ fieldMap: { ...map, appearance: { ...appearance, [name]: value } } });
            const controls = ['imageAlt', 'link'].map((name) => {
                const paths = new Map([...available].filter(([path]) => path !== ''));
                if (appearance[name] && !paths.has(appearance[name])) paths.set(appearance[name], parts(appearance[name]).join(' › '));
                return create(SelectControl, {
                    key: name, id: 'mjr-appearance-' + name, label: labels[name], value: appearance[name] || '',
                    options: choices([['', labels.none], ...paths]), onChange: (value) => updateAppearance(name, value),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                });
            });
            return create(Fragment, null,
                create(SelectControl, {
                    id: 'mjr-columns', label: labels.columns, value: String(settings.columns || 3),
                    options: choices([['1', '1'], ['2', '2'], ['3', '3'], ['4', '4']]),
                    onChange: (value) => change({ columns: Number(value) }),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                }),
                ...controls,
                ['card', 'block'].includes(settings.view) && create(SelectControl, {
                    label: labels.ratio, value: appearance.ratio || '16:9',
                    options: choices(['1:1', '4:3', '12:16', '16:9'].map((ratio) => [ratio, ratio])),
                    onChange: (value) => updateAppearance('ratio', value),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                }));
        }

        function layoutPicker() {
            return create('div', { className: 'mjr-layout-picker', role: 'group', 'aria-label': labels.view },
                ...views.map((view) => create(Button, {
                    key: view, 'aria-pressed': settings.view === view, 'data-mjr-layout': view,
                    onClick: () => change({ view }),
                }, create('span', { className: 'mjr-tile mjr-tile--' + view, 'aria-hidden': 'true' },
                    ...[0, 1, 2, 3, 4, 5].map((index) => create('span', { key: index }))), labels[view])));
        }

        function samplePanel() {
            const matches = [...available].filter(([path, label]) => {
                const value = readPath(rows[currentIndex], path);
                return value != null && typeof value !== 'object' && label.toLowerCase().includes(sampleSearch.toLowerCase());
            });
            return create(PanelBody, { title: labels.sample, initialOpen: true, className: 'mjr-sample-panel' },
                create('div', { className: 'mjr-sample-navigation' },
                    create(Button, { disabled: currentIndex === 0, onClick: () => setSampleIndex(currentIndex - 1) }, labels.back),
                    create('span', {}, labels.sampleOf.replace('%1$s', currentIndex + 1).replace('%2$s', rows.length)),
                    create(Button, { disabled: currentIndex + 1 >= rows.length, onClick: () => setSampleIndex(currentIndex + 1) }, labels.forward),
                ),
                supportsDetails && create('p', {}, t('Where should this information appear?')),
                supportsDetails ? create(TabPanel, { className: 'mjr-destination-tabs', initialTabName: activeTarget, onSelect: setTarget, tabs: [{ name: 'heading', title: labels.heading }, { name: 'content', title: labels.content }] }, () => sampleContent()) : sampleContent());

            function sampleContent() {
                return create('div', { className: 'mjr-destination-panel' },
                create(SearchControl, { label: labels.searchField, value: sampleSearch, onChange: setSampleSearch }),
                create('div', { className: 'mjr-field-list' },
                    create('div', { className: 'mjr-field-header' }, create('span', {}, t('Field')), create('span', {}, t('Example')), create('span', {})),
                    ...map[activeTarget].map((field, index) => {
                        const path = field.item.value;
                        const name = available.get(path) || parts(path).join(' › ') || labels.item;
                        if (sampleSearch && !name.toLowerCase().includes(sampleSearch.toLowerCase())) return null;
                        const value = readPath(rows[currentIndex], path);
                        const image = (map.appearance || {}).image === path;
                        const validImage = validImageUrl(value);
                        const move = (offset) => { const list = [...map[activeTarget]]; [list[index], list[index + offset]] = [list[index + offset], list[index]]; if (expandedField === activeTarget + '-' + index) setExpandedField(activeTarget + '-' + (index + offset)); else if (expandedField === activeTarget + '-' + (index + offset)) setExpandedField(activeTarget + '-' + index); update(activeTarget, list); };
                        return create('div', { className: 'mjr-field-entry is-selected', key: 'selected-' + index },
                            create('div', { className: 'mjr-field-line', draggable: true, 'data-mjr-sample': path, onDragStart: (event) => { event.dataTransfer.setData(transferType, path); event.dataTransfer.effectAllowed = 'copy'; setDragging(true); }, onDragEnd: () => setDragging(false) },
                                create(Button, { className: 'mjr-field-name', 'aria-expanded': expandedField === activeTarget + '-' + index, onClick: () => setExpandedField(expandedField === activeTarget + '-' + index ? '' : activeTarget + '-' + index) }, (expandedField === activeTarget + '-' + index ? '⌄ ' : '› ') + name),
                                create('span', { className: 'mjr-field-example' }, value == null ? '—' : String(value).replace(/<[^>]*>/g, '').slice(0, 100)),
                                create('div', { className: 'mjr-field-actions' },
                                    visualViews.includes(settings.view) && (validImage || image || (typeof value === 'string' && /^https?:/i.test(value))) && create(Button, { variant: image ? 'primary' : 'secondary', 'aria-pressed': image, disabled: !validImage && !image, onClick: () => change({ fieldMap: { ...map, appearance: { ...(map.appearance || {}), image: image ? '' : path } } }) }, t('Image')),
                                    map[activeTarget].length < (activeTarget === 'heading' ? headingLimit : Infinity) && create(Button, { variant: 'tertiary', label: t('Add another %s').replace('%s', name), onClick: () => addField(activeTarget, path, true) }, '+'),
                                    create(Button, { variant: 'tertiary', disabled: index === 0, label: labels.up + ' ' + name, onClick: () => move(-1) }, '↑'),
                                    create(Button, { variant: 'tertiary', disabled: index === map[activeTarget].length - 1, label: labels.down + ' ' + name, onClick: () => move(1) }, '↓'),
                                    create(Button, { variant: 'tertiary', isDestructive: true, label: labels.remove + ' ' + name, onClick: () => { setExpandedField(''); update(activeTarget, map[activeTarget].filter((_, i) => i !== index)); } }, '×'))),
                            image && !validImage && create('small', { className: 'mjr-invalid-image' }, t('Invalid image URL')),
                            expandedField === activeTarget + '-' + index && fieldRow(activeTarget, field, index, map[activeTarget].length));
                    }),
                    ...matches.filter(([path]) => !map[activeTarget].some((field) => field.item.value === path)).slice(0, 20).map(([path, name]) => {
                        const value = readPath(rows[currentIndex], path);
                        const image = (map.appearance || {}).image === path;
                        const validImage = validImageUrl(value);
                        return create('div', { className: 'mjr-field-entry', key: path },
                            create('div', { className: 'mjr-field-line' },
                                create('span', { className: 'mjr-field-name' }, name),
                                create('span', { className: 'mjr-field-example' }, value == null ? '—' : String(value).replace(/<[^>]*>/g, '').slice(0, 100)),
                                create('div', { className: 'mjr-field-actions' },
                                    create(Button, { variant: 'secondary', draggable: true, 'data-mjr-sample': path, 'aria-pressed': false, label: t('Add %s to %s').replace('%s', name).replace('%s', labels[activeTarget]), onClick: () => addField(activeTarget, path), onDragStart: (event) => { event.dataTransfer.setData(transferType, path); event.dataTransfer.effectAllowed = 'copy'; setDragging(true); }, onDragEnd: () => setDragging(false) }, '+'),
                                    visualViews.includes(settings.view) && (validImage || image || (typeof value === 'string' && /^https?:/i.test(value))) && create(Button, { variant: image ? 'primary' : 'secondary', 'aria-pressed': image, disabled: !validImage && !image, onClick: () => change({ fieldMap: { ...map, appearance: { ...(map.appearance || {}), image: image ? '' : path } } }) }, t('Image')))),
                            visualViews.includes(settings.view) && !validImage && (image || (typeof value === 'string' && /^https?:/i.test(value))) && create('small', { className: 'mjr-invalid-image' }, t('Invalid image URL')));
                    })),
                matches.length === 0 && create('p', {}, t('No matching fields found. Try another search or record.')),
                matches.length > 20 && create('p', {}, labels.moreFields));
            }
        }

        function dropTarget(group) {
            const label = group === 'heading' ? labels.dropHeading : labels.dropContent;
            return create('div', {
                'data-mjr-drop': group,
                style: { display: dragging ? 'block' : 'none', marginBlock: '48px 8px', padding: '12px', border: '2px dashed #2271b1', borderRadius: '4px', background: '#f0f6fc', color: '#1d2327' },
                onDragOver: (event) => {
                    if (!event.dataTransfer.types.includes(transferType)) return;
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'copy';
                },
                onDrop: (event) => {
                    if (!event.dataTransfer.types.includes(transferType)) return;
                    event.preventDefault();
                    event.stopPropagation();
                    addField(group, event.dataTransfer.getData(transferType));
                    setDragging(false);
                },
            }, label);
        }

        function sourceFiltersPanel() {
            const rules = Array.isArray(map.rules) ? map.rules : [];
            const translate = t;
            const editRule = (index, update) => change({ fieldMap: { ...map, rules: rules.map((rule, i) => i === index ? { ...rule, ...update } : rule) } });
            return create(PanelBody, { title: translate('Filter source records'), initialOpen: false },
                create('p', {}, translate('Only records matching every rule are shown. Visitors cannot change these rules.')),
                ...rules.map((rule, index) => create('div', { key: index, className: 'mjr-source-rule' },
                    create(SelectControl, { label: translate('Field'), value: rule.path, options: choices(available), onChange: (path) => editRule(index, { path }) }),
                    create(SelectControl, { label: translate('Condition'), value: rule.operator, options: [
                        { value: 'equals', label: translate('is exactly') }, { value: 'not_equals', label: translate('is not') },
                        { value: 'contains', label: translate('contains') }, { value: 'greater', label: translate('is greater than') },
                        { value: 'less', label: translate('is less than') },
                    ], onChange: (operator) => editRule(index, { operator }) }),
                    create(TextControl, { label: translate('Value'), value: rule.valueEncoded ? decodeURIComponent(escape(atob(rule.valueEncoded))) : rule.value, onChange: (value) => editRule(index, { value: '', valueEncoded: btoa(unescape(encodeURIComponent(value))) }) }),
                    create(Button, { variant: 'tertiary', isDestructive: true, onClick: () => change({ fieldMap: { ...map, rules: rules.filter((_, i) => i !== index) } }) }, translate('Remove rule')),
                )),
                create(Button, { variant: 'secondary', disabled: !available.size || rules.length >= 20, onClick: () => change({ fieldMap: { ...map, rules: [...rules, { path: available.keys().next().value, operator: 'equals', value: '' }] } }) }, translate('Add rule')),
            );
        }

        function explorerPanel() {
            function dimensions(key) {
                const paths = new Map(available);
                for (const field of explorer[key]) paths.set(field.path, field.label);
                return create('div', { className: 'mjr-dimension-section' },
                    create('strong', {}, labels[key]),
                    create(SearchControl, { label: t('Find a field'), value: dimensionSearch[key], onChange: (value) => setDimensionSearch({ ...dimensionSearch, [key]: value }) }),
                    create('div', { className: 'mjr-dimension-list' }, ...Array.from(paths).filter(([path, name]) => name.toLowerCase().includes(dimensionSearch[key].toLowerCase()) || explorer[key].some((field) => field.path === path)).map(([path, name]) => create(CheckboxControl, {
                        key: path, id: 'mjr-' + key + '-' + encodeURIComponent(path), label: name, checked: explorer[key].some((field) => field.path === path),
                        onChange: (checked) => updateExplorer({
                            [key]: checked ? [...explorer[key], { path, label: name }].slice(0, 8) : explorer[key].filter((field) => field.path !== path),
                        }),
                    }))),
                    ...explorer[key].map((field, index) => create(TextControl, {
                        key: field.path, id: 'mjr-' + key + '-label-' + index,
                        label: labels.publicLabel.replace('%s', parts(field.path).join(' › ') || labels.item),
                        value: field.label,
                        onChange: (label) => updateExplorer({
                            [key]: explorer[key].map((entry, position) => position === index ? { ...entry, label } : entry),
                        }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    })));

            }

            function metricRow(metric, index) {
                const paths = new Map(available);
                if (!paths.has(metric.path)) paths.set(metric.path, parts(metric.path).join(' › ') || labels.item);
                const edit = (properties) => updateExplorer({
                    metrics: explorer.metrics.map((entry, position) => position === index ? { ...entry, ...properties } : entry),
                });
                return create(PanelBody, { key: index, title: metric.label, initialOpen: true },
                    create(SelectControl, {
                        id: 'mjr-metric-field-' + index, label: labels.field, value: metric.path, options: choices(paths),
                        onChange: (path) => edit({ path, label: paths.get(path) + ' · ' + labels[metric.operation] }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    }),
                    create(SelectControl, {
                        id: 'mjr-metric-operation-' + index, label: labels.operation, value: metric.operation,
                        options: choices(operations.map((operation) => [operation, labels[operation]])),
                        onChange: (operation) => edit({ operation, label: paths.get(metric.path) + ' · ' + labels[operation] }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    }),
                    create(TextControl, {
                        id: 'mjr-metric-label-' + index, label: labels.label, value: metric.label,
                        onChange: (label) => edit({ label }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    }),
                    create(TextControl, {
                        id: 'mjr-metric-decimals-' + index, label: labels.decimals, type: 'number', min: 0, max: 6,
                        value: metric.decimals ?? 2, onChange: (value) => edit({ decimals: Number(value) }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    }),
                    create(Button, {
                        variant: 'tertiary', isDestructive: true,
                        onClick: () => updateExplorer({ metrics: explorer.metrics.filter((_, position) => position !== index) }),
                    }, labels.removeMetric),
                );
            }

            return create(PanelBody, { title: labels.explorer, initialOpen: false, className: 'mjr-explorer-panel' },
                create(ToggleControl, {
                    className: 'mjr-opt-in', label: labels.enableExplorer, checked: Boolean(explorer.enabled),
                    onChange: (enabled) => updateExplorer({ enabled }),
                }),
                explorer.enabled && create(Fragment, null,
                    dimensions('filters'), dimensions('groups'),
                    create(TextControl, {
                        id: 'mjr-minimum', label: labels.minimum, type: 'number', min: 1, max: 10000,
                        value: explorer.minimum, onChange: (value) => updateExplorer({ minimum: Number(value) }),
                        __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                    }),
                    create('div', { className: 'mjr-privacy-group' }, create(ToggleControl, {
                        className: 'mjr-opt-in', label: labels.allowRows, help: labels.allowRowsHelp, checked: explorer.allowRows,
                        onChange: (allowRows) => updateExplorer({ allowRows }),
                    }),
                    create('p', {}, labels.privacyNote)),
                    !explorer.groups.length && !explorer.allowRows && create(Notice, { status: 'warning', isDismissible: false }, labels.requireGroup),
                    create('div', { className: 'mjr-statistics' }, create('strong', {}, labels.metrics),
                    ...explorer.metrics.map(metricRow),
                    create(Button, {
                        id: 'mjr-add-metric', variant: 'secondary', disabled: !available.size || explorer.metrics.length >= 30,
                        onClick: () => {
                            const [path, name] = available.entries().next().value;
                            updateExplorer({ metrics: [...explorer.metrics, { path, label: name + ' · ' + labels.mean, operation: 'mean' }] });
                        },
                    }, labels.metric)),
                ));
        }

        const isError = ['invalidUrl', 'loadError'].includes(status);
        const inspector = create(InspectorControls, null,
            create(PanelBody, { title: labels.source, initialOpen: true },
                create(TextControl, {
                    id: 'mjr-url', label: labels.url, type: 'url', value: draftUrl,
                    onChange: (value) => {
                        pending.current?.abort();
                        setDraftUrl(value);
                        setStatus(value.trim() === settings.url ? '' : 'urlChanged');
                    },
                    onKeyDown: (event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            load(draftUrl);
                        }
                    },
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                }),
                create(Button, {
                    variant: 'secondary', disabled: status === 'loading', onClick: () => load(draftUrl),
                }, labels.load),
                status === 'loading' && create(Spinner),
                status && create(Notice, { status: isError ? 'error' : 'info', isDismissible: false }, labels[status]),
            ),
            rows.length > 0 && create('div', { className: 'mjr-summary' }, create('strong', {}, t('Your selection')), create('p', {}, labels[settings.view] + ' · ' + labels.heading + ': ' + map.heading.length + (supportsDetails ? ' · ' + labels.content + ': ' + map.content.length : ''))),
            settings.url && !rows.length && status !== 'loading' && create('p', { className: 'mjr-summary' }, t('Load data and choose a collection containing records to continue.')),
            settings.url && create(PanelBody, { title: labels.configure, initialOpen: true },
                create(SelectControl, {
                    id: 'mjr-collection', label: labels.collection, value: map.itemContainer,
                    options: choices(collectionsByPath),
                    onChange: (itemContainer) => change({ fieldMap: { ...map, itemContainer } }),
                    __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                }),
                create('p', {}, t('Choose how the records will look on the page.')),
                layoutPicker(),
                visualViews.includes(settings.view) && create(PanelBody, { title: t('Images and appearance'), initialOpen: false }, appearanceControls()),
            ),
            rows.length > 0 && samplePanel(),
            rows.length > 0 && sourceFiltersPanel(),
            rows.length > 0 && explorerPanel(),
        );

        return create(Fragment, null, inspector, blockEdit,
            isSelected && rows.length > 0 && dropTarget('heading'),
            isSelected && rows.length > 0 && supportsDetails && dropTarget('content'));
    }

    wp.hooks.addFilter('editor.BlockEdit', 'modularity-json-render/settings', (BlockEdit) =>
        (props) => props.name === 'acf/mod-json-render'
            ? create(JsonRenderSettings, { ...props, blockEdit: create(BlockEdit, props) })
            : create(BlockEdit, props),
    );
})();
