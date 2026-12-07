<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use App\Agovena\Storefront\StorefrontTexts;
use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Unsaved customizer drafts, keyed per editor and per editing session.
 *
 * A draft only becomes visible on a storefront request that carries the matching token for the
 * signed-in editor who owns it, so the live store and other users keep seeing saved settings.
 */
final class ThemePreview
{
    public const QUERY_KEY = 'theme_preview';

    private const TTL_SECONDS = 7200;

    /** @var array{theme: string, values: array<string, mixed>, locale: ?string}|null */
    private ?array $active = null;

    public function __construct(private readonly Cache $cache) {}

    public static function newToken(): string
    {
        return Str::random(40);
    }

    public static function isValidToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/\A[A-Za-z0-9]{40}\z/', $token) === 1;
    }

    /**
     * @param  array<string, mixed>  $values  Flat, normalized theme settings.
     * @param  string|null  $locale  The language the editor is writing in; the preview renders in it.
     */
    public function store(int $userId, string $token, string $themeId, array $values, ?string $locale = null): void
    {
        if (! self::isValidToken($token)) {
            return;
        }

        $this->cache->put($this->key($userId, $token), ['theme' => $themeId, 'values' => $values, 'locale' => $locale], self::TTL_SECONDS);
    }

    /** @return array{theme: string, values: array<string, mixed>, locale: ?string}|null */
    public function load(int $userId, string $token): ?array
    {
        if (! self::isValidToken($token)) {
            return null;
        }

        $draft = $this->cache->get($this->key($userId, $token));

        return is_array($draft) && is_string($draft['theme'] ?? null) && is_array($draft['values'] ?? null)
            ? ['theme' => $draft['theme'], 'values' => $draft['values'], 'locale' => is_string($draft['locale'] ?? null) ? $draft['locale'] : null]
            : null;
    }

    /** @param array{theme: string, values: array<string, mixed>, locale: ?string} $draft */
    public function activate(array $draft): void
    {
        $this->active = $draft;
        app(StorefrontTexts::class)->forget();
    }

    public function deactivate(): void
    {
        $this->active = null;
        app(StorefrontTexts::class)->forget();
    }

    public function isActive(): bool
    {
        return $this->active !== null;
    }

    /** @return array<string, mixed>|null */
    public function overridesFor(string $themeId): ?array
    {
        return $this->active !== null && $this->active['theme'] === $themeId ? $this->active['values'] : null;
    }

    /** The attribute a theme puts on text the editor may change in place. Empty outside the preview. */
    public function editAttribute(mixed $sectionIndex, string $field): string
    {
        if ($this->active === null || ! is_int($sectionIndex) || preg_match('/\A[a-z_]+(\.\d+\.[a-z_]+)?\z/', $field) !== 1) {
            return '';
        }

        // The path ends with the language, so typing in the preview edits that language only.
        return ' data-ag-edit="sections.'.$sectionIndex.'.'.$field.'.'.app()->getLocale().'"';
    }

    /**
     * The same attribute for theme text outside the homepage sections: the benefits bar
     * (uspItems.0.text) and the footer tagline (footerTagline). The edited language is appended.
     */
    public function textAttribute(string $path, int $maxLength): string
    {
        if ($this->active === null || preg_match('/\A(footerTagline|uspItems\.\d+\.(text|short))\z/', $path) !== 1) {
            return '';
        }

        return ' data-ag-edit="'.$path.'.'.app()->getLocale().'" data-ag-max="'.$maxLength.'"';
    }

    /** A store menu label typed in the preview; saved for the edited language by the customizer. */
    public function menuAttribute(mixed $menuItemId): string
    {
        if ($this->active === null || ! is_int($menuItemId) || $menuItemId < 1) {
            return '';
        }

        return ' data-ag-edit="menu.'.$menuItemId.'.label.'.app()->getLocale().'" data-ag-max="'.MenuItem::LABEL_MAX_LENGTH.'"';
    }

    /**
     * A fixed storefront text (lang key) the customizer edits, e.g. "Browse categories". Values filled
     * into the text (a count, a category name) are listed, so the preview can type around them.
     *
     * @param  array<string, string|int>  $replace
     */
    public function keyAttribute(string $key, array $replace = []): string
    {
        if ($this->active === null || ! EditableTexts::isEditable($key)) {
            return '';
        }
        $attribute = ' data-ag-edit="texts.'.$key.'.'.app()->getLocale().'" data-ag-max="'.EditableTexts::MAX_LENGTH.'"';
        if ($replace !== []) {
            $attribute .= ' data-ag-vars="'.e((string) json_encode(array_map('strval', $replace))).'"';
        }

        return $attribute;
    }

    /** An input placeholder from an editable lang key; the preview updates it while the panel field is typed in. */
    public function placeholderAttribute(string $key): string
    {
        if ($this->active === null || ! EditableTexts::isEditable($key)) {
            return '';
        }

        return ' data-ag-placeholder="texts.'.$key.'.'.app()->getLocale().'"';
    }

    /** A category name typed in the preview; saved as catalog data for the edited language. */
    public function categoryAttribute(mixed $categoryId): string
    {
        if ($this->active === null || ! is_int($categoryId) || $categoryId < 1) {
            return '';
        }

        return ' data-ag-edit="category.'.$categoryId.'.name.'.app()->getLocale().'" data-ag-max="'.Category::NAME_MAX_LENGTH.'"';
    }

    private function key(int $userId, string $token): string
    {
        return 'theme-preview:'.$userId.':'.hash('sha256', $token);
    }
}
