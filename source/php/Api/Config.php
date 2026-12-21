<?php

namespace ModularityJsonRender\Api;

use ModularityJsonRender\Api\ConfigInterface;
use WpService\WpService;

class Config implements ConfigInterface
{
    public const VISUAL_VIEWS = ['card', 'box', 'block', 'collection', 'compressed', 'newsitem'];
    public const VIEWS = ['list', 'table', 'accordion', 'accordiontable', 'card', 'box', 'block', 'collection', 'compressed', 'newsitem'];

    public function __construct(private WpService $wpService, private string $id, private ?array $settings = null)
    {
    }

    public static function forPost(WpService $wpService, int $id, ?array $previewSettings = null): self
    {
        if ($previewSettings !== null) {
            return new self($wpService, (string) $id, $previewSettings);
        }

        if ($id <= 0) {
            return new self($wpService, (string) $id);
        }

        $content = $wpService->getPostField('post_content', $id, 'raw');
        $blocks = is_string($content) ? parse_blocks(trim($content)) : [];
        $block = $blocks[0] ?? [];
        $settings = ($block['blockName'] ?? null) === 'acf/mod-json-render'
            ? ($block['attrs']['jsonRenderSettings'] ?? null)
            : null;

        return new self($wpService, (string) $id, is_array($settings) ? $settings : null);
    }

    public function getUrl(): string
    {
        $url = $this->settings !== null
            ? ($this->settings['url'] ?? '')
            : $this->wpService->getPostMeta($this->id, 'json_url', true);

        return is_string($url) ? $url : '';
    }

    public function getView(): string
    {
        $view = $this->settings !== null
            ? ($this->settings['view'] ?? '')
            : $this->wpService->getPostMeta($this->id, 'view', true);

        return in_array($view, self::VIEWS, true) ? $view : '';
    }

    public function getColumns(): int
    {
        return min(4, max(1, (int) ($this->settings['columns'] ?? 3)));
    }

    /** Never turn protected legacy statistics into a public list of individual records. */
    public function needsMigration(): bool
    {
        $old = $this->settings['explorer'] ?? [];
        return !empty($old['enabled']) && (
            ($old['allowRows'] ?? false) !== true ||
            (empty($old['mode']) && (int) ($old['minimum'] ?? 5) > 1)
        );
    }

    public function getArchive(): array
    {
        if ($this->needsMigration()) return [];
        $old = $this->settings['explorer'] ?? [];
        if (!empty($old['enabled'])) {
            return array_intersect_key($old, array_flip([
                'mode', 'filters', 'parameters', 'presets', 'pageSize', 'pageKey', 'sizeKey', 'paging', 'totalPath'
            ])) + ['mode' => 'client', 'search' => true, 'pagination' => true];
        }
        $archive = $this->settings['archive'] ?? [];
        if (!is_array($archive)) return [];
        if (($archive['mode'] ?? '') === 'backend') return $archive;
        return !empty($archive['search']) || !empty($archive['pagination']) || !empty($archive['filters']) || !empty($archive['presets'])
            ? $archive : [];
    }

    /** Project the ordered inspector rows onto the roles supported by the selected template. */
    private function projectFields(array $map): array
    {
        $view = $this->getView();
        $visual = in_array($view, self::VISUAL_VIEWS, true);
        $map['heading'] = $map['content'] = $map['metadata'] = [];
        $map['appearance'] = array_intersect_key($map['appearance'] ?? [], ['ratio' => true]);
        foreach ($map['fields'] as $field) {
            if (!is_array($field)) continue;
            $role = $field['role'] ?? '';
            if (in_array($role, ['image', 'imageAlt', 'link'], true)) {
                if ($visual) $map['appearance'][$role] = $field['item']['value'] ?? '';
            } elseif ($role === 'metadata') {
                if ($view === 'card') $map['metadata'][] = $field;
            } elseif ($role === 'heading' && $map['heading'] && !in_array($view, ['table', 'accordiontable'], true)) {
                if ($view !== 'list') $map['content'][] = $field;
            } elseif ($role === 'heading' || ($role === 'content' && $view === 'table')) {
                $map['heading'][] = $field;
            } elseif ($role === 'content' && $view !== 'list') {
                $map['content'][] = $field;
            }
        }
        return $map;
    }

