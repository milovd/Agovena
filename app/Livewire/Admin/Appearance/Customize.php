<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Appearance;

use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class Customize extends Component
{
    public string $tab = 'design';

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var list<array{text: string, short: string, emphasis: string, href: string, highlight: bool}> */
    public array $uspItems = [];

    public function mount(ThemeManager $themes): void
    {
        $this->authorize('theme.manage');
        $config = $themes->config();
        $flat = $config->all();
        $sections = $flat['homepage.sections'] ?? [];
        unset($flat['homepage.sections']);
        $usp = $flat['header.usp_items'] ?? null;
        unset($flat['header.usp_items'], $flat['header.announcement_text'], $flat['header.announcement_link']);
        $this->sections = is_array($sections) ? array_values($sections) : [];
        $this->uspItems = $config->normalizeUspItems(
            (is_array($usp) && $usp !== []) ? $usp : $config->uspItems()
        );
        $this->values = Arr::undot($flat);
    }

    public function save(ThemeManager $themes): void
    {
        $this->authorize('theme.manage');
        $schema = $themes->schemaFor($themes->active());
        $flat = Arr::dot($this->values);

        $rules = [
            'values.appearance.default_color_mode' => ['required', 'in:system,light,dark'],
            'values.colors.*' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
        foreach ($schema->fields as $field) {
            if ($field->type === 'select' && $field->options !== null) {
                $rules['values.'.$field->key] ??= ['nullable', Rule::in(array_map('strval', $field->options))];
            }
        }
        $this->validate($rules);

        foreach ($schema->fields as $field) {
            if (in_array($field->key, ['homepage.sections', 'header.usp_items'], true)) {
                continue;
            }
            if ($field->type === 'boolean') {
                $flat[$field->key] = filter_var($flat[$field->key] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        $flat['homepage.sections'] = $themes->config()->normalizeSections($this->sections);
        $flat['header.usp_items'] = $themes->config()->normalizeUspItems($this->uspItems);
        $themes->config()->setMany($flat);

        session()->flash('status', __('admin.appearance.customize.saved'));
    }

    public function addUspItem(): void
    {
        $this->uspItems[] = [
            'text' => __('admin.appearance.defaults.usp_text'),
            'short' => '',
            'emphasis' => '',
            'href' => '',
            'highlight' => false,
        ];
    }

    public function removeUspItem(int $index): void
    {
        array_splice($this->uspItems, $index, 1);
    }

    public function moveUspItem(int $index, string $direction): void
    {
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($this->uspItems[$index], $this->uspItems[$swap])) {
            return;
        }
        [$this->uspItems[$index], $this->uspItems[$swap]] = [$this->uspItems[$swap], $this->uspItems[$index]];
    }

    public function moveSection(int $index, string $direction): void
    {
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($this->sections[$index], $this->sections[$swap])) {
            return;
        }
        [$this->sections[$index], $this->sections[$swap]] = [$this->sections[$swap], $this->sections[$index]];
    }

    public function removeSection(int $index): void
    {
        array_splice($this->sections, $index, 1);
    }

    public function addTrustItem(int $sectionIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'trust_strip'
            || ! is_array($this->sections[$sectionIndex]['items'] ?? null)
            || count($this->sections[$sectionIndex]['items']) >= 6) {
            return;
        }

        $this->sections[$sectionIndex]['items'][] = ['title' => '', 'text' => ''];
    }

    public function removeTrustItem(int $sectionIndex, int $itemIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'trust_strip'
            || ! is_array($this->sections[$sectionIndex]['items'] ?? null)
            || ! isset($this->sections[$sectionIndex]['items'][$itemIndex])) {
            return;
        }

        array_splice($this->sections[$sectionIndex]['items'], $itemIndex, 1);
    }

    public function addHeroPromise(int $sectionIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'hero') {
            return;
        }
        if (! array_key_exists('promises', $this->sections[$sectionIndex])) {
            $this->customizeHeroPromises($sectionIndex);
        }
        $promises = is_array($this->sections[$sectionIndex]['promises'] ?? null) ? $this->sections[$sectionIndex]['promises'] : [];
        if (count($promises) >= 3) {
            return;
        }
        $promises[] = ['icon' => ThemeConfig::HERO_PROMISE_ICONS[0], 'title' => '', 'text' => ''];
        $this->sections[$sectionIndex]['promises'] = array_values($promises);
    }

    public function removeHeroPromise(int $sectionIndex, int $promiseIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'hero'
            || ! isset($this->sections[$sectionIndex]['promises'][$promiseIndex])) {
            return;
        }

        array_splice($this->sections[$sectionIndex]['promises'], $promiseIndex, 1);
    }

    /** Copies the theme default promises into a hero that still uses them, so the merchant can edit them. */
    public function customizeHeroPromises(int $sectionIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'hero'
            || array_key_exists('promises', $this->sections[$sectionIndex])) {
            return;
        }
        $defaults = __('storefront.hero.default_promises');
        $this->sections[$sectionIndex]['promises'] = is_array($defaults) ? array_values($defaults) : [];
    }

    /** Copies the theme default items into a highlights or FAQ section, so the merchant can edit them. */
    public function customizeSectionItems(int $sectionIndex): void
    {
        $type = $this->sections[$sectionIndex]['type'] ?? null;
        if (! isset(ThemeConfig::SECTION_ITEM_LIMITS[$type]) || array_key_exists('items', $this->sections[$sectionIndex])) {
            return;
        }
        $this->sections[$sectionIndex]['items'] = $this->defaultSectionItems($type);
    }

    public function addSectionItem(int $sectionIndex): void
    {
        $type = $this->sections[$sectionIndex]['type'] ?? null;
        if (! isset(ThemeConfig::SECTION_ITEM_LIMITS[$type])) {
            return;
        }
        if (! array_key_exists('items', $this->sections[$sectionIndex])) {
            $this->customizeSectionItems($sectionIndex);
        }
        $items = is_array($this->sections[$sectionIndex]['items'] ?? null) ? array_values($this->sections[$sectionIndex]['items']) : [];
        if (count($items) >= ThemeConfig::SECTION_ITEM_LIMITS[$type]) {
            $this->sections[$sectionIndex]['items'] = $items;

            return;
        }
        $items[] = $type === 'faq'
            ? ['question' => '', 'answer' => '']
            : ['icon' => ThemeConfig::HIGHLIGHT_ICONS[0], 'title' => '', 'text' => ''];
        $this->sections[$sectionIndex]['items'] = $items;
    }

    public function removeSectionItem(int $sectionIndex, int $itemIndex): void
    {
        $type = $this->sections[$sectionIndex]['type'] ?? null;
        if (! isset(ThemeConfig::SECTION_ITEM_LIMITS[$type])
            || ! is_array($this->sections[$sectionIndex]['items'] ?? null)
            || ! isset($this->sections[$sectionIndex]['items'][$itemIndex])) {
            return;
        }

        array_splice($this->sections[$sectionIndex]['items'], $itemIndex, 1);
    }

    /** @return list<array<string, string>> */
    private function defaultSectionItems(string $type): array
    {
        $defaults = __($type === 'faq' ? 'storefront.faq.defaults' : 'storefront.highlights.defaults');

        return is_array($defaults) ? array_values($defaults) : [];
    }

    public function addSection(string $type): void
    {
        $this->sections[] = match ($type) {
            'hero' => [
                'type' => 'hero',
                'eyebrow' => __('admin.appearance.defaults.hero_eyebrow'),
                'title' => __('admin.appearance.defaults.hero_title'),
                'lede' => '',
                'cta_label' => __('admin.appearance.defaults.hero_cta_label'),
                'cta_href' => '#catalog',
                'promises' => is_array(__('storefront.hero.default_promises')) ? array_values(__('storefront.hero.default_promises')) : [],
            ],
            'featured_products' => [
                'type' => 'featured_products',
                'title' => __('admin.appearance.defaults.featured_products_title'),
                'lede' => '',
                'limit' => 8,
            ],
            'featured_categories' => [
                'type' => 'featured_categories',
                'title' => __('admin.appearance.defaults.featured_categories_title'),
                'lede' => '',
            ],
            'trust_strip' => [
                'type' => 'trust_strip',
                'items' => [
                    [
                        'title' => __('admin.appearance.defaults.trust_item_title'),
                        'text' => __('admin.appearance.defaults.trust_item_text'),
                    ],
                ],
            ],
            'highlights' => [
                'type' => 'highlights',
                'title' => __('storefront.highlights.title'),
                'lede' => '',
                'image' => '',
                'items' => $this->defaultSectionItems('highlights'),
            ],
            'faq' => [
                'type' => 'faq',
                'title' => __('storefront.faq.title'),
                'items' => $this->defaultSectionItems('faq'),
            ],
            'promo_split' => [
                'type' => 'promo_split',
                'title' => __('admin.appearance.defaults.promo_title'),
                'body' => '',
                'cta_label' => __('admin.appearance.defaults.promo_cta_label'),
                'cta_href' => '#catalog',
                'image' => '',
            ],
            default => [
                'type' => 'rich_text',
                'title' => __('admin.appearance.defaults.rich_text_title'),
                'body' => '',
            ],
        };
    }

    public function render(ThemeManager $themes)
    {
        $this->authorize('theme.manage');
        $theme = $themes->active();
        $schema = $themes->schemaFor($theme);
        $groups = $schema->grouped();

        return view('livewire.admin.appearance.customize', [
            'theme' => $theme,
            'groups' => $groups,
            'tabs' => [
                'design' => __('admin.appearance.customize.tabs.design'),
                'header' => __('admin.appearance.customize.tabs.header'),
                'storefront' => __('admin.appearance.customize.tabs.storefront'),
                'homepage' => __('admin.appearance.customize.tabs.homepage'),
            ],
        ])->layout('layouts.admin', [
            'title' => __('admin.appearance.customize.title'),
        ]);
    }
}
