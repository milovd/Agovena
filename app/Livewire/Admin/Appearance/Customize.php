<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Appearance;

use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Customize extends Component
{
    public string $tab = 'homepage';

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var list<array{text: string, short: string, emphasis: string, href: string, highlight: bool}> */
    public array $uspItems = [];

    /** The homepage section whose settings are open in the side panel. */
    public ?int $selectedSection = null;

    public string $device = 'desktop';

    /** Identifies this editing session's unsaved draft for the preview frame. */
    #[Locked]
    public string $previewToken = '';

    #[Locked]
    public string $draftHash = '';

    #[Locked]
    public string $savedHash = '';

    /** Fingerprint of everything except in-place text; a change here reloads the preview. */
    #[Locked]
    public string $layoutHash = '';

    /** Section text the preview patches in place without reloading. */
    private const INLINE_TEXT_KEYS = ['title', 'lede', 'eyebrow', 'body', 'cta_label'];

    private const INLINE_ITEM_KEYS = ['title', 'text', 'question', 'answer'];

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

        $this->previewToken = ThemePreview::newToken();
        $this->storeDraft($themes);
        $this->savedHash = $this->draftHash;
    }

    /** Keeps the preview draft in step with the panel after every change. */
    public function rendering(): void
    {
        if ($this->previewToken === '' || auth()->user()?->can('theme.manage') !== true) {
            return;
        }

        $themes = app(ThemeManager::class);
        if ($this->draftFingerprint($themes) === $this->draftHash) {
            return;
        }

        $previousLayout = $this->layoutHash;
        $this->storeDraft($themes);
        if ($this->layoutHash !== $previousLayout) {
            $this->dispatch('customizer-preview-refresh');
        }
    }

    public function selectSection(int $index): void
    {
        $this->tab = 'homepage';
        $this->selectedSection = isset($this->sections[$index]) ? $index : null;
        if ($this->selectedSection !== null) {
            $this->dispatch('customizer-section-selected', index: $this->selectedSection);
        }
    }

    public function closeSection(): void
    {
        $this->selectedSection = null;
    }

    public function setDevice(string $device): void
    {
        $this->device = in_array($device, ['desktop', 'tablet', 'mobile'], true) ? $device : 'desktop';
    }

    private function storeDraft(ThemeManager $themes): void
    {
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $flat = $this->draftValues($themes);
        $this->draftHash = md5((string) json_encode($flat));
        $this->layoutHash = md5((string) json_encode($this->withoutInlineText($flat)));
        app(ThemePreview::class)->store((int) $user->getAuthIdentifier(), $this->previewToken, $themes->active()->id, $flat);
    }

    /**
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function withoutInlineText(array $flat): array
    {
        $sections = is_array($flat['homepage.sections'] ?? null) ? $flat['homepage.sections'] : [];
        foreach ($sections as $i => $section) {
            foreach (self::INLINE_TEXT_KEYS as $key) {
                if (array_key_exists($key, $section)) {
                    $sections[$i][$key] = ($section[$key] ?? '') === '' ? '' : '*';
                }
            }
            foreach (['items', 'promises'] as $list) {
                foreach (is_array($section[$list] ?? null) ? $section[$list] : [] as $j => $item) {
                    foreach (self::INLINE_ITEM_KEYS as $key) {
                        if (is_array($item) && array_key_exists($key, $item)) {
                            $sections[$i][$list][$j][$key] = ($item[$key] ?? '') === '' ? '' : '*';
                        }
                    }
                }
            }
        }
        $flat['homepage.sections'] = $sections;

        return $flat;
    }

    private function draftFingerprint(ThemeManager $themes): string
    {
        return md5((string) json_encode($this->draftValues($themes)));
    }

    /**
     * The panel state as flat theme settings, cleaned like a save. Values that would fail
     * validation (colors, select options) fall back to the saved ones instead of reaching the page.
     *
     * @return array<string, mixed>
     */
    private function draftValues(ThemeManager $themes): array
    {
        $theme = $themes->active();
        $schema = $themes->schemaFor($theme);
        $flat = Arr::dot($this->values);

        foreach ($schema->fields as $field) {
            if (in_array($field->key, ['homepage.sections', 'header.usp_items'], true) || ! array_key_exists($field->key, $flat)) {
                continue;
            }
            $value = $flat[$field->key];
            $valid = match (true) {
                $field->type === 'boolean' => true,
                $field->type === 'color' || str_starts_with($field->key, 'colors.') => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1,
                $field->type === 'select' && $field->options !== null => in_array((string) $value, array_map('strval', $field->options), true),
                default => is_scalar($value) || $value === null,
            };
            if (! $valid) {
                unset($flat[$field->key]);

                continue;
            }
            if ($field->type === 'boolean') {
                $flat[$field->key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (array_keys($flat) as $key) {
            if (str_starts_with($key, 'colors.') && ! (is_string($flat[$key]) && preg_match('/^#[0-9a-fA-F]{6}$/', $flat[$key]) === 1)) {
                unset($flat[$key]);
            }
        }

        $config = $themes->config($theme);
        $flat['homepage.sections'] = $config->normalizeSections($this->sections);
        $flat['header.usp_items'] = $config->normalizeUspItems($this->uspItems);

        return $flat;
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
        $this->savedHash = $this->draftFingerprint($themes);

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
        if ($this->selectedSection === $index) {
            $this->selectedSection = $swap;
        }
    }

    public function removeSection(int $index): void
    {
        array_splice($this->sections, $index, 1);
        $this->selectedSection = null;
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
        $this->selectSection(array_key_last($this->sections));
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
                'homepage' => __('admin.appearance.customize.tabs.homepage'),
                'header' => __('admin.appearance.customize.tabs.header'),
                'storefront' => __('admin.appearance.customize.tabs.storefront'),
                'design' => __('admin.appearance.customize.tabs.design'),
            ],
            'previewUrl' => route('storefront.home', [ThemePreview::QUERY_KEY => $this->previewToken]),
            'dirty' => $this->draftFingerprint($themes) !== $this->savedHash,
        ])->layout('layouts.admin', [
            'title' => __('admin.appearance.customize.title'),
        ]);
    }
}
