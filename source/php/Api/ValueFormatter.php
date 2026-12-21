<?php

namespace ModularityJsonRender\Api;

class ValueFormatter
{
    public static function steps(mixed $steps): array
    {
        $result = [];
        foreach (is_array($steps) ? array_slice($steps, 0, 10) : [] as $step) {
            if (is_string($step)) {
                $result[] = $step;
            } elseif (is_array($step) && is_string($step['to'] ?? null)) {
                if (($step['type'] ?? '') === 'replace' && is_string($step['from'] ?? null)) {
                    $result[] = ['type' => 'replace', 'from' => $step['from'], 'to' => $step['to']];
                } elseif (($step['type'] ?? '') === 'fallback') {
                    $result[] = ['type' => 'fallback', 'to' => $step['to']];
                }
            }
        }
        return $result;
    }

    public function formatValue(mixed $value, mixed $format, mixed $formatters = []): mixed
    {
        if ($value !== null && !is_scalar($value)) {
            return null;
        }
        if (in_array($format, ['Y-m-d', 'Y-m-d H:i'], true)) {
            $value = $this->date($value, $format);
        }
        foreach (self::steps($formatters) as $formatter) {
            if (is_array($formatter)) {
                $matches = $formatter['type'] === 'fallback'
                    ? ($value === null || $value === '')
                    : ($value === $formatter['from']);
                if ($matches) $value = $formatter['to'];
                continue;
            }
            if ($value === null || (is_bool($value) && $formatter !== 'boolean')) {
                continue;
            }
            switch ($formatter) {
                case 'spaces':
                    $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? (string) $value);
                    break;
                case 'trim':
                    $value = trim((string) $value);
                    break;
                case 'upper':
                    $value = function_exists('mb_strtoupper') ? mb_strtoupper((string) $value, 'UTF-8') : strtoupper((string) $value);
                    break;
                case 'lower':
                    $value = function_exists('mb_strtolower') ? mb_strtolower((string) $value, 'UTF-8') : strtolower((string) $value);
                    break;
                case 'ucfirst':
                    $text = (string) $value;
                    $value = function_exists('mb_substr') ? mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($text, 1, null, 'UTF-8') : ucfirst($text);
                    break;
                case 'year':
                case 'date':
                case 'datetime':
                case 'time':
                    $value = $this->date($value, ['year' => 'Y', 'date' => 'Y-m-d', 'datetime' => 'Y-m-d H:i', 'time' => 'H:i'][$formatter]);
                    break;
                case 'decimal':
                case 'number':
                case 'percent':
                case 'currency':
                    if (is_numeric($value) && is_finite((float) $value)) {
                        $decimals = $formatter === 'number' ? 0 : 2;
                        $value = (function_exists('number_format_i18n') ? number_format_i18n((float) $value, $decimals) : number_format((float) $value, $decimals)) . ($formatter === 'percent' ? '%' : ($formatter === 'currency' ? ' kr' : ''));
                    }
                    break;
                case 'boolean':
                    if (is_bool($value)) {
                        $label = $value ? 'Yes' : 'No';
                        $value = function_exists('__') ? __($label, 'modularity-json-render') : $label;
                    }
                    break;
            }
        }
        return is_bool($value) ? ($value ? 'true' : 'false') : $value;
    }

    private function date(mixed $value, string $format): mixed
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|T| )/', $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $value;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format($format);
        } catch (\Exception) {
            return $value;
        }
    }
}
