<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Appearance;

use App\Agovena\Catalog\RenameCategory;
use App\Agovena\Content\ManageMenuItems;
use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Agovena\Theme\EditableTexts;
use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Customize extends Component
{
    public const TABS = ['homepage', 'header', 'storefront', 'design'];

    public const PREVIEW_AREAS = ['store', 'admin'];

    /** Opened from the URL too (?tab=header), so other screens can link straight to a tab. */
    #[Url(as: 'tab', except: 'homepage')]
    public string $tab = 'homepage';

    /** Menu item clicked in the preview; a menu editor mounted by that tab switch opens it at once. */
    public ?int $revealMenuItem = null;

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var list<array<string, mixed>> Benefits bar items; texts are locale => text maps. */
    public array $uspItems = [];

    /** @var array<string, string> Footer tagline per language; empty uses the theme default. */
    public array $footerTagline = [];

    /** @var array<string, mixed> Fixed homepage, header and footer texts (EditableTexts), nested like the lang keys. */
    public array $texts = [];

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

    /** Benefits bar text typed in the preview; emphasis changes the markup, so it still reloads. */
    private const INLINE_USP_KEYS = ['text', 'short'];

    /** Lists whose items the preview may edit, with the default list they start from (null: no defaults). */
    private const INLINE_LISTS = [
        'hero' => ['promises' => 'promises'],
        'highlights' => ['items' => 'highlights'],
        'faq' => ['items' => 'faq'],
    ];

    /** Longest text the preview may send (the rich text body); normalization trims each field to its own limit. */
    private const INLINE_MAX_LENGTH = 10000;

    public function mount(ThemeManager $themes): void
    {
        $this->authorize('theme.manage');
        $this->updatedTab();
        $config = $themes->config();
        $flat = $config->all();
        $sections = $flat['homepage.sections'] ?? [];
        $usp = $flat['header.usp_items'] ?? null;
        $tagline = $flat['footer.tagline'] ?? '';
        // Only the homepage, header and footer texts are edited here; older overrides of other keys stay stored.
        $this->texts = EditableTexts::extract(is_array($flat['texts'] ?? null) ? $flat['texts'] : []);
        unset($flat['homepage.sections'], $flat['header.usp_items'], $flat['header.announcement_text'], $flat['header.announcement_link'], $flat['footer.tagline'], $flat['texts']);
        $this->sections = $config->normalizeSections(is_array($sections) ? array_values($sections) : []);
        // Item lists show as editable items right away; untouched items keep following the theme defaults.
        foreach (array_keys($this->sections) as $index) {
            $this->materializeList($index);
        }
        $this->uspItems = $config->normalizeUspItems(is_array($usp) ? $usp : $config->defaultUspItems());
        $this->footerTagline = $config->normalizeFooterTagline($tagline);
        $this->prefillTexts($config);
        $this->values = Arr::undot($flat);
        $this->locale = in_array(app()->getLocale(), ThemeConfig::locales(), true) ? app()->getLocale() : ThemeConfig::locales()[0];

        $this->previewToken = ThemePreview::newToken();
        $this->storeDraft($themes);
        $this->savedHash = $this->savedFingerprint($themes);
    }

    /**
     * Fields show the text the store shows: the merchant's own text, else the default of that
     * language. Saving drops every text equal to its default again (ThemeConfig, EditableTexts),
     * so only real changes are stored and an edited lang file keeps flowing through.
     */
    private function prefillTexts(ThemeConfig $config): void
    {
        $fill = static function (mixed $value, \Closure $default): array {
            $out = [];
            foreach (ThemeConfig::locales() as $locale) {
                $own = is_array($value) && is_string($value[$locale] ?? null) ? $value[$locale] : '';
                $out[$locale] = $own !== '' ? $own : $default($locale);
            }

            return $out;
        };
        foreach ($this->sections as $index => $section) {
            $type = (string) $section['type'];
            foreach (array_keys(ThemeConfig::SECTION_TEXT_FIELDS[$type] ?? []) as $field) {
                $this->sections[$index][$field] = $fill($section[$field] ?? [], static fn (string $locale): string => $config->defaultText($type, $field, $locale));
            }
            foreach (self::INLINE_LISTS[$type] ?? [] as $list => $defaults) {
                foreach (is_array($section[$list] ?? null) ? $section[$list] : [] as $itemIndex => $item) {
                    if (! is_array($item) || ! is_int($item['preset'] ?? null)) {
                        continue;
                    }
                    foreach ($type === 'faq' ? ['question', 'answer'] : ['title', 'text'] as $field) {
                        $this->sections[$index][$list][$itemIndex][$field] = $fill($item[$field] ?? [], static fn (string $locale): string => (string) ($config->defaultItems($defaults, $locale)[$item['preset']][$field] ?? ''));
                    }
                }
            }
        }
        foreach ($this->uspItems as $index => $item) {
            if (! is_int($item['preset'] ?? null)) {
                continue;
            }
            foreach (['text', 'short', 'emphasis'] as $field) {
                $this->uspItems[$index][$field] = $fill($item[$field] ?? [], static fn (string $locale): string => (string) ($config->defaultItems('usp', $locale)[$item['preset']][$field] ?? ''));
            }
        }
        $this->footerTagline = $fill($this->footerTagline, static fn (string $locale): string => (string) trans('storefront.theme_defaults.footer_tagline', [], $locale));
        foreach (EditableTexts::keys() as $key) {
            $value = Arr::get($this->texts, $key);
            Arr::set($this->texts, $key, $fill($value, static fn (string $locale): string => EditableTexts::fileText($key, $locale)));
        }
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
        $this->revealMenuItem = null;
    }

    public function closeSection(): void
    {
        $this->selectedSection = null;
    }

    /**
     * Text focused in the preview: the panel opens the place where that text is edited, so the
     * merchant sees its field (a section, or the Header or Footer tab).
     */
    public function reveal(string $path): void
    {
        $parts = explode('.', $path);
        $place = match ($parts[0]) {
            'sections' => ctype_digit($parts[1] ?? '') && isset($this->sections[(int) $parts[1]]) ? (int) $parts[1] : null,
            'uspItems' => 'header',
            'footerTagline' => 'footer',
            'texts' => EditableTexts::owner(implode('.', array_slice($parts, 1, -1))),
            'menu' => ctype_digit($parts[1] ?? '') ? $this->menuPlace((int) $parts[1]) : null,
            default => null,
        };
        if (is_string($place) && ! in_array($place, ['header', 'footer'], true)) {
            $index = array_search($place, array_column($this->sections, 'type'), true);
            $place = is_int($index) ? $index : null;
        }
        if (is_int($place)) {
            $this->tab = 'homepage';
            $this->selectedSection = $place;
            $this->dispatch('customizer-section-selected', index: $place);
        } elseif ($place !== null) {
            $this->tab = $place === 'header' ? 'header' : 'storefront';
        }
        if ($parts[0] === 'menu' && $place !== null) {
            // The menu editor of that menu opens the clicked item, like a section opens for its text.
            $this->revealMenuItem = (int) $parts[1];
            $this->dispatch('customizer-reveal-menu-item', id: (int) $parts[1]);
        }
    }

    private function menuPlace(int $id): ?string
    {
        $handle = Menu::query()->whereKey(MenuItem::query()->whereKey($id)->value('menu_id'))->value('handle');

        return match ($handle) {
            null => null,
            'header' => 'header',
            default => 'footer',
        };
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
        $this->layoutHash = md5((string) json_encode([$this->withoutInlineText($flat, $themes->config()), $this->locale]));
        app(ThemePreview::class)->store((int) $user->getAuthIdentifier(), $this->previewToken, $themes->active()->id, $flat, $this->locale);
    }

    /**
     * The draft without the text the preview types in place, so typing never reloads the frame.
     * Item lists keep only their shape (count and icons): turning theme default items into
     * editable ones while typing renders the same page and must not reload either.
     *
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function withoutInlineText(array $flat, ThemeConfig $config): array
    {
        $sections = is_array($flat['homepage.sections'] ?? null) ? $flat['homepage.sections'] : [];
        foreach ($sections as $i => $section) {
            // Shown text always has an element (the theme default when empty), so any value counts as the same layout.
            foreach (self::INLINE_TEXT_KEYS as $key) {
                if (array_key_exists($key, $section)) {
                    $sections[$i][$key] = '*';
                }
            }
            foreach (self::INLINE_LISTS[$section['type'] ?? ''] ?? [] as $list => $defaults) {
                $items = array_key_exists($list, $section) ? $section[$list] : $config->defaultItems($defaults, 'en');
                $sections[$i][$list] = array_map(static fn (mixed $item): string => is_array($item) ? (string) ($item['icon'] ?? '') : '', is_array($items) ? array_values($items) : []);
            }
        }
        $flat['homepage.sections'] = $sections;
        foreach (is_array($flat['header.usp_items'] ?? null) ? $flat['header.usp_items'] : [] as $j => $item) {
            foreach (self::INLINE_USP_KEYS as $key) {
                if (is_array($item) && array_key_exists($key, $item)) {
                    $flat['header.usp_items'][$j][$key] = '*';
                }
            }
        }
        $flat['footer.tagline'] = '*';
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
        $flat['homepage.sections'] = $this->storedSections($config);
        $flat['header.usp_items'] = $config->normalizeUspItems($this->uspItems);
        $flat['footer.tagline'] = $config->normalizeFooterTagline($this->footerTagline);
        $flat['texts'] = $this->mergedTexts($themes);

        return $flat;
    }

    /**
     * Sections as stored: an item list still equal to the theme defaults is left out, so it keeps
     * following the theme (and any default item a later version adds).
     *
     * @return list<array<string, mixed>>
     */
    private function storedSections(ThemeConfig $config): array
    {
        $sections = $config->normalizeSections($this->sections);
        foreach ($sections as $index => $section) {
            $type = (string) $section['type'];
            foreach (self::INLINE_LISTS[$type] ?? [] as $list => $defaults) {
                if (! array_key_exists($list, $section)) {
                    continue;
                }
                $untouched = $config->normalizeSections([['type' => $type, $list => $this->presetItems($defaults, $type === 'faq' ? ['question', 'answer'] : ['title', 'text'])]])[0][$list] ?? null;
                if ($section[$list] === $untouched) {
                    unset($sections[$index][$list]);
                }
            }
        }

        return $sections;
    }

    /**
     * The stored "texts" setting with this editor's texts in it.
     *
     * @return array<string, mixed>
     */
    private function mergedTexts(ThemeManager $themes): array
    {
        $stored = app(SettingsRepository::class)->get($themes->active()->settingsGroup(), 'texts', []);

        return EditableTexts::merge(is_array($stored) ? $stored : [], $this->texts);
    }

    /**
     * Text typed straight into the preview. Theme texts go into the draft like the panel fields;
     * menu labels are stored at once, like the menu editor does. Only known paths in the edited
     * language are accepted, and only plain text.
     */
    public function updateInlineText(string $path, string $value): void
    {
        $this->authorize('theme.manage');
        $parts = explode('.', $path);
        $locale = (string) array_pop($parts);
        if ($locale !== $this->locale || ! in_array($locale, ThemeConfig::locales(), true)) {
            return;
        }
        $text = trim(strip_tags($value));
        $field = (string) end($parts);
        // Only section texts may span lines; benefits, the tagline and menu labels are one line.
        if (($parts[0] ?? null) !== 'sections' || ! in_array($field, ['body', 'answer', 'lede', 'text'], true)) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        }
        $text = mb_substr($text, 0, self::INLINE_MAX_LENGTH);

        if (($parts[0] ?? null) === 'menu' && count($parts) === 3 && $parts[2] === 'label' && ctype_digit($parts[1])) {
            $this->updateMenuLabel((int) $parts[1], $locale, $text);

            return;
        }
        if (($parts[0] ?? null) === 'category' && count($parts) === 3 && $parts[2] === 'name' && ctype_digit($parts[1])) {
            $this->updateCategoryName((int) $parts[1], $locale, $text);

            return;
        }

        $target = $this->inlineTarget($parts);
        if ($target !== null) {
            // Saving drops a text equal to the default, so it keeps following the lang files.
            data_set($this, $target.'.'.$locale, $text);
        }
    }

    /**
     * Resolves a preview path (without the language) to the panel property it edits, or null.
     * Theme default items become editable items first, so the typed text has a place to go.
     *
     * @param  list<string>  $parts
     */
    private function inlineTarget(array $parts): ?string
    {
        if ($parts === ['footerTagline']) {
            return 'footerTagline';
        }
        if (($parts[0] ?? null) === 'texts') {
            $key = implode('.', array_slice($parts, 1));

            return EditableTexts::isEditable($key) ? 'texts.'.$key : null;
        }
        if (count($parts) === 3 && $parts[0] === 'uspItems' && ctype_digit($parts[1]) && in_array($parts[2], self::INLINE_USP_KEYS, true)) {
            $index = $this->uspSourceIndex((int) $parts[1]);

            return $index === null ? null : 'uspItems.'.$index.'.'.$parts[2];
        }
        if (($parts[0] ?? null) !== 'sections' || ! ctype_digit($parts[1] ?? '') || ! isset($this->sections[(int) $parts[1]])) {
            return null;
        }
        $index = (int) $parts[1];
        $type = (string) ($this->sections[$index]['type'] ?? '');
        if (count($parts) === 3) {
            return array_key_exists($parts[2], ThemeConfig::SECTION_TEXT_FIELDS[$type] ?? []) ? 'sections.'.$index.'.'.$parts[2] : null;
        }
        $list = $parts[2];
        if (count($parts) !== 5 || ! array_key_exists($list, self::INLINE_LISTS[$type] ?? []) || ! ctype_digit($parts[3])) {
            return null;
        }
        $fields = $type === 'faq' ? ['question', 'answer'] : ['title', 'text'];
        if (! in_array($parts[4], $fields, true)) {
            return null;
        }
        $this->materializeList($index);

        return isset($this->sections[$index][$list][(int) $parts[3]]) ? 'sections.'.$index.'.'.$list.'.'.$parts[3].'.'.$parts[4] : null;
    }

    /**
     * The storefront numbers benefits bar items after cleaning, which drops items that have no
     * text yet; this maps that position back to the panel's own list.
     */
    private function uspSourceIndex(int $shown): ?int
    {
        $config = app(ThemeManager::class)->config();
        $position = 0;
        foreach ($this->uspItems as $index => $item) {
            if (! is_int($item['preset'] ?? null) && $config->normalizeText($item['text'] ?? '', 240) === []) {
                continue;
            }
            if ($position++ === $shown) {
                return $index;
            }
        }

        return null;
    }

    /** A menu label typed in the preview, saved for the edited language with the menu editor's rules. */
    private function updateMenuLabel(int $id, string $locale, string $label): void
    {
        $this->authorize('navigation.manage');
        $item = MenuItem::query()->find($id);
        if ($item === null) {
            return;
        }
        $base = app(StorefrontPreferences::class)->siteLocale();
        // The base label typed into another language means "no translation".
        if ($locale !== $base && $label === $item->label) {
            $label = '';
        }
        try {
            app(ManageMenuItems::class)->relabel($item, $locale, $label, $base);
        } catch (ValidationException) {
            // An empty or too long base label is refused; the preview shows the stored label again.
            $this->dispatch('customizer-preview-refresh');

            return;
        }
        $this->dispatch('customizer-menu-relabeled', id: $item->id);
    }

    /** A category name typed in the preview: catalog data, saved at once for the edited language. */
    private function updateCategoryName(int $id, string $locale, string $name): void
    {
        $this->authorize('categories.update');
        $category = Category::query()->find($id);
        if ($category === null) {
            return;
        }
        $base = app(StorefrontPreferences::class)->siteLocale();
        // The base name typed into another language means "no translation".
        if ($locale !== $base && $name === $category->name) {
            $name = '';
        }
        try {
            app(RenameCategory::class)->handle($category, $locale, $name, $base, 'customizer');
        } catch (ValidationException) {
            $this->dispatch('customizer-preview-refresh');
        }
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

        $flat['homepage.sections'] = $this->storedSections($themes->config());
        $flat['header.usp_items'] = $themes->config()->normalizeUspItems($this->uspItems);
        $flat['footer.tagline'] = $themes->config()->normalizeFooterTagline($this->footerTagline);
        $flat['texts'] = $this->mergedTexts($themes);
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

    /** Drag and drop (or the arrow keys on the handle) in the benefits list. */
    public function moveUspItemTo(int $from, int $to): void
    {
        $this->uspItems = self::moveInList($this->uspItems, $from, $to);
        $this->dispatch('customizer-preview-refresh');
    }

    /** Drag and drop (or the arrow keys on the handle) in the section list. The preview reloads in the new order. */
    public function moveSectionTo(int $from, int $to): void
    {
        $count = count($this->sections);
        if ($from === $to || $from < 0 || $to < 0 || $from >= $count || $to >= $count) {
            return;
        }
        $selected = $this->selectedSection;
        $this->sections = self::moveInList($this->sections, $from, $to);
        // An open section stays open at its new position.
        if ($selected !== null) {
            $this->selectedSection = match (true) {
                $selected === $from => $to,
                $from < $selected && $selected <= $to => $selected - 1,
                $to <= $selected && $selected < $from => $selected + 1,
                default => $selected,
            };
        }
        $this->dispatch('customizer-preview-refresh');
    }

    /** Drag and drop within a section's item list (hero promises, highlights, questions). */
    public function moveListItem(int $sectionIndex, int $from, int $to): void
    {
        $type = (string) ($this->sections[$sectionIndex]['type'] ?? '');
        foreach (array_keys(self::INLINE_LISTS[$type] ?? []) as $list) {
            if (is_array($this->sections[$sectionIndex][$list] ?? null)) {
                $this->sections[$sectionIndex][$list] = self::moveInList($this->sections[$sectionIndex][$list], $from, $to);
            }
        }
        // Texts are masked in the layout fingerprint, so a new order alone would not reload the preview.
        $this->dispatch('customizer-preview-refresh');
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $list
     * @return list<T>
     */
    private static function moveInList(array $list, int $from, int $to): array
    {
        $list = array_values($list);
        if ($from === $to || ! isset($list[$from], $list[$to])) {
            return $list;
        }
        $moved = array_splice($list, $from, 1);
        array_splice($list, $to, 0, $moved);

        return $list;
    }

    public function removeSection(int $index): void
    {
        if (! isset($this->sections[$index])) {
            return;
        }
        array_splice($this->sections, $index, 1);
        $this->selectedSection = null;
    }

    public function addHeroPromise(int $sectionIndex): void
    {
        if (($this->sections[$sectionIndex]['type'] ?? null) !== 'hero') {
            return;
        }
        $this->materializeList($sectionIndex);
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

    /**
     * Turns a section's theme default items (hero promises, highlights, questions) into editable
     * items that point at the defaults; their texts keep following the lang files until changed.
     */
    private function materializeList(int $sectionIndex): void
    {
        $type = (string) ($this->sections[$sectionIndex]['type'] ?? '');
        foreach (self::INLINE_LISTS[$type] ?? [] as $list => $defaults) {
            if (! array_key_exists($list, $this->sections[$sectionIndex])) {
                $this->sections[$sectionIndex][$list] = $this->presetItems($defaults, $type === 'faq' ? ['question', 'answer'] : ['title', 'text']);
            }
        }
    }

    public function addSectionItem(int $sectionIndex): void
    {
        $type = $this->sections[$sectionIndex]['type'] ?? null;
        if (! isset(ThemeConfig::SECTION_ITEM_LIMITS[$type])) {
            return;
        }
        $this->materializeList($sectionIndex);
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
            'previewUrl' => $this->previewUrl(),
            'dirty' => $this->savedFingerprint($themes) !== $this->savedHash,
            'config' => $themes->config($theme),
            'locales' => array_intersect_key((array) config('agovena.locales', []), array_flip(ThemeConfig::locales())),
        ])->layout('layouts.admin', [
            'title' => __('admin.appearance.customize.title'),
        ]);
    }
}
