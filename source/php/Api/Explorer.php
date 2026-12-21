<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

final class Explorer
{
    public const MAX_RECORDS = 10000;
    public const OPERATIONS = ['min', 'p10', 'median', 'mean', 'p90', 'max'];

    public function __construct(
        private ExtractData $extractor,
        private array $settings,
        private array $fieldMap,
        private string $countLabel = 'Count',
        private string $recordsLabel = 'Individual records',
    ) {
    }

    public function results(string $view, array $filters, int $minimum): array
    {
        $filterFields = $this->fields($this->settings['filters'] ?? [], 8);
        $groups = $this->fields($this->settings['groups'] ?? [], 8);
        $metrics = $this->fields($this->settings['metrics'] ?? [], 30);
        $metrics = array_values(array_filter($metrics, static fn ($field) =>
            in_array($field['operation'] ?? null, self::OPERATIONS, true)));
        $allowRows = ($this->settings['allowRows'] ?? false) === true;
        $floor = min(10000, max(1, (int) ($this->settings['minimum'] ?? 5)));
        $minimum = min(10000, max($floor, $minimum));
        $views = array_column($groups, 'label');
        if ($allowRows) {
            $views['records'] = $this->recordsLabel;
        }

        if (!array_key_exists($view, $views)) {
            $view = (string) (array_key_first($views) ?? '');
        }

        $records = $this->extractor->getRows();
        if (count($records) > self::MAX_RECORDS) {
            throw new \LengthException('Explorer dataset exceeds the record limit.');
        }
        $options = array_fill(0, count($filterFields), []);
        $matching = [];
        foreach ($records as $record) {
            $match = true;
            foreach ($filterFields as $index => $field) {
                $value = $this->category($record, $field);
                if ($value !== null) {
                    $options[$index][$value] = ($options[$index][$value] ?? 0) + 1;
                }

                $selected = $filters[$index] ?? '';
                if (is_string($selected) && $selected !== '' && $value !== $selected) {
                    $match = false;
                }
            }

            if ($match) {
                $matching[] = $record;
            }
        }

        $controls = [];
        foreach ($filterFields as $index => $field) {
            $counts = array_filter($options[$index], static fn ($count) => $count >= $floor);
            $values = array_map('strval', array_keys($counts));
            natcasesort($values);
            $controls[] = ['label' => $field['label'], 'options' => array_slice(array_values($values), 0, 500)];
        }

        $columns = [];
        $rows = [];
        $total = 0;
        $displayRecords = [];
        $displayRows = [];
        if ($view === 'records' && $allowRows) {
            $publicHeadings = array_slice($this->fieldMap['heading'] ?? [], 0, 30);
            $publicDetails = array_slice($this->fieldMap['content'] ?? [], 0, 30 - count($publicHeadings));
            $publicFields = array_merge($publicHeadings, $publicDetails);
            $publicMap = [
                'heading' => $publicHeadings,
                'content' => $publicDetails,
                'appearance' => $this->fieldMap['appearance'] ?? [],
            ];
            foreach ($publicFields as $field) {
                $columns[] = ['label' => $field['heading'], 'numeric' => false];
            }
            if (count($matching) >= $minimum) {
                $total = count($matching);
                foreach (array_slice($matching, 0, 2000) as $record) {
                    $rows[] = array_map(fn ($field) => $this->publicValue($record, $field), $publicFields);
                    $mapped = $this->extractor->mapRecord($record, $publicMap, true);
                    $displayRecords[] = $mapped;
                    $displayRows[] = array_map(static fn ($field) => $field['value'] === null ? null : (($field['prefix'] ?? '') === '' && ($field['suffix'] ?? '') === '' ? $field['value'] : ($field['prefix'] ?? '') . $field['value'] . ($field['suffix'] ?? '')), array_merge($mapped['heading'] ?? [], $mapped['content'] ?? []));
                }
            }
        } elseif ($view !== '') {
            $groupField = $groups[(int) $view];
            $columns = [
                ['label' => $groupField['label'], 'numeric' => false],
                ['label' => $this->countLabel, 'numeric' => true, 'decimals' => 0],
            ];
            foreach ($metrics as $metric) {
                $columns[] = [
                    'label' => $metric['label'],
                    'numeric' => true,
                    'decimals' => min(6, max(0, (int) ($metric['decimals'] ?? 2))),
                ];
            }
            $buckets = [];
            foreach ($matching as $record) {
                $value = $this->category($record, $groupField);
                if ($value !== null) {
                    $buckets[$value][] = $record;
                }
            }
            uksort($buckets, 'strnatcasecmp');
            foreach ($buckets as $label => $bucket) {
                if (count($bucket) < $minimum) {
                    continue;
                }

                $cells = [(string) $label, count($bucket)];
                foreach ($metrics as $metric) {
                    $numbers = [];
                    foreach ($bucket as $record) {
                        $number = $this->extractor->getField($record, $metric['path']);
                        if (is_numeric($number) && is_finite((float) $number)) {
                            $numbers[] = (float) $number;
                        }
                    }
                    $cells[] = count($numbers) < $minimum ? null : $this->statistic($numbers, $metric['operation']);
                }
                $rows[] = $cells;
            }
            $total = count($rows);
        }

        return [
            'view' => $view,
            'views' => $views,
            'filters' => $controls,
            'minimum' => $minimum,
            'floor' => $floor,
            'columns' => $columns,
            'rows' => $rows,
            'count' => $total,
            'displayRecords' => $displayRecords,
            'displayRows' => $displayRows,
        ];
    }

    private function fields(mixed $fields, int $limit): array
    {
        if (!is_array($fields)) {
            return [];
        }

        return array_values(array_filter(array_slice($fields, 0, $limit), static fn ($field) =>
            is_array($field)
            && is_string($field['path'] ?? null)
            && ($field['path'] === '' || str_starts_with($field['path'], '/'))
            && is_string($field['label'] ?? null)
            && $field['label'] !== ''));
    }

    private function publicValue(mixed $record, array $field): int|float|string|null
    {
        $value = $this->extractor->getField($record, $field['item']['value']);
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }

        if (!is_scalar($value)) {
            return null;
        }

        return $field['prefix'] === '' && $field['suffix'] === ''
            ? $value
            : $field['prefix'] . $value . $field['suffix'];
    }

    private function category(mixed $record, array $field): ?string
    {
        $value = $this->extractor->getField($record, $field['path']);
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function statistic(array $numbers, string $operation): ?float
    {
        if ($operation === 'mean') {
            $mean = array_sum($numbers) / count($numbers);
            return is_finite($mean) ? $mean : null;
        }

        sort($numbers, SORT_NUMERIC);
        $fraction = match ($operation) {
            'min' => 0.0,
            'p10' => 0.1,
            'median' => 0.5,
            'p90' => 0.9,
            'max' => 1.0,
        };
        $offset = (count($numbers) - 1) * $fraction;
        $left = (int) floor($offset);
        $weight = $offset - $left;
        return $numbers[$left] * (1 - $weight) + $numbers[(int) ceil($offset)] * $weight;
    }
}