    public function getFieldMap(): array
    {
        if ($this->settings !== null) {
            $map = $this->settings['fieldMap'] ?? [];
            if (!is_array($map)) {
                return [];
            }

            if (is_array($map['fields'] ?? null)) $map = $this->projectFields($map);
            return [
                ...(!empty($map['metadata']) ? ['metadata' => self::normalizeFields($map['metadata'])] : []),
                'pathFormat' => 'pointer',
                'itemContainer' => is_string($map['itemContainer'] ?? null) ? $map['itemContainer'] : '',
                'heading' => self::normalizeFields($map['heading'] ?? []),
                'content' => self::normalizeFields($map['content'] ?? []),
                'appearance' => self::normalizeAppearance($map['appearance'] ?? []),
                'rules' => self::normalizeRules($map['rules'] ?? []),
            ];
        }

        $fieldmap = $this->wpService->getPostMeta($this->id, 'fieldmap', true);

        return self::decodeFieldMap($fieldmap);
    }

    private static function normalizeRules(mixed $rules): array
    {
        $rules = array_values(array_filter(is_array($rules) ? array_slice($rules, 0, 20) : [], static fn ($rule) =>
            is_array($rule) && is_string($rule['path'] ?? null) && str_starts_with($rule['path'], '/')
            && in_array($rule['operator'] ?? null, ['equals', 'not_equals', 'contains', 'greater', 'less'], true)
            && is_string($rule['value'] ?? null)));
        foreach ($rules as &$rule) {
            if (is_string($rule['valueEncoded'] ?? null)) {
                $decoded = base64_decode($rule['valueEncoded'], true);
                if ($decoded !== false) {
                    $rule['value'] = $decoded;
                }
            }
        }
        return $rules;
    }

    private static function normalizeAppearance(mixed $appearance): array
    {
        if (!is_array($appearance)) {
            return [];
        }

        $paths = [];
        foreach (['image', 'imageAlt', 'link'] as $name) {
            $value = $appearance[$name] ?? null;
            if (is_string($value) && str_starts_with($value, '/')) {
                $paths[$name] = $value;
            }
        }

        if (in_array($appearance['ratio'] ?? null, ['1:1', '4:3', '12:16', '16:9'], true)) {
            $paths['ratio'] = $appearance['ratio'];
        }

        return $paths;
    }

    /** Shorten only generated nested paths, preserving editor-authored labels. */
    public static function fieldLabel(string $path, string $label): string
    {
        $parts = array_map(static fn ($part) => str_replace(['~1', '~0'], ['/', '~'], $part), explode('/', ltrim($path, '/')));
        return count($parts) > 1 && implode(' › ', $parts) === $label ? end($parts) : $label;
    }

    private static function normalizeFields(mixed $fields): array
    {
        $normalized = [];
        foreach (is_array($fields) ? $fields : [] as $field) {
            $path = $field['item']['value'] ?? null;
            if (!is_string($path) || ($path !== '' && !str_starts_with($path, '/'))) {
                continue;
            }

            $normalized[] = [
                'item' => ['value' => $path],
                'heading' => is_string($field['heading'] ?? null) ? $field['heading'] : '',
                'prefix' => is_string($field['prefix'] ?? null) ? $field['prefix'] : '',
                'suffix' => is_string($field['suffix'] ?? null) ? $field['suffix'] : '',
                'dateFormat' => is_string($field['dateFormat'] ?? null) ? $field['dateFormat'] : '',
                'formatters' => ValueFormatter::steps($field['formatters'] ?? []),
            ];
        }

        return $normalized;
    }

    public static function decodeFieldMap(mixed $fieldmap): array
    {
        if (!is_string($fieldmap)) {
            return [];
        }

        $fieldMapVariants = [
            $fieldmap,
            html_entity_decode($fieldmap),
            stripslashes($fieldmap),
            html_entity_decode(stripslashes($fieldmap)),
        ];

        foreach (array_unique($fieldMapVariants) as $fieldMapVariant) {
            $decodedFieldMap = json_decode($fieldMapVariant, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedFieldMap)) {
                return $decodedFieldMap;
            }
        }

        return [];
    }
}
