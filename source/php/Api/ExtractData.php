<?php

namespace ModularityJsonRender\Api;

class ExtractData implements ExtractDataInterface
{
    public function __construct(
        private ConfigInterface $config,
        private array $data = []
    ) {}

    public function extract(): array
    {
        $map = $this->config->getFieldMap();
        $pointer = ($map['pathFormat'] ?? null) === 'pointer';
        $rows = $this->getRows();

        $mapped = [];
        foreach ($rows as $item) {
            if (!is_array($item) && !$pointer) {
                continue;
            }

            $mapped[] = $this->mapRecord($item, $map, $pointer);
        }

        return $mapped;
    }

    public function mapRecord(mixed $item, array $map, bool $pointer): array
    {
        $headings = $this->mapFields($item, $map['heading'] ?? [], $pointer, true);
        $row = $headings === [] ? [] : ['heading' => $headings];
        $row['content'] = $this->mapFields($item, $map['content'] ?? [], $pointer, false);

        if (!empty($map['metadata'])) {
            $row['metadata'] = $this->mapFields($item, $map['metadata'], $pointer, false);
        }
        $appearance = $map['appearance'] ?? [];
        if ($pointer && is_array($appearance) && $appearance !== []) {
            foreach (['image', 'imageAlt', 'link'] as $key) {
                if (isset($appearance[$key])) {
                    $value = $this->getField($item, $appearance[$key]);
                    if (is_string($value) && ($key !== 'image' || (filter_var($value, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)))) {
                        $row['appearance'][$key] = $value;
                    }
                }
            }
            if (isset($appearance['ratio'])) {
                $row['appearance']['ratio'] = $appearance['ratio'];
            }
        }

        return $row;
    }

    public function getRows(): array
    {
        $map = $this->config->getFieldMap();
        $pointer = ($map['pathFormat'] ?? null) === 'pointer';
        $collection = $map['itemContainer'] ?? '';
        $rows = $this->data;

        if (is_string($collection) && $collection !== '') {
            $rows = $this->getValue($rows, $pointer ? $this->pointerParts($collection) : [$collection]);
        }

        if (!is_array($rows) || $rows === []) {
            return [];
        }

        if ($pointer && !array_is_list($rows)) {
            $rows = [$rows];
        }

        $rules = $map['rules'] ?? [];
        if (is_array($rules) && $rules !== []) {
            $rows = array_values(array_filter($rows, function ($row) use ($rules) {
                foreach ($rules as $rule) {
                    $value = $this->getField($row, $rule['path']);
                    $expected = $rule['value'];
                    if (!is_scalar($value)) return false;
                    $matches = match ($rule['operator']) {
                        'equals' => (string) $value === $expected,
                        'not_equals' => (string) $value !== $expected,
                        'contains' => stripos((string) $value, $expected) !== false,
                        'greater' => is_numeric($value) && is_numeric($expected) && (float) $value > (float) $expected,
                        'less' => is_numeric($value) && is_numeric($expected) && (float) $value < (float) $expected,
                        default => false,
                    };
                    if (!$matches) return false;
                }
                return true;
            }));
        }
        return $rows;
    }

    public function getField(mixed $row, string $path): mixed
    {
        return $this->getValue($row, $this->pointerParts($path));
    }

    private function mapFields(mixed $item, mixed $fields, bool $pointer, bool $keepEmpty): array
    {
        $mapped = [];
        foreach (is_array($fields) ? $fields : [] as $field) {
            $path = $field['item']['value'] ?? null;
            $hasPath = is_string($path) && ($pointer || $path !== '');
            if (!$hasPath && !$keepEmpty) {
                continue;
            }

            $value = $hasPath
                ? $this->getValue($item, $pointer ? $this->pointerParts($path) : explode('.', $path))
                : null;

            $mapped[] = [
                'label' => Config::fieldLabel((string) $path, $field['heading'] ?? ''),
                'prefix' => $field['prefix'] ?? null,
                'suffix' => $field['suffix'] ?? null,
                'value' => (new ValueFormatter())->formatValue($value, $field['dateFormat'] ?? '', $field['formatters'] ?? []),
            ];
        }

        return $mapped;
    }

    private function pointerParts(string $pointer): array
    {
        if ($pointer === '') {
            return [];
        }

        return array_map(
            static fn (string $part): string => str_replace(['~1', '~0'], ['/', '~'], $part),
            explode('/', substr($pointer, 1))
        );
    }

    private function getValue(mixed $value, array $parts): mixed
    {
        foreach ($parts as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }

}
