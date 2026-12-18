<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Storefront\StorefrontTexts;

/**
 * Merges Theme schema defaults with persisted overrides (settings group theme.{id}).
 *
 * Storefront copy is localized: a text field holds a map of locale => text. An empty or missing
 * locale falls back to the theme default in the lang files (storefront.theme_defaults and the
 * section default lists), so a fresh store reads well in every language and a merchant only
 * overrides what they want, per language. Older stores may still hold a plain string, which then
 * applies to every language; a string that equals an old built-in default counts as "default".
 */
final class ThemeConfig
{
    /** Icons a homepage highlight may use. The active theme renders each key. */
    public const HIGHLIGHT_ICONS = ['cart', 'download', 'service', 'account', 'delivery', 'support', 'secure', 'returns'];

    /** Icons a hero promise may use. The active theme renders each key. */
    public const HERO_PROMISE_ICONS = ['returns', 'delivery', 'support', 'secure', 'quality', 'time'];

    /** Most items a section shows, per section type. */
    public const SECTION_ITEM_LIMITS = ['highlights' => 4, 'faq' => 12];

    /** Section text fields with their length limits. */
    public const SECTION_TEXT_FIELDS = [
        'hero' => ['eyebrow' => 160, 'title' => 240, 'lede' => 500, 'cta_label' => 120],
        'featured_products' => ['title' => 240, 'lede' => 500],
        'featured_categories' => ['title' => 240, 'lede' => 500],
        'promo_split' => ['title' => 240, 'body' => 5000, 'cta_label' => 120],
        'highlights' => ['title' => 240, 'lede' => 300],
        'faq' => ['title' => 240],
        'rich_text' => ['title' => 240, 'body' => 10000],
    ];

    /** Lang key of each section field default; fields without one stay empty when not set. */
    private const DEFAULT_KEYS = [
        'hero' => ['eyebrow' => 'storefront.theme_defaults.hero.eyebrow', 'title' => 'storefront.theme_defaults.hero.title', 'lede' => 'storefront.theme_defaults.hero.lede', 'cta_label' => 'storefront.theme_defaults.hero.cta_label'],
        'featured_products' => ['title' => 'storefront.theme_defaults.featured_products.title', 'lede' => 'storefront.theme_defaults.featured_products.lede'],
        'featured_categories' => ['title' => 'storefront.theme_defaults.featured_categories.title', 'lede' => 'storefront.theme_defaults.featured_categories.lede'],
        'promo_split' => ['title' => 'storefront.theme_defaults.promo_split.title', 'body' => 'storefront.theme_defaults.promo_split.body', 'cta_label' => 'storefront.theme_defaults.promo_split.cta_label'],
        'highlights' => ['title' => 'storefront.highlights.title', 'lede' => 'storefront.highlights.lede'],
        'faq' => ['title' => 'storefront.faq.title'],
    ];

    /** Lang keys of the default item lists a merchant can start from. */
    private const DEFAULT_ITEM_KEYS = [
        'highlights' => 'storefront.highlights.defaults',
        'faq' => 'storefront.faq.defaults',
        'promises' => 'storefront.hero.default_promises',
        'usp' => 'storefront.theme_defaults.usp',
    ];

    /** Text that older versions stored as built-in defaults; it now follows the visitor language. */
    private const LEGACY_DEFAULTS = [
        'Self-hosted commerce', 'Products, downloads and services in one store',
        'Order physical goods, digital products and services together, with one checkout.', 'Shop the catalog',
        'Shop by category', 'Pick a category to start browsing.', 'Featured products', 'Popular picks from the catalog.',
        'Built for every kind of shop', 'Physical goods, downloads and services, side by side in one checkout.', 'Browse catalog',
        'Quality products, clear pricing, and a simple shopping experience.',
        'Products, downloads and services. All in one store.', 'Producten, downloads en diensten. Alles in één winkel.',
        'The open store for everything you sell.', 'De open winkel voor alles wat je verkoopt.',
        'Open source commerce for everything you sell.', 'Open source commerce voor alles wat je verkoopt.',
    ];

