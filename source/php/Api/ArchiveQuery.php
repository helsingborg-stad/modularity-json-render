<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

/** Only the saved block supplies the URL, parameter names and preset values. */
final class ArchiveQuery
{
    public readonly int $size;
    public readonly array $parameters;
    public readonly array $tabs;
    public readonly bool $backend;
    public readonly bool $paged;
    public readonly bool $search;
    private array $fixed = [];

    public function __construct(private array $settings)
    {
        $this->backend = ($settings['mode'] ?? '') === 'backend';
        $this->size = min(100, max(1, (int) ($settings['pageSize'] ?? 12)));
        $this->paged = ($settings['pagination'] ?? true) && (!$this->backend || self::validKey($settings['pageKey'] ?? ''));
        $this->search = ($settings['search'] ?? true) === true;
        $parameters = [];
        foreach (array_slice((array) ($settings[$this->backend ? 'parameters' : 'filters'] ?? []), 0, 12) as $field) {
            if (!is_array($field)) continue;
            $key = $this->backend ? ($field['key'] ?? '') : ($field['path'] ?? '');
            if (!is_string($key) || ($this->backend ? !self::validKey($key) : !str_starts_with($key, '/'))) continue;
            $type = $this->backend ? ($field['type'] ?? 'text') : 'select';
            if ($type === 'fixed' && is_string($field['value'] ?? null)) {
                $this->fixed[$key] = $field['value'];
                continue;
            }
            if ($type === 'search' && !$this->search) continue;
            if (!in_array($type, ['search', 'select', 'number', 'date', 'text'], true)) continue;
            $options = [];
            if ($type === 'select' && $this->backend) {
                $choices = $field['options'] ?? null;
                if (!is_array($choices)) {
                    $choices = array_map(static fn ($line) => array_combine(
                        ['value', 'label'], array_pad(explode('|', $line, 2), 2, '')
                    ), explode("\n", (string) ($field['choices'] ?? '')));
                }
                foreach ($choices as $choice) {
                    $value = trim((string) ($choice['value'] ?? ''));
                    $label = trim((string) ($choice['label'] ?? ''));
                    if ($value !== '') $options[$value] = $label !== '' ? $label : $value;
                }
            }
            $parameters[] = ['key' => $key, 'type' => $type, 'label' => trim((string) ($field['label'] ?? '')) ?: $key, 'options' => $options];
        }
        $this->parameters = $parameters;
        $this->tabs = array_values(array_filter(array_slice((array) ($settings['presets'] ?? []), 0, 12),
            static fn ($tab) => is_array($tab) && is_string($tab['label'] ?? null) && trim($tab['label']) !== ''));
    }

    private static function validKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-zA-Z0-9_$.-]{1,80}$/D', $key) === 1;
    }

    public function url(string $url, array $values, int $tab, int $page): string
    {
        $params = [];
        foreach ($this->parameters as $i => $field) {
            $value = $values[$i] ?? '';
            if ($value === '') continue;
            if (!is_string($value) || strlen($value) > 400 || !match ($field['type']) {
                'select' => isset($field['options'][$value]),
                'number' => is_numeric($value) && is_finite((float) $value),
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) && date('Y-m-d', strtotime($value) ?: 0) === $value,
                default => true,
            }) throw new \InvalidArgumentException('Invalid filter');
            $params[$field['key']] = $value;
        }
        $params = array_replace($params, $this->fixed);
        $preset = $this->tabs[$tab] ?? [];
        foreach (['key' => 'value', 'groupKey' => 'groupValue'] as $name => $value) {
            if (self::validKey($preset[$name] ?? '') && is_string($preset[$value] ?? null)) {
                $params[$preset[$name]] = $preset[$value];
            }
        }
        foreach ((array) ($preset['parameters'] ?? []) as $param) {
            if (self::validKey($param['key'] ?? '') && is_string($param['value'] ?? null)) {
                $params[$param['key']] = $param['value'];
            }
        }
        if ($this->paged && $this->backend) {
            $params[$this->settings['pageKey']] = ($this->settings['paging'] ?? '') === 'offset' ? ($page - 1) * $this->size : $page;
        }
        if ($this->paged && self::validKey($this->settings['sizeKey'] ?? '')) $params[$this->settings['sizeKey']] = $this->size;
        // Preserve unrelated query values verbatim, including repeated keys and signed encodings.
        [$base, $query] = array_pad(explode('?', explode('#', $url, 2)[0], 2), 2, '');
        $pairs = array_filter(explode('&', $query), static fn ($pair) => $pair !== '' && !isset($params[urldecode(explode('=', $pair, 2)[0])]));
        if ($params) $pairs[] = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return $base . ($pairs ? '?' . implode('&', $pairs) : '');
    }

    public function total(ExtractData $data, array $raw): ?int
    {
        $path = $this->settings['totalPath'] ?? '';
        if (!is_string($path) || $path === '') return null;
        $count = $data->getField($raw, '/' . ltrim($path, '/'));
        return is_numeric($count) ? max(0, (int) $count) : null;
    }

    public function clientData(ExtractData $data): array
    {
        $fields = $this->parameters;
        $facets = [];
        $keys = [];
        if (!$fields) return ['fields' => [], 'facets' => []];
        foreach ($data->getRows() as $row) {
            $codes = [];
            foreach ($fields as $i => $field) {
                $value = $data->getField($row, $field['key']);
                if (!is_scalar($value) || $value === '') continue;
                $label = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                $code = $keys[$i][$label] ??= 'v' . count($fields[$i]['options']);
                $fields[$i]['options'][$code] = $label;
                $codes[$i] = $code;
            }
            $facets[] = $codes;
        }
        foreach ($fields as &$field) natcasesort($field['options']);
        return ['fields' => $fields, 'facets' => $facets];
    }
}
