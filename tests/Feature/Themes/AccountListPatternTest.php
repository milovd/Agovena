<?php

declare(strict_types=1);

/*
 * Account lists share one pattern: an entry card with the record on the left and the amount, date or action in a
 * fixed place on the right. The end column never wraps below the body, otherwise a short amount sits beside the
 * number while a longer one drops under it.
 */

function accountCssRule(string $selector): string
{
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_account.css'));
    preg_match('/(?:^|\n)'.preg_quote($selector, '/').'\s*\{([^}]*)\}/', $css, $match);

    return $match[1] ?? '';
}

test('the entry card keeps its end column on the same side at every width', function (): void {
    $entry = accountCssRule('.store-account-entry');

    expect($entry)->not->toBe('')
        ->and($entry)->not->toContain('flex-wrap: wrap')
        ->and(accountCssRule('.store-account-entry__end'))->toContain('flex-shrink: 0')
        ->and(accountCssRule('.store-account-entry__body'))->not->toContain('flex: 1 1 12rem');
});

test('account list pages use the entry card, not the bare row list', function (string $view): void {
    $source = (string) file_get_contents(base_path("themes/default/views/account/{$view}.blade.php"));

    expect($source)->toContain('theme::account.partials.entry')
        ->and($source)->not->toContain('store-order-items__row');
})->with(['domains', 'services', 'downloads', 'digital-secrets', 'subscriptions', 'event-tickets', 'tickets/index', 'invoices/index']);
