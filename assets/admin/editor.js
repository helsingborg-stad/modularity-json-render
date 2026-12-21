(() => {
    'use strict';

    const config = window.modJsonRender;
    if (!config) return;

    const { createElement: create, Fragment, useEffect, useRef, useState } = wp.element;
    const { Button, Notice, PanelBody, SelectControl, Spinner, TextControl, ToggleControl } = wp.components;
    const { InspectorControls } = wp.blockEditor;
    const { labels, options } = config;
    const t = (text) => config.strings[text] || text;
    const views = ['list', 'table', 'accordion', 'accordiontable', 'card', 'box', 'block', 'collection', 'compressed', 'newsitem'];
    const visualViews = views.slice(4);
    const defaults = { mode: 'client', search: false, pagination: false, filters: [], parameters: [], presets: [] };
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
            view: views.includes(options.view) ? options.view : 'card',
            archive: options.archive,
            columns: options.columns || 3,
            fieldMap: {
                pathFormat: 'pointer',
                itemContainer: asPointer ? map.itemContainer ?? '' : (map.itemContainer ? pointer([map.itemContainer]) : ''),
                heading: fields(map.heading),
                content: fields(map.content),
                rules: map.rules || [],
                appearance: map.appearance || {},
            },
        };
    }

    const initial = legacySettings();
    const formatterGroups = {
        'Values': ['replace', 'fallback'],
        'Text': ['trim', 'spaces', 'ucfirst', 'upper', 'lower'],
        'Date and time': ['date', 'datetime', 'time', 'year'],
        'Numbers': ['number', 'decimal', 'percent', 'currency'],
        'Boolean': ['boolean'],
    };
    const formatterNames = {
        replace: 'Replace value', fallback: 'Value if empty', spaces: 'Remove extra spaces',
        decimal: 'Two decimal places', year: 'Year', date: 'Date', datetime: 'Date and time', time: 'Time', trim: 'Remove surrounding spaces', ucfirst: 'Uppercase first character', upper: 'Uppercase', lower: 'Lowercase', number: 'Number', percent: 'Percent', currency: 'Currency (SEK)', boolean: 'Yes or no' };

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

    function normalize(saved) {
        const { explorer: old, ...settings } = saved;
        const map = settings.fieldMap || {};
        const appearance = map.appearance || {};
        const fields = map.fields || [
            ...(map.heading || []).map((field, i) => ({ ...field, role: i && visualViews.includes(settings.view) ? 'content' : 'heading' })),
            ...(map.content || []).map(field => ({ ...field, role: 'content' })),
            ...['image', 'imageAlt', 'link'].filter(role => appearance[role]).map(role => ({
                role, item: { value: appearance[role] }, heading: parts(appearance[role]).at(-1),
            })),
        ];
        const legacy = old?.enabled ? { ...options.archive, search: true, pagination: true } : {};
        return { ...settings, fieldMap: { itemContainer: map.itemContainer || '', rules: map.rules || [],
            appearance: { ratio: appearance.ratio }, fields },
            archive: { ...defaults, ...legacy, ...settings.archive } };
    }

    function JsonRenderSettings({ attributes, setAttributes, blockEdit }) {
        const saved = attributes.jsonRenderSettings || initial;
        const settings = normalize(saved);
        const { fieldMap: map, archive } = settings;
        const locked = options.needsMigration && !saved.archive?.replaced;
        const [draftUrl, setDraftUrl] = useState(settings.url);
        const [response, setResponse] = useState();
        const [sampleIndex, setSampleIndex] = useState(0);
        const [addingData, setAddingData] = useState(false);
        const [openSetting, setOpenSetting] = useState('');
        const [expandedField, setExpandedField] = useState('');
        const [status, setStatus] = useState('');
        const pending = useRef();
        const configured = useRef(settings);
        configured.current = settings;

        useEffect(() => {
            setDraftUrl(settings.url);
        }, [settings.url]);

        useEffect(() => {
            if (!locked && settings.url) load(settings.url, false);
            return () => pending.current?.abort();
        }, []);

        function change(update) {
            setAttributes({ jsonRenderSettings: { ...settings, ...update } });
        }

        async function load(url, update = true) {
            const value = url.trim();
            if (locked && value === settings.url) return;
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
                    const current = locked ? { view: 'card', columns: 3, fieldMap: { fields: [], rules: [] },
                        archive: { ...defaults, replaced: true } } : configured.current;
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
        const selected = map.fields;
        const visual = visualViews.includes(settings.view);
        const table = ['table', 'accordiontable'].includes(settings.view);
        const expandable = ['accordion', 'accordiontable'].includes(settings.view);
        const layout = expandable ? (table ? 'table' : 'list') : settings.view;
        const roles = {
            heading: table ? t('Column') : t('Title'),
            ...(visual || expandable ? { content: expandable ? labels.content : t('Text') } : {}),
            ...(settings.view === 'card' ? { metadata: t('Metadata') } : {}),
            ...(visual ? { image: t('Image'), imageAlt: t('Alternative text'), link: t('Link') } : {}),
        };
        function updateArchive(update) {
            change({ archive: { ...archive, ...update } });
        }
        function setFields(fields) {
            change({ fieldMap: { ...map, fields } });
        }
        function sampleFor(path) {
            const sample = readPath(rows[currentIndex], path);
            return sample == null || sample === '' ? rows.map(row => readPath(row, path)).find(v => v != null && v !== '') : sample;
        }
        function addField(path) {
            if (!available.has(path)) return;
            const hasTitle = selected.some(field => field.role === 'heading');
            const role = !hasTitle || table || !roles.content ? 'heading' : 'content';
            setFields([...selected, { item: { value: path }, heading: parts(path).at(-1) || labels.item, role }]);
            setExpandedField(selected.length);
            setAddingData(false);
        }
        function listRow(field, index) {
            const path = field.item.value;
            const sample = sampleFor(path);
            const name = available.get(path) || parts(path).join(' › ') || labels.item;
            const open = expandedField === index;
            const edit = patch => setFields(selected.map((row, i) => i === index ? { ...row, ...patch } : row));
            function move(offset) {
                const next = [...selected];
                next.splice(index + offset, 0, ...next.splice(index, 1));
                setFields(next);
                setExpandedField(open ? index + offset : '');
            }
            const unique = role => ['image', 'imageAlt', 'link'].includes(role) || (!table && role === 'heading');
            const allowed = Object.entries(roles).map(([role, label]) => ({
                value: role, label, disabled: (unique(role) && selected.some((other, i) => i !== index && other.role === role))
                    || (role === 'image' && !rows.some(row => validImageUrl(readPath(row, path)))),
            }));
            const extraTitle = !table && field.role === 'heading' && selected.findIndex(row => row.role === 'heading') !== index;
            const role = extraTitle ? (roles.content ? 'content' : '') : roles[field.role] ? field.role : (field.role === 'content' && table ? 'heading' : '');
            if (!role) allowed.unshift({ value: '', label: t('Not shown'), disabled: true });
            return create('div', { className: 'mjr-mapping', key: index },
                create('div', { className: 'mjr-mapping-line' },
                    create(Button, { className: 'mjr-mapping-name', 'aria-expanded': open, onClick: () => setExpandedField(open ? '' : index) },
                        create('span', { className: 'dashicons dashicons-arrow-' + (open ? 'up' : 'down') + '-alt2', 'aria-hidden': true }),
                        create('span', null, field.heading || name, create('small', null, String(sample ?? '—')))),
                    create(SelectControl, { label: t('Use as') + ' ' + name, hideLabelFromVision: true, options: allowed, value: role,
                        onChange: role => edit({ role }), __nextHasNoMarginBottom: true }),
                    create('div', { className: 'mjr-actions' },
                        create(Button, { icon: 'arrow-up-alt2', label: labels.up + ' ' + name, disabled: !index, onClick: () => move(-1) }),
                        create(Button, { icon: 'arrow-down-alt2', label: labels.down + ' ' + name, disabled: index === selected.length - 1, onClick: () => move(1) }),
                        create(Button, { icon: 'no-alt', label: labels.remove + ' ' + name, isDestructive: true,
                            onClick: () => { setFields(selected.filter((_, i) => i !== index)); setExpandedField(''); } }))),
                open && fieldSettings(field, edit, sample));
        }

        function fieldSettings(field, edit, sample) {
            const path = field.item.value;
            const paths = new Map(available);
            if (!paths.has(path)) paths.set(path, parts(path).join(' › ') || labels.item);
            const text = (key, label) => create(TextControl, { label, value: field[key] || '', onChange: value => edit({ [key]: value }) });
            const formatters = [...(field.dateFormat ? [field.dateFormat === 'Y-m-d H:i' ? 'datetime' : 'date'] : []), ...(field.formatters || [])];
            const setFormatters = list => edit({ dateFormat: '', formatters: list });
            function addFormatter(type) {
                if (!type) return;
                const step = type === 'replace' ? { type, from: '', to: '' }
                    : type === 'fallback' ? { type, to: '' } : type;
                setFormatters([...formatters, step]);
            }
            function formatterRow(step, index) {
                const type = typeof step === 'string' ? step : step.type;
                const name = t(formatterNames[type] || type);
                const input = (key, label) => create(TextControl, {
                    label: t(label), value: step[key] ?? '', __next40pxDefaultSize: true,
                    onChange: value => setFormatters(formatters.map((row, i) => i === index ? { ...step, [key]: value } : row)),
                });
                function move(offset) {
                    const list = [...formatters];
                    list.splice(index + offset, 0, ...list.splice(index, 1));
                    setFormatters(list);
                }
                return create('li', { key: index, className: 'mjr-format-step' },
                    create('div', { className: 'mjr-format-line' },
                        create('strong', null, name),
                        formatters.length > 1 && create(Button, { icon: 'arrow-up-alt2', label: labels.up + ' ' + name, disabled: !index, onClick: () => move(-1) }),
                        formatters.length > 1 && create(Button, { icon: 'arrow-down-alt2', label: labels.down + ' ' + name, disabled: index === formatters.length - 1, onClick: () => move(1) }),
                        create(Button, { icon: 'no-alt', label: t('Remove') + ' ' + name, isDestructive: true,
                            onClick: () => setFormatters(formatters.filter((_, i) => i !== index)) })),
                    type === 'replace' && create('div', { className: 'mjr-replace' },
                        input('from', 'Exact value'), input('to', 'Replace with')),
                    type === 'fallback' && input('to', 'Show instead'));
            }
            const formatting = create('details', { className: 'mjr-formatters', open: formatters.length > 0 },
                create('summary', null, t('Format')),
                formatters.length > 0 && create('ol', { 'aria-label': t('Formatting') }, ...formatters.map(formatterRow)),
                formatters.length < 10 && create('select', {
                    'aria-label': t('Add formatter'), value: '', onChange: event => addFormatter(event.target.value),
                }, create('option', { value: '', disabled: true }, t('Add formatter')),
                ...Object.entries(formatterGroups).map(([group, entries]) => create('optgroup', { key: group, label: t(group) },
                    ...entries.map(key => create('option', { key, value: key }, t(formatterNames[key])))))));
            return create('div', { className: 'mjr-query-row' },
                create(wp.components.ComboboxControl, { label: labels.field, help: create('code', null, path || '/'), value: path, options: choices(paths), onChange: value => {
                    if (paths.has(value)) edit({ item: { value }, heading: parts(value).at(-1) || labels.item });
                } }),
                field.role === 'image' && !validImageUrl(sample) && create(Notice, { status: 'warning', isDismissible: false }, t('Invalid image URL')),
                !['image', 'imageAlt', 'link'].includes(field.role) && create(Fragment, null,
                    text('heading', labels.label),
                    formatting,
                    create('details', null, create('summary', null, t('Add text')), text('prefix', labels.prefix), text('suffix', labels.suffix))),
                create(Button, { variant: 'secondary', onClick: () => setExpandedField('') }, t('Done')));
        }

        function contentPanel() {
            return create(PanelBody, { title: t('Content'), initialOpen: true, className: 'mjr-content' },
                ...selected.map(listRow),
                addingData ? create('div', { className: 'mjr-query-row' },
                    create(wp.components.ComboboxControl, { label: labels.searchField, value: null, options: choices(available), onChange: addField }),
                    create(Button, { variant: 'tertiary', onClick: () => setAddingData(false) }, t('Cancel')))
                    : create(Button, { variant: 'secondary', icon: 'plus-alt2', 'aria-label': t('Add data'), disabled: !available.size || (layout === 'list' && !expandable && selected.some(row => row.role === 'heading')),
                        onClick: () => { setExpandedField(''); setAddingData(true); } }, t('Add data')),
                rows.length > 1 && create('div', { className: 'mjr-sample-navigation' },
                    create(Button, { icon: 'arrow-left-alt2', label: labels.back, disabled: !currentIndex, onClick: () => setSampleIndex(currentIndex - 1) }),
                    labels.sampleOf.replace('%1$s', currentIndex + 1).replace('%2$s', rows.length),
                    create(Button, { icon: 'arrow-right-alt2', label: labels.forward, disabled: currentIndex + 1 >= rows.length, onClick: () => setSampleIndex(currentIndex + 1) })));
        }

        function appearancePanel() {
            return create(PanelBody, { title: t('Appearance'), initialOpen: true },
                create('div', { className: 'mjr-layout-picker', role: 'group', 'aria-label': labels.view },
                    ...['card', 'box', 'list', 'table', 'block', 'newsitem', 'collection', 'compressed'].map(view =>
                        create(Button, { key: view, 'aria-pressed': layout === view, 'data-mjr-layout': view, onClick: () => change({ view }) },
                            create('span', { className: 'mjr-tile mjr-tile--' + view, 'aria-hidden': true },
                                ...Array.from({ length: 6 }, (_, key) => create('span', { key }))), labels[view]))),
                !visual && create(ToggleControl, { label: t('Expandable rows'), checked: expandable,
                    onChange: enabled => change({ view: enabled ? (table ? 'accordiontable' : 'accordion') : layout }) }),
                visual && create(SelectControl, { label: labels.columns, value: String(settings.columns || 3),
                    options: choices(['1','2','3','4'].map(n => [n,n])), onChange: n => change({ columns: Number(n) }) }),
                ['card', 'block'].includes(settings.view) && create('details', null, create('summary', null, t('Advanced')),
                    create(SelectControl, { label: labels.ratio, value: map.appearance?.ratio || '16:9',
                        options: choices(['1:1','4:3','12:16','16:9'].map(r => [r,r])),
                        onChange: ratio => change({ fieldMap: { ...map, appearance: { ratio } } }) })));
        }

        function sourceFiltersPanel() {
            const rules = Array.isArray(map.rules) ? map.rules : [];
            const translate = t;
            const editRule = (index, update) => change({ fieldMap: { ...map, rules: rules.map((rule, i) => i === index ? { ...rule, ...update } : rule) } });
            return create('details', null, create('summary', null, t('Advanced')),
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

        function archivePanel() {
            const backend = archive.mode === 'backend';
            const parameters = archive.parameters || [];
            const tabs = archive.presets || [];
            const keys = [...parameters.map(field => field.key), archive.pageKey, archive.sizeKey].filter(Boolean);
            const invalidKey = keys.some(key => !/^[a-zA-Z0-9_$.-]{1,80}$/.test(key));
            const text = (label, value, onChange, props = {}) => create(TextControl, {
                label: t(label), value: value ?? '', onChange, ...props, __next40pxDefaultSize: true,
            });
            const section = (id, title, summary, contents) => {
                const open = openSetting === id;
                return create('div', { className: 'mjr-query-section', key: id },
                    create(Button, { className: 'mjr-query-toggle', 'aria-expanded': open,
                        onClick: () => setOpenSetting(open ? '' : id) },
                        create('span', null, title), create('small', null, summary),
                        create('span', { className: 'dashicons dashicons-arrow-' + (open ? 'up' : 'down') + '-alt2', 'aria-hidden': true })),
                    open && create('div', { className: 'mjr-query-row' }, ...contents));
            };
            const row = (key, items, item, index, children) => {
                const set = patch => updateArchive({ [key]: items.map((entry, i) => i === index ? { ...entry, ...patch } : entry) });
                const input = (label, name, props) => text(label, item[name], value => set({ [name]: value }), props);
                const title = item.label || item.key || (key === 'presets' ? t('Tab title') : key === 'filters' ? labels.field : t('Parameter type'));
                const subtitle = key === 'filters' ? available.get(item.path) : key === 'parameters' ? item.key :
                    [item.value, backend && item.groupValue].filter(Boolean).join(' · ');
                const move = direction => {
                    const next = [...items];
                    const to = index + direction;
                    next.splice(to, 0, ...next.splice(index, 1));
                    updateArchive({ [key]: next });
                    setOpenSetting(key + to);
                };
                return section(key + index, title, subtitle?.toLowerCase() === title.toLowerCase() ? '' : subtitle, [
                    ...children(set, input),
                    create('div', { className: 'mjr-query-actions' },
                        items.length > 1 && create(Button, { icon: 'arrow-up-alt2', label: labels.up, 'aria-label': labels.up, disabled: index === 0, onClick: () => move(-1) }),
                        items.length > 1 && create(Button, { icon: 'arrow-down-alt2', label: labels.down, 'aria-label': labels.down, disabled: index === items.length - 1, onClick: () => move(1) }),
                        item.type !== 'search' && create(Button, { variant: 'tertiary', isDestructive: true, onClick: () => {
                            updateArchive({ [key]: items.filter((_, i) => i !== index) });
                            setOpenSetting('');
                        } }, t('Remove')),
                        create(Button, { variant: 'secondary', onClick: () => setOpenSetting('') }, t('Done'))),
                ]);
            };
            const add = (label, key, items, value) => create(Button, {
                variant: 'tertiary', icon: 'plus-alt2', 'aria-label': t(label), disabled: items.length >= 12,
                onClick: () => {
                    updateArchive({ [key]: [...items, value] });
                    setOpenSetting(key + items.length);
                },
            }, t(label));
            const optionEditor = (item, set) => {
                // Older blocks stored one value|label pair per line.
                const options = item.options ?? (item.choices || '').split('\n').map(line => {
                    const [value, ...label] = line.split('|');
                    return { value: value.trim(), label: label.join('|').trim() };
                });
                const update = options => set({ options, choices: '' });
                const modify = (index, patch) => update(options.map((entry, i) => i === index ? { ...entry, ...patch } : entry));
                return create('div', { className: 'mjr-options' },
                    ...options.map((entry, i) => create('div', { className: 'mjr-option', key: i },
                        text('API value', entry.value, value => modify(i, { value }), { hideLabelFromVision: i > 0 }),
                        text('Label', entry.label, label => modify(i, { label }), { placeholder: entry.value, hideLabelFromVision: i > 0 }),
                        create(Button, { icon: 'no-alt', label: t('Remove') + ' ' + (entry.label || entry.value || i + 1),
                            onClick: () => update(options.filter((_, n) => n !== i)) }))),
                    create(Button, { variant: 'tertiary', icon: 'plus-alt2', 'aria-label': t('Add option'),
                        onClick: () => update([...options, { value: '', label: '' }]) }, t('Add option')));
            };
            const parameterPairs = (item, set) => {
                const pairs = item.parameters ?? [
                    ...(item.key ? [{ key: item.key, value: item.value }] : []),
                    ...(item.groupKey ? [{ key: item.groupKey, value: item.groupValue }] : []),
                ];
                const save = parameters => set({ parameters, key: '', groupKey: '', value: '', groupValue: '' });
                return create('div', { className: 'mjr-options' },
                    ...pairs.map((pair, i) => {
                        const edit = changes => save(pairs.map((entry, n) => i === n ? { ...entry, ...changes } : entry));
                        return create('div', { key: i, className: 'mjr-option' },
                            text('API key name', pair.key, key => edit({ key }), { placeholder: 'groupBy' }),
                            text('Value', pair.value, value => edit({ value }), { placeholder: 'department' }),
                            create(Button, { icon: 'no-alt', label: t('Remove'), onClick: () => save(pairs.filter((_, n) => n !== i)) }));
                    }),
                    create(Button, { variant: 'tertiary', onClick: () => save([...pairs, { key: '', value: '' }]) }, t('Add parameter')));
            };
            const presetValue = (item, set, input) => {
                if (backend || !item.filterPath) return input(backend ? 'Preset value' : 'Search', 'value');
                const values = new Set(rows.map(row => readPath(row, item.filterPath))
                    .filter(value => value != null && typeof value !== 'object' && value !== '').map(String));
                if (item.value) values.add(item.value);
                return create(wp.components.ComboboxControl, {
                    label: t('Preset value'), value: item.value,
                    options: choices([...values].sort().map(value => [value, value])),
                    onChange: value => set({ value: value ?? '' }),
                });
            };
            const clientFilters = backend ? [] : archive.filters.map((field, i) => row('filters', archive.filters, field, i, (set, input) => [
                create(wp.components.ComboboxControl, {
                    label: labels.field, value: field.path,
                    options: choices([...available].filter(([path]) => !archive.filters.some((other, j) => i !== j && other.path === path))),
                    onChange: path => set({ path: path || '', label: available.get(path) || '' }),
                }),
                input('Visitor label', 'label'),
            ]));
            return create('div', { className: 'mjr-archive-options' },
                create(wp.components.RadioControl, { className: 'mjr-mode', label: t('Where should filtering run?'),
                    selected: archive.mode, options: choices([['client', t('Client')], ['backend', t('Backend')]]),
                    onChange: mode => {
                        setOpenSetting('');
                        const needsSearch = mode === 'backend' && archive.search && !parameters.some(p => p.type === 'search');
                        updateArchive({ mode, pageKey: archive.pageKey ?? 'page', sizeKey: archive.sizeKey ?? 'limit', parameters: needsSearch ? [{ type: 'search', key: 'q', label: t('Search') }, ...parameters] : parameters });
                    },
                    help: t(backend ? 'Send searches and filters to the API.' : 'Filter and paginate the downloaded results in the browser.') }),
                create(ToggleControl, { label: t('Search'), checked: archive.search, onChange: search => {
                    const patch = { search };
                    if (search && backend && !parameters.some(p => p.type === 'search')) {
                        patch.parameters = [{ type: 'search', key: 'q', label: t('Search') }, ...parameters];
                        setOpenSetting('parameters0');
                    }
                    updateArchive(patch);
                } }),
                create('strong', null, backend ? t('Search and filters') : labels.filters),
                backend ? create(Fragment, null,
                    (invalidKey || keys.length !== new Set(keys).size) && create(Notice, { status: 'warning', isDismissible: false },
                        t('Use unique parameter names without spaces.')),
                    ...parameters.map((item, index) => (archive.search || item.type !== 'search') && row('parameters', parameters, item, index, (set, input) => [
                        create(SelectControl, {
                            label: t('Parameter type'), value: item.type,
                            options: choices([...(item.type === 'search' ? [['search', t('Search')]] : []), ['fixed', t('Fixed value')], ['select', t('Filter – options')], ['text', t('Filter – text')],
                                ['number', t('Filter – number')], ['date', t('Filter – date')]]),
                            disabled: item.type === 'search', onChange: type => set({ type }),
                        }),
                        input('API key name', 'key', { placeholder: item.type === 'search' ? 'q' : 'category' }),
                        item.type === 'fixed' ? input('Value', 'value') : input('Visitor label', 'label'),
                        item.type === 'select' && optionEditor(item, set),
                    ])),
                    add('Add parameter', 'parameters', parameters, { type: 'select', key: '', label: '' }),
                ) : create(Fragment, null, ...clientFilters,
                    add('Add filter', 'filters', archive.filters, { path: '', label: '' })),
                create(ToggleControl, { label: t('Pagination'), checked: archive.pagination, onChange: pagination => {
                    updateArchive({ pagination, pageKey: archive.pageKey ?? 'page', sizeKey: archive.sizeKey ?? 'limit' });
                } }),
                archive.pagination && text('Items per page', archive.pageSize ?? 12, pageSize => updateArchive({ pageSize }), { type: 'number', min: 1, max: 100 }),
                archive.pagination && backend && section('paging', t('Advanced'), backend && !archive.pageKey ? labels.none :
                    t('%s per page').replace('%s', archive.pageSize || 12), [
                    backend && create(SelectControl, { label: t('Paging method'), value: archive.paging || 'page',
                        options: choices([['page', t('Page number')], ['offset', t('Offset')]]),
                        onChange: paging => updateArchive({ paging }) }),
                    backend && text('Page or offset key', archive.pageKey, pageKey => updateArchive({ pageKey }),
                        { placeholder: archive.paging === 'offset' ? 'offset' : 'page', help: t('Leave blank if the API has no pagination.') }),
                    backend && archive.pageKey && text('Page size key', archive.sizeKey, sizeKey => updateArchive({ sizeKey }), { placeholder: 'limit' }),
                    backend && archive.pageKey && text('Total count path (optional)', archive.totalPath, totalPath => updateArchive({ totalPath }), { placeholder: '/meta/total' }),
                ]),
                create('strong', null, t('Preset tabs')),
                ...tabs.map((item, index) => row('presets', tabs, item, index, (set, input) => [
                    input('Tab title', 'label'),
                    backend && parameterPairs(item, set),
                    !backend && archive.filters.length > 0 && create(SelectControl, {
                        label: t('Apply to'), value: item.filterPath || '',
                        options: choices([['', t('Search')], ...archive.filters.map(field => [field.path, field.label])]),
                        onChange: filterPath => set({ filterPath, value: '' }),
                    }),
                    !backend && presetValue(item, set, input),
                ])),
                add('Add tab', 'presets', tabs, { label: '', value: '' }),
            );
        }

        const collectionsByPath = new Map([['', labels.root], ...collections(response)]);
        if (!collectionsByPath.has(map.itemContainer)) collectionsByPath.set(map.itemContainer, parts(map.itemContainer).join(' › '));
        const isError = ['invalidUrl', 'loadError'].includes(status);
        const inspector = create(InspectorControls, null,
            create(PanelBody, { title: t('Data source'), initialOpen: true },
                locked && create(Notice, { status: 'warning', isDismissible: false }, t('This statistics block is paused. Load a new URL returning grouped data to start with an empty mapping.')),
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
                    variant: 'secondary', disabled: status === 'loading' || (locked && settings.url === draftUrl.trim()), onClick: () => load(draftUrl),
                }, labels.load),
                status === 'loading' && create(Spinner),
                status && create(Notice, { status: isError ? 'error' : 'info', isDismissible: false }, labels[status]),
                !locked && collectionsByPath.size > 1 && create(SelectControl, {
                    id: 'mjr-collection', label: t('Record collection'), value: map.itemContainer,
                    options: choices(collectionsByPath), onChange: itemContainer => change({ fieldMap: { ...map, itemContainer } }),
                }),
                !locked && settings.url && sourceFiltersPanel()),
            !locked && settings.url && appearancePanel(),
            !locked && settings.url && contentPanel(),
            !locked && settings.url && create(PanelBody, { title: t('Search and filters'), initialOpen: false }, archivePanel()));
        return create(Fragment, null, inspector, blockEdit);
    }

    wp.hooks.addFilter('editor.BlockEdit', 'modularity-json-render/settings', (BlockEdit) =>
        (props) => props.name === 'acf/mod-json-render'
            ? create(JsonRenderSettings, { ...props, blockEdit: create(BlockEdit, props) })
            : create(BlockEdit, props),
    );
})();
