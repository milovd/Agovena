<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Appearance;

use App\Agovena\Storefront\StorefrontTexts;
use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Customize extends Component
{
    public const TABS = ['homepage', 'header', 'storefront', 'design', 'texts'];

    public const PREVIEW_AREAS = ['store', 'admin'];

    /** Opened from the URL too (?tab=header), so other screens can link straight to a tab. */
    #[Url(as: 'tab', except: 'homepage')]
    public string $tab = 'homepage';

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var list<array<string, mixed>> Benefits bar items; texts are locale => text maps. */
    public array $uspItems = [];

    /** @var array<string, string> Footer tagline per language; empty uses the theme default. */
    public array $footerTagline = [];

    /** @var array<string, mixed> Storefront text overrides, nested like the lang keys and ending in locale => text. */
    public array $texts = [];

    /** Texts tab: the open group (e.g. storefront.cart) and the search. */
    public string $textGroup = '';

    public string $textSearch = '';

    /** The language whose copy is being edited; the preview renders in it. */
    public string $locale = 'en';

    /** The homepage section whose settings are open in the side panel. */
    public ?int $selectedSection = null;

    public string $device = 'desktop';

    /** What the preview frame shows: the store, or an Admin page with the draft colours. */
    public string $previewArea = 'store';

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
        $this->updatedTab();
        $config = $themes->config();
        $flat = $config->all();
        $sections = $flat['homepage.sections'] ?? [];
        $usp = $flat['header.usp_items'] ?? null;
        $tagline = $flat['footer.tagline'] ?? '';
        $this->texts = $config->normalizeTexts($flat['texts'] ?? []);
        unset($flat['homepage.sections'], $flat['header.usp_items'], $flat['header.announcement_text'], $flat['header.announcement_link'], $flat['footer.tagline'], $flat['texts']);
        $this->sections = $config->normalizeSections(is_array($sections) ? array_values($sections) : []);
        $this->uspItems = $config->normalizeUspItems(is_array($usp) ? $usp : $config->defaultUspItems());
        $this->footerTagline = $config->normalizeText($tagline, 240);
        $this->values = Arr::undot($flat);
        $this->locale = in_array(app()->getLocale(), ThemeConfig::locales(), true) ? app()->getLocale() : ThemeConfig::locales()[0];

        $this->previewToken = ThemePreview::newToken();
        $this->storeDraft($themes);
        $this->savedHash = $this->savedFingerprint($themes);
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

    /** Unknown tab names (typed in the URL or sent by the browser) fall back to the first tab. */
    public function updatedTab(): void
    {
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = self::TABS[0];
        }
    }

    public function closeSection(): void
    {
        $this->selectedSection = null;
    }

    public function switchLocale(string $locale): void
    {
        if (in_array($locale, ThemeConfig::locales(), true)) {
            $this->locale = $locale;
            // The menu editors keep their own copy of the edited language.
            $this->dispatch('customizer-locale-changed', locale: $locale);
        }
    }

    public function setDevice(string $device): void
    {
        $this->device = in_array($device, ['desktop', 'tablet', 'mobile'], true) ? $device : 'desktop';
    }

    public function setPreviewArea(string $area): void
    {
        $this->previewArea = in_array($area, self::PREVIEW_AREAS, true) ? $area : self::PREVIEW_AREAS[0];
    }

    /** The frame address for the chosen area; both carry this session's draft token. */
    private function previewUrl(): string
    {
        $route = $this->previewArea === 'admin' ? 'admin.dashboard' : 'storefront.home';

        return route($route, [ThemePreview::QUERY_KEY => $this->previewToken]);
    }

    private function storeDraft(ThemeManager $themes): void
    {
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $flat = $this->draftValues($themes);
        $this->draftHash = md5((string) json_encode([$flat, $this->locale]));
        $this->layoutHash = md5((string) json_encode([$this->withoutInlineText($flat), $this->locale]));
        app(ThemePreview::class)->store((int) $user->getAuthIdentifier(), $this->previewToken, $themes->active()->id, $flat, $this->locale);
    }

    /**
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function withoutInlineText(array $flat): array
    {
        $sections = is_array($flat['homepage.sections'] ?? null) ? $flat['homepage.sections'] : [];
        foreach ($sections as $i => $section) {
            // Shown text always has an element (the theme default when empty), so any value counts as the same layout.
            foreach (self::INLINE_TEXT_KEYS as $key) {
                if (array_key_exists($key, $section)) {
                    $sections[$i][$key] = '*';
                }
            }
            foreach (['items', 'promises'] as $list) {
                foreach (is_array($section[$list] ?? null) ? $section[$list] : [] as $j => $item) {
                    foreach (self::INLINE_ITEM_KEYS as $key) {
                        if (is_array($item) && array_key_exists($key, $item)) {
                            $sections[$i][$list][$j][$key] = '*';
                        }
                    }
                }
            }
        }
        $flat['homepage.sections'] = $sections;
        // Store texts are typed in place or shown live, so they never need a reload.
        $flat['texts'] = '*';

        return $flat;
    }

    private function draftFingerprint(ThemeManager $themes): string
    {
        return md5((string) json_encode([$this->draftValues($themes), $this->locale]));
    }

    private function savedFingerprint(ThemeManager $themes): string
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
        $flat['footer.tagline'] = $config->normalizeText($this->footerTagline, 240);
        $flat['texts'] = $config->normalizeTexts($this->texts);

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
        $flat['footer.tagline'] = $themes->config()->normalizeText($this->footerTagline, 240);
        $flat['texts'] = $themes->config()->normalizeTexts($this->texts);
        $themes->config()->setMany($flat);
        $this->savedHash = $this->savedFingerprint($themes);
        // The page hosting the editor repaints its Admin chrome with the saved colours, no reload needed.
        $this->dispatch('agovena-theme-colors-saved', variables: $themes->config()->customizedColorVariables());

        session()->flash('status', __('admin.appearance.customize.saved'));
    }

    /** Fills every color field with a look the theme ships; the preview follows and Save keeps it. */
    public function applyLook(string $key, ThemeManager $themes): void
    {
        $this->authorize('theme.manage');
        foreach ($themes->schemaFor($themes->active())->looks() as $look) {
            if ($look['key'] !== $key) {
                continue;
            }
            foreach ($look['colors'] as $field => $color) {
                data_set($this->values, $field, $color);
                $this->resetValidation('values.'.$field);
            }

            return;
        }
    }

    public function addUspItem(): void
    {
        $this->uspItems[] = ['text' => [], 'short' => [], 'emphasis' => [], 'href' => '', 'highlight' => false];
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

        $this->sections[$sectionIndex]['items'][] = ['title' => [], 'text' => []];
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
        $promises[] = ['icon' => ThemeConfig::HERO_PROMISE_ICONS[0], 'title' => [], 'text' => []];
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

    /** Turns the theme default promises into editable items; their texts keep following the lang files until changed. */
    public function customizeHeroPromises(int $sectionIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'hero'
            || array_key_exists('promises', $this->sections[$sectionIndex])) {
            return;
        }
        $this->sections[$sectionIndex]['promises'] = $this->presetItems('promises', ['title', 'text']);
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
            ? ['question' => [], 'answer' => []]
            : ['icon' => ThemeConfig::HIGHLIGHT_ICONS[0], 'title' => [], 'text' => []];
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

    /** @return list<array<string, mixed>> */
    private function defaultSectionItems(string $type): array
    {
        return $this->presetItems($type, $type === 'faq' ? ['question', 'answer'] : ['title', 'text']);
    }

    /**
     * Editable items that point at the theme defaults, with no own text yet.
     *
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    private function presetItems(string $list, array $fields): array
    {
        $items = [];
        foreach (app(ThemeManager::class)->config()->defaultItems($list, 'en') as $index => $default) {
            $item = ['preset' => $index] + array_fill_keys($fields, []);
            if (isset($default['icon'])) {
                $item = ['icon' => (string) $default['icon']] + $item;
            }
            $items[] = $item;
        }

        return $items;
    }

    public function addSection(string $type): void
    {
        // New sections start with the theme copy from the lang files, in every language.
        $this->sections[] = match ($type) {
            'hero' => ['type' => 'hero', 'eyebrow' => [], 'title' => [], 'lede' => [], 'cta_label' => [], 'cta_href' => '#catalog'],
            'featured_products' => ['type' => 'featured_products', 'title' => [], 'lede' => [], 'limit' => 8],
            'featured_categories' => ['type' => 'featured_categories', 'title' => [], 'lede' => []],
            'trust_strip' => ['type' => 'trust_strip', 'items' => [['title' => [], 'text' => []]]],
            'highlights' => ['type' => 'highlights', 'title' => [], 'lede' => [], 'image' => ''],
            'faq' => ['type' => 'faq', 'title' => []],
            'promo_split' => ['type' => 'promo_split', 'title' => [], 'body' => [], 'cta_label' => [], 'cta_href' => '#catalog', 'image' => ''],
            default => ['type' => 'rich_text', 'title' => [], 'body' => []],
        };
        $this->selectSection(array_key_last($this->sections));
    }

    public function openTextGroup(string $group): void
    {
        $this->textGroup = array_key_exists($group, app(StorefrontTexts::class)->grouped()) ? $group : '';
        $this->textSearch = '';
    }

    /**
     * What the texts tab shows: the groups, the rows of the open group, or search results.
     *
     * @return array{groups: array<string, array{label: string, count: int, edited: int}>, rows: list<array{key: string, label: string, default: string, long: bool}>, searching: bool}
     */
    private function textPanel(): array
    {
        $catalog = app(StorefrontTexts::class);
        $grouped = $catalog->grouped();
        $edited = fn (string $key): bool => is_string(Arr::get($this->texts, $key.'.'.$this->locale)) && trim((string) Arr::get($this->texts, $key.'.'.$this->locale)) !== '';
        $label = static function (string $group): string {
            [$area, $name] = explode('.', $group, 2);
            $area = __($area === 'customer' ? 'admin.appearance.customize.texts.area_account' : 'admin.appearance.customize.texts.area_store');

            return $area.' · '.Str::headline($name);
        };

        $groups = [];
        foreach ($grouped as $group => $keys) {
            $groups[$group] = ['label' => $label($group), 'count' => count($keys), 'edited' => count(array_filter($keys, $edited))];
        }

        $search = mb_strtolower(trim($this->textSearch));
        $searching = mb_strlen($search) >= 2;
        $keys = $searching ? $catalog->keys() : ($grouped[$this->textGroup] ?? []);
        $rows = [];
        foreach ($keys as $key) {
            $default = $catalog->defaultText($key, $this->locale);
            $own = (string) Arr::get($this->texts, $key.'.'.$this->locale, '');
            if ($searching && ! str_contains(mb_strtolower($key.' '.$default.' '.$own), $search)) {
                continue;
            }
            $parts = explode('.', $key);
            $rows[] = [
                'key' => $key,
                'label' => Str::headline(implode(' ', array_slice($parts, count($parts) > 2 ? 2 : 1))),
                'default' => $default,
                'long' => mb_strlen($default) > 70,
            ];
            if (count($rows) >= 60) {
                break;
            }
        }

        return ['groups' => $groups, 'rows' => $rows, 'searching' => $searching];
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
            'looks' => $this->tab === 'design' ? $schema->looks() : [],
            'activeLook' => $this->tab === 'design' ? $schema->activeLook(Arr::dot($this->values)) : null,
            'tabs' => array_combine(self::TABS, array_map(static fn (string $key): string => __('admin.appearance.customize.tabs.'.$key), self::TABS)),
            'textPanel' => $this->tab === 'texts' ? $this->textPanel() : null,
            'previewUrl' => $this->previewUrl(),
            'dirty' => $this->savedFingerprint($themes) !== $this->savedHash,
            'config' => $themes->config($theme),
            'locales' => array_intersect_key((array) config('agovena.locales', []), array_flip(ThemeConfig::locales())),
        ])->layout('layouts.admin', [
            'title' => __('admin.appearance.customize.title'),
        ]);
    }
}