    /** Benefits bar items older versions stored as text (text, short, emphasis), by default item. */
    private const LEGACY_USP = [
        0 => ['Free shipping from €25', 'Free shipping', 'Free'],
        1 => ['Easy returns within 30 days', 'Easy returns', 'Easy'],
        2 => ['Shop now', 'Shop', ''],
    ];

    /** Admin "new section" placeholders of older versions, in every shipped language. */
    private const LEGACY_ADMIN_DEFAULT_KEYS = [
        'admin.appearance.defaults.hero_eyebrow', 'admin.appearance.defaults.hero_title', 'admin.appearance.defaults.hero_cta_label',
        'admin.appearance.defaults.featured_products_title', 'admin.appearance.defaults.featured_categories_title',
        'admin.appearance.defaults.promo_title', 'admin.appearance.defaults.promo_cta_label',
    ];

    /** @var list<string>|null */
    private ?array $legacyTexts = null;

    public function __construct(
        private readonly Theme $theme,
        private readonly ThemeSettingsSchema $schema,
        private readonly SettingsRepository $settings,
        /** @var array<string, mixed> Unsaved draft values that win over stored ones (customizer preview). */
        private readonly array $overrides = [],
    ) {}

    public function theme(): Theme
    {
        return $this->theme;
    }

    public function schema(): ThemeSettingsSchema
    {
        return $this->schema;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->overrides)) {
            return $this->overrides[$key];
        }

        $stored = $this->settings->get($this->theme->settingsGroup(), $key, null);
        if ($stored !== null) {
            return $stored;
        }

        $field = $this->schema->field($key);
        if ($field !== null) {
            return $field->default;
        }

        return $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $values = $this->schema->defaults();
        $stored = $this->settings->allInGroup($this->theme->settingsGroup());

        foreach ($stored as $key => $value) {
            $values[$key] = $value;
        }

        foreach ($this->overrides as $key => $value) {
            $values[$key] = $value;
        }

        return $values;
    }

    public function set(string $key, mixed $value): void
    {
        $this->settings->set($this->theme->settingsGroup(), $key, $value);
        app(StorefrontTexts::class)->forget();
    }

    /** @param array<string, mixed> $values */
    public function setMany(array $values): void
    {
        $this->settings->setMany($this->theme->settingsGroup(), $values);
        app(StorefrontTexts::class)->forget();
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);

        return is_string($value) ? $value : $default;
    }

    /** @return list<string> */
    public static function locales(): array
    {
        $locales = array_keys((array) config('agovena.locales', ['en' => 'English']));

        return $locales === [] ? ['en'] : array_map('strval', $locales);
    }

    // ---------------------------------------------------------------- localized text

    /**
     * Cleans a stored text value into a locale => text map. A plain string applies to every
     * language unless it is an old built-in default, which now follows the lang files.
     * With $default, a text equal to the current default of its language is dropped: untouched
     * copy is never stored, so a changed lang file shows at once.
     *
     * @param  (\Closure(string): string)|null  $default
     * @return array<string, string>
     */
    public function normalizeText(mixed $value, int $limit, ?\Closure $default = null): array
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            $text = $this->cleanText($value, $limit);
            if ($text === '' || $this->isLegacyDefault($text)) {
                return [];
            }
            $value = array_fill_keys(self::locales(), $text);
        }

        $out = [];
        foreach (is_array($value) ? $value : [] as $locale => $text) {
            if (! is_string($locale) || ! in_array($locale, self::locales(), true) || ! (is_string($text) || is_int($text) || is_float($text))) {
                continue;
            }
            $clean = $this->cleanText($text, $limit);
            if ($clean !== '' && ($default === null || $clean !== $default($locale))) {
                $out[$locale] = $clean;
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    public function normalizeFooterTagline(mixed $value): array
    {
        return $this->normalizeText($value, 240, static fn (string $locale): string => (string) trans('storefront.theme_defaults.footer_tagline', [], $locale));
    }

    /** The text for one language: the merchant's own text, else the given fallback. */
    public function resolveText(mixed $value, string $fallback = '', ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if (is_string($value)) {
            $text = $this->cleanText($value, 10000);

            return $text !== '' && ! $this->isLegacyDefault($text) ? $text : $fallback;
        }
        if (is_array($value) && is_string($value[$locale] ?? null) && trim($value[$locale]) !== '') {
            return (string) $value[$locale];
        }

        return $fallback;
    }

    /** Theme default copy for a section field in one language; empty when the field has none. */
    public function defaultText(string $type, string $field, ?string $locale = null): string
    {
        // The hero leads with the store name until the merchant writes their own title.
        if ($type === 'hero' && $field === 'title') {
            $name = trim(app(StorefrontBrand::class)->siteName());
            if ($name !== '') {
                return $name;
            }
        }
        $key = self::DEFAULT_KEYS[$type][$field] ?? null;
        if ($key === null) {
            return '';
        }
        $text = trans($key, [], $locale ?? app()->getLocale());

        return is_string($text) && $text !== $key ? $text : '';
    }

    /**
     * The theme default items for highlights, faq, hero promises or the benefits bar.
     *
     * @return list<array<string, mixed>>
     */
    public function defaultItems(string $list, ?string $locale = null): array
    {
        $key = self::DEFAULT_ITEM_KEYS[$list] ?? null;
        $items = $key === null ? [] : trans($key, [], $locale ?? app()->getLocale());

        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    public function footerTagline(): string
    {
        return $this->resolveText($this->get('footer.tagline', ''), (string) trans('storefront.theme_defaults.footer_tagline'));
    }

    // ---------------------------------------------------------------- homepage sections

    /**
     * Homepage sections for rendering: every text resolved for the current language.
     *
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        $sections = $this->get('homepage.sections', []);

        return is_array($sections) ? $this->localizeSections($this->normalizeSections($sections)) : [];
    }

    /**
     * @param  list<array<string, mixed>>  $sections  Normalized sections.
     * @return list<array<string, mixed>>
     */
    public function localizeSections(array $sections, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];
        foreach ($sections as $section) {
            $type = (string) $section['type'];
            foreach (self::SECTION_TEXT_FIELDS[$type] ?? [] as $field => $limit) {
                $section[$field] = $this->resolveText($section[$field] ?? [], $this->defaultText($type, $field, $locale), $locale);
            }
            if ($type === 'hero' && array_key_exists('promises', $section)) {
                $section['promises'] = $this->localizeItems($section['promises'], 'promises', ['title', 'text'], $locale);
            }
            if (in_array($type, ['highlights', 'faq'], true) && array_key_exists('items', $section)) {
                $fields = $type === 'faq' ? ['question', 'answer'] : ['title', 'text'];
                $section['items'] = $this->localizeItems($section['items'], $type, $fields, $locale);
            }
            $out[] = $section;
        }

        return $out;
    }

    /**
     * Cleans stored sections. Types the theme no longer ships (such as the old trust strip) are
     * dropped, so an older store keeps rendering.
     *
     * @param  array<mixed>  $sections
     * @return list<array<string, mixed>>
     */
    public function normalizeSections(array $sections): array
    {
        $out = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $type = (string) ($section['type'] ?? '');
            if (! array_key_exists($type, self::SECTION_TEXT_FIELDS)) {
                continue;
            }

            $item = ['type' => $type];
            foreach (self::SECTION_TEXT_FIELDS[$type] as $field => $limit) {
                $item[$field] = $this->normalizeText($section[$field] ?? '', $limit, fn (string $locale): string => $this->defaultText($type, $field, $locale));
            }

            if (in_array($type, ['hero', 'promo_split'], true)) {
                $item['cta_href'] = $this->safeHref($section['cta_href'] ?? '');
            }
            if (in_array($type, ['promo_split', 'highlights'], true)) {
                $item['image'] = $this->safeMediaPath($section['image'] ?? '');
            }
            if ($type === 'featured_products') {
                $item['limit'] = max(1, min(24, (int) ($section['limit'] ?? 8)));
            }
            // Absent lists fall back to the theme defaults; an explicit list (even empty) is kept.
            if ($type === 'hero' && array_key_exists('promises', $section)) {
                $item['promises'] = $this->normalizeHeroPromises($section['promises']);
            }
            if (in_array($type, ['highlights', 'faq'], true) && array_key_exists('items', $section)) {
                $item['items'] = $this->normalizeSectionItems($type, $section['items']);
            }

            $out[] = $item;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function normalizeHeroPromises(mixed $promises): array
    {
        return $this->normalizeItems($promises, ['title' => 60, 'text' => 80], self::HERO_PROMISE_ICONS, 3, 'promises');
    }

    /** @return list<array<string, mixed>> */
    private function normalizeSectionItems(string $type, mixed $items): array
    {
        return $type === 'faq'
            ? $this->normalizeItems($items, ['question' => 200, 'answer' => 1500], null, self::SECTION_ITEM_LIMITS['faq'], 'faq')
            : $this->normalizeItems($items, ['title' => 60, 'text' => 140], self::HIGHLIGHT_ICONS, self::SECTION_ITEM_LIMITS['highlights'], 'highlights');
    }

    /**
     * Cleans a list of items. An item may point at a theme default (preset) and then only keeps
     * the languages the merchant changed; an item without preset needs its own first text.
     *
     * @param  non-empty-array<string, int>  $fields
     * @param  list<string>|null  $icons
     * @return list<array<string, mixed>>
     */
    private function normalizeItems(mixed $items, array $fields, ?array $icons, int $limit, ?string $defaults = null): array
    {
        $presetCount = $defaults === null ? 0 : count($this->defaultItems($defaults, 'en'));
        $out = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $clean = [];
            $preset = filter_var($item['preset'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $presetIndex = $preset !== false && $preset < $presetCount ? $preset : null;
            if ($presetIndex !== null) {
                $clean['preset'] = $presetIndex;
            }
            foreach ($fields as $field => $max) {
                $default = $presetIndex !== null ? fn (string $locale): string => (string) ($this->defaultItems((string) $defaults, $locale)[$presetIndex][$field] ?? '') : null;
                $clean[$field] = $this->normalizeText($item[$field] ?? '', $max, $default);
            }
            $first = array_key_first($fields);
            if ($presetIndex === null && $clean[$first] === []) {
                continue;
            }
            if ($icons !== null) {
                $icon = (string) ($item['icon'] ?? '');
                $presetIcon = $presetIndex !== null ? (string) ($this->defaultItems((string) $defaults, 'en')[$presetIndex]['icon'] ?? '') : '';
                $clean = ['icon' => in_array($icon, $icons, true) ? $icon : (in_array($presetIcon, $icons, true) ? $presetIcon : $icons[0])] + $clean;
            }
            $out[] = $clean;
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $fields
     * @return array<int, array<string, mixed>> Keyed by stored position.
     */
    private function localizeItems(array $items, string $defaults, array $fields, string $locale): array
    {
        $presets = $this->defaultItems($defaults, $locale);
        $out = [];
        foreach ($items as $index => $item) {
            $preset = isset($item['preset']) ? ($presets[$item['preset']] ?? []) : [];
            foreach ($fields as $field) {
                $item[$field] = $this->resolveText($item[$field] ?? [], (string) ($preset[$field] ?? ''), $locale);
            }
            // Items without text in this language are skipped; keys stay the stored positions, so preview edits find their item.
            if (($item[$fields[0]] ?? '') !== '') {
                $out[$index] = $item;
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- benefits bar

    /**
     * Benefits bar items for rendering, resolved for the current language.
     *
     * @return list<array{text: string, short: string, emphasis: string, href: string, highlight: bool, index?: int}>
     */
    public function uspItems(): array
    {
        $items = $this->get('header.usp_items', null);
        if (! is_array($items) || $items === []) {
            $legacy = $this->string('header.announcement_text', '');
            if ($legacy !== '') {
                return [[
                    'text' => $this->cleanText($legacy, 240),
                    'short' => '',
                    'emphasis' => '',
                    'href' => $this->safeHref($this->string('header.announcement_link', '')),
                    'highlight' => false,
                ]];
            }
            if (! is_array($items)) {
                $items = $this->defaultUspItems();
            }
        }

        $presets = $this->defaultItems('usp');
        $out = [];
        foreach ($this->normalizeUspItems($items) as $index => $item) {
            $preset = isset($item['preset']) ? ($presets[$item['preset']] ?? []) : [];
            $text = $this->resolveText($item['text'], (string) ($preset['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $out[] = [
                'text' => $text,
                'short' => $this->resolveText($item['short'], (string) ($preset['short'] ?? '')),
                'emphasis' => $this->resolveText($item['emphasis'], (string) ($preset['emphasis'] ?? '')),
                'href' => $item['href'],
                'highlight' => $item['highlight'],
                'index' => $index,
            ];
        }

        return $out;
    }

    /**
     * The benefits bar a fresh store starts with: every text comes from the lang files.
     *
     * @return list<array<string, mixed>>
     */
    public function defaultUspItems(): array
    {
        $out = [];
        foreach ($this->defaultItems('usp', 'en') as $index => $item) {
            $out[] = [
                'preset' => $index,
                'text' => [],
                'short' => [],
                'emphasis' => [],
                'href' => $this->safeHref($item['href'] ?? ''),
                'highlight' => filter_var($item['highlight'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $out;
    }

    /**
     * Cleans benefits bar items for storage and editing.
     *
     * @param  array<mixed>  $items
     * @return list<array<string, mixed>>
     */
    public function normalizeUspItems(array $items): array
    {
        $presetCount = count($this->defaultItems('usp', 'en'));
        $out = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $item = $this->upgradeLegacyUspItem($item);
            $clean = [];
            $preset = filter_var($item['preset'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($preset !== false && $preset < $presetCount) {
                $clean['preset'] = $preset;
            }
            $default = static fn (string $field): ?\Closure => null;
            if (isset($clean['preset'])) {
                $preset = $clean['preset'];
                $default = fn (string $field): \Closure => fn (string $locale): string => (string) ($this->defaultItems('usp', $locale)[$preset][$field] ?? '');
            }
            $clean += [
                'text' => $this->normalizeText($item['text'] ?? '', 240, $default('text')),
                'short' => $this->normalizeText($item['short'] ?? '', 120, $default('short')),
                'emphasis' => $this->normalizeText($item['emphasis'] ?? '', 120, $default('emphasis')),
                'href' => $this->safeHref($item['href'] ?? ''),
                'highlight' => filter_var($item['highlight'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
            if (! isset($clean['preset']) && $clean['text'] === []) {
                continue;
            }
            $out[] = $clean;
        }

        return array_slice($out, 0, 8);
    }

    /**
     * An old benefits bar item with the built-in English text becomes a theme default again,
     * so it follows the visitor language. Texts the merchant changed are kept.
     *
     * @param  array<mixed>  $item
     * @return array<mixed>
     */
    private function upgradeLegacyUspItem(array $item): array
    {
        if (isset($item['preset']) || ! is_string($item['text'] ?? null)) {
            return $item;
        }
        foreach (self::LEGACY_USP as $preset => [$text, $short, $emphasis]) {
            if (trim($item['text']) !== $text) {
                continue;
            }
            $item['preset'] = $preset;
            $item['text'] = '';
            foreach (['short' => $short, 'emphasis' => $emphasis] as $field => $legacy) {
                if (! is_string($item[$field] ?? null) || trim($item[$field]) === $legacy) {
                    $item[$field] = '';
                }
            }

            return $item;
        }

        return $item;
    }

    /**
     * A benefit text as HTML with its bold part: the first place the bold words appear in the
     * text (any case), or in front of the text when they do not appear in it.
     */
    public static function emphasizeHtml(string $text, string $emphasis): string
    {
        $position = $emphasis !== '' ? mb_stripos($text, $emphasis) : false;
        if ($position === false) {
            return $emphasis !== '' ? '<strong>'.e($emphasis).'</strong> '.e($text) : e($text);
        }
        $length = mb_strlen($emphasis);

        return e(mb_substr($text, 0, $position)).'<strong>'.e(mb_substr($text, $position, $length)).'</strong>'.e(mb_substr($text, $position + $length));
    }

    // ---------------------------------------------------------------- admin colours

    /**
     * Colour fields the merchant changed from the theme default, for the Admin chrome.
     *
     * Keys are "colors.<name>" and "colors.dark_<name>" in the schema; the result is grouped per mode
     * with the mode prefix stripped, so "colors.dark_accent" becomes dark => accent. When the accent
     * changed, "accent_foreground" is added as the readable text colour on it.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function customizedColors(): array
    {
        $out = ['light' => [], 'dark' => []];
        foreach ($this->schema->fields as $field) {
            if ($field->type !== 'color' || ! str_starts_with($field->key, 'colors.')) {
                continue;
            }
            $value = $this->get($field->key);
            if (! ThemeSettingsSchema::isHexColor($value) || ! is_string($field->default)
                || strtolower($value) === strtolower($field->default)) {
                continue;
            }
            $name = substr($field->key, strlen('colors.'));
            $mode = str_starts_with($name, 'dark_') ? 'dark' : 'light';
            $out[$mode][$mode === 'dark' ? substr($name, 5) : $name] = strtolower($value);
        }
        foreach ($out as $mode => $colors) {
            if (isset($colors['accent'])) {
                $out[$mode]['accent_foreground'] = self::readableOn($colors['accent']);
            }
        }

        return $out;
    }

    /**
     * The customized colours as the CSS custom properties a theme's Admin tokens read, e.g.
     * "--theme-custom-dark-accent-foreground" => "#0b1220". The Admin layout prints them and the
     * customizer sends them to the browser after a save, so both use this one mapping.
     *
     * @return array<string, string>
     */
    public function customizedColorVariables(): array
    {
        $variables = [];
        foreach ($this->customizedColors() as $mode => $colors) {
            foreach ($colors as $name => $color) {
                $variables['--theme-custom-'.$mode.'-'.str_replace('_', '-', $name)] = $color;
            }
        }

        return $variables;
    }

    /** White or near-black text, whichever reads on the given colour (WCAG relative luminance). */
    public static function readableOn(string $hex): string
    {
        $channel = static function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel(substr($hex, 1, 2)) + 0.7152 * $channel(substr($hex, 3, 2)) + 0.0722 * $channel(substr($hex, 5, 2));

        return $luminance > 0.42 ? '#0b1220' : '#ffffff';
    }

    // ---------------------------------------------------------------- helpers

    private function isLegacyDefault(string $text): bool
    {
        if ($this->legacyTexts === null) {
            $texts = self::LEGACY_DEFAULTS;
            foreach (self::locales() as $locale) {
                foreach (self::LEGACY_ADMIN_DEFAULT_KEYS as $key) {
                    $translated = trans($key, [], $locale);
                    if (is_string($translated) && $translated !== $key) {
                        $texts[] = $translated;
                    }
                }
            }
            $this->legacyTexts = $texts;
        }

        return in_array($text, $this->legacyTexts, true);
    }

    private function cleanText(mixed $value, int $limit): string
    {
        $text = trim(strip_tags((string) $value));

        return mb_substr($text, 0, $limit);
    }

    private function safeHref(mixed $value): string
    {
        $href = trim((string) $value);
        if ($href === '') {
            return '';
        }
        if (preg_match('/\A#[a-zA-Z0-9_-]{1,80}\z/', $href)) {
            return $href;
        }
        if (str_starts_with($href, '/') && ! str_starts_with($href, '//') && ! str_contains($href, "\r") && ! str_contains($href, "\n")) {
            return $href;
        }
        $parts = parse_url($href);
        if (($parts['scheme'] ?? '') === 'https' && is_string($parts['host'] ?? null) && $parts['host'] !== '') {
            return $href;
        }

        return '';
    }

    /** A relative path on the public disk (no traversal, no URL), or '' when the value is not one. */
    public function mediaPath(mixed $value): string
    {
        return $this->safeMediaPath($value);
    }

    private function safeMediaPath(mixed $value): string
    {
        $path = trim((string) $value);
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\') || ! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._\/-]{0,255}\z/', $path)) {
            return '';
        }

        return $path;
    }
}
