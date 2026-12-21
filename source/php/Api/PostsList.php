<?php

namespace ModularityJsonRender\Api;

use Municipio\PostsList\Config\AppearanceConfig\DefaultAppearanceConfig;
use Municipio\PostsList\Config\FilterConfig\DefaultFilterConfig;
use Municipio\PostsList\PostsListFeature;
use Municipio\PostsList\ViewCallableProviders\GetPostColumnClasses;

/** Adapt mapped records to Municipio's view contract without changing the global WP query. */
final class PostsList
{
    public static function available(): bool
    {
        return is_callable([PostsListFeature::class, 'getTemplateDir'])
            && class_exists(GetPostColumnClasses::class)
            && class_exists(DefaultAppearanceConfig::class)
            && class_exists(DefaultFilterConfig::class);
    }

    public static function grid(): string
    {
        return self::available()
            ? 's-posts-list o-layout-grid o-layout-grid--cols-12 o-layout-grid--col-span-12 o-layout-grid--gap-6'
            : 'o-grid';
    }

    public static function columns(int $columns): string
    {
        if (!self::available()) {
            return 'o-grid-12@xs o-grid-' . intdiv(12, max(1, $columns)) . '@md';
        }

        $appearance = new class ($columns) extends DefaultAppearanceConfig {
            public function __construct(private int $columns) {}
            public function getNumberOfColumns(): int { return $this->columns; }
        };
        $classes = (new GetPostColumnClasses($appearance))->getCallable();
        return implode(' ', $classes());
    }

    public static function item(string $heading, string $summary, string $link, ?array $image, string $ratio, string $metadata): array
    {
        $record = new class ($heading, $link, $image, $ratio) {
            public function __construct(
                private string $heading,
                private string $link,
                private ?array $image,
                private string $ratio
            ) {}
            public function getTitle(): string { return esc_html($this->heading); }
            public function getPermalink(): string { return $this->link; }
            public function getImage(): ?array { return $this->image; }
            public function getImageRatio(): string { return $this->ratio; }
            public function getPlaceholderImageUrl(): ?string { return null; }
        };

        return [
            'post' => $record,
            'appearanceConfig' => $record,
            'getExcerpt' => static fn ($post, int $words = 55) => $link ? wp_trim_words($summary, $words) : $summary,
            'getTags' => static fn () => [],
            'getReadingTime' => static fn () => $metadata ?: null,
            'getDateFormat' => static fn () => null,
            'showDateBadge' => static fn () => false,
            'shouldDisplayPlaceholderImage' => static fn () => false,
        ];
    }

    /** Keep the native card as the sortable grid child. */
    public static function card(string $html, int $index, string $classes, string $ratio): string
    {
        $tags = new \WP_HTML_Tag_Processor($html);
        if ($tags->next_tag(['class_name' => 'c-card'])) {
            foreach (explode(' ', $classes) as $class) {
                $tags->add_class($class);
            }
            foreach ($tags->class_list() as $class) {
                if (str_starts_with($class, 'c-card--ratio-')) {
                    $tags->remove_class($class);
                }
            }
            $tags->add_class('c-card--ratio-' . str_replace(':', '-', $ratio));
            $tags->add_class('mjr-layout__item');
            $tags->set_attribute('data-js-pagination-item', true);
            $tags->set_attribute('data-json-record-index', (string) $index);
        }
        return $tags->get_updated_html();
    }

    public static function archiveControls(array $fields, string $id, bool $backend, bool $enableSearch): array
    {
        $search = $backend || !$enableSearch ? null : ['label' => __('Search', 'modularity-json-render'), 'index' => 'client'];
        $selects = [];
        $extra = [];
        foreach ($fields as $i => $field) {
            if ($field['type'] === 'search' && !$search) {
                $search = $field + ['index' => $i];
            } elseif ($field['type'] === 'select') {
                $attrs = ['data-mjr-param' => $i];
                if (!$backend) {
                    $attrs += ['data-js-filter-select-target' => $id, 'data-js-filter-select' => 'data-facet-' . $i];
                }
                $options = [];
                foreach ($field['options'] as $value => $label) {
                    $options['opt-' . $value] = esc_html($label);
                }
                $selects[] = [
                    'label' => $field['label'], 'name' => $id . '-' . $i,
                    'options' => $options, 'placeholder' => __('All', 'modularity-json-render'),
                    'selectAttributeList' => $attrs,
                ];
            } else {
                $extra[$i] = $field;
            }
        }
        return [
            'filterConfig' => new class ($search !== null) extends DefaultFilterConfig {
                public function __construct(private bool $search) {}
                public function isTextSearchEnabled(): bool { return $this->search; }
            },
            'getTextSearchFieldArguments' => static fn () => [
                'name' => $id . '-search', 'type' => 'search', 'label' => $search['label'],
                'fieldAttributeList' => ['data-mjr-param' => $search['index'], 'maxlength' => 100],
            ],
            'hasTaxonomyFilters' => $selects !== [],
            'getTaxonomyFilterSelectComponentArguments' => static fn () => $selects,
            'getFilterFormSubmitButtonArguments' => static fn () => [
                'text' => __('Reset filters', 'modularity-json-render'), 'style' => 'basic', 'size' => 'sm',
                'attributeList' => ['data-mjr-reset' => true, 'type' => 'button'],
            ],
            'extra' => $extra,
        ];
    }
}
