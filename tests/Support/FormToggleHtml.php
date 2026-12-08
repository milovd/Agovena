<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Slices of rendered Admin pages for the form toggle pattern: the page header button toggles the
 * form (it never turns into a second Cancel) and the only Cancel lives in the form footer, the same
 * pattern as Provisioning servers.
 */
final class FormToggleHtml
{
    public static function header(string $html): string
    {
        preg_match('/<header class="admin-page__header.*?<\/header>/s', $html, $match);

        return $match[0] ?? '';
    }

    public static function footer(string $html): string
    {
        preg_match_all('/<footer class="ag-card__footer.*?<\/footer>/s', $html, $matches);

        return implode("\n", $matches[0]);
    }
}
