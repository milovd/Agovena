<?php

declare(strict_types=1);

use App\Agovena\Theme\AccentColours;
use App\Agovena\Theme\AnnouncementBarColours;
use App\Agovena\Theme\ThemeManager;

/**
 * The announcement bar must read at WCAG AA for the shipped colours and for any accent a merchant
 * picks: text 4.5:1 on the bar. The text is white (the bar is deepened when white does not read),
 * dark only on a very light accent. The button is a light tint of the text colour, as on the demo.
 */
function announceCss(): string
{
    return (string) file_get_contents(base_path('themes/default/resources/css/components/store/_shell.css'));
}

/** @return list<string> */
function announceAccents(): array
{
    $accents = [];
    foreach ([0, 40, 80, 120, 160, 200, 255] as $r) {
        foreach ([0, 64, 128, 192, 255] as $g) {
            foreach ([0, 64, 128, 192, 255] as $b) {
                $accents[] = sprintf('#%02x%02x%02x', $r, $g, $b);
            }
        }
    }

    return [...$accents, '#155eef', '#60a5fa', '#fde047', '#3b82f6', '#0ea5e9', '#22c55e', '#ef4444', '#f97316', '#797979', '#777777', '#7e22ce', '#0f766e'];
}

test('bar text reaches WCAG AA for any accent', function () {
    foreach (announceAccents() as $accent) {
        $bar = AnnouncementBarColours::for($accent);

        expect(AnnouncementBarColours::ratio($bar['background'], $bar['text']))
            ->toBeGreaterThanOrEqual(AnnouncementBarColours::MIN_TEXT_RATIO, "text on bar for {$accent}");
    }
});

test('the bar text is white and the bar is deepened when white does not read, except on a very light accent', function () {
    expect(AnnouncementBarColours::for('#155EEF'))->toBe(['background' => '#155eef', 'text' => '#ffffff'])
        // The default dark accent: white on a deeper blue, like the bar of the light mode.
        ->and(AnnouncementBarColours::for('#60a5fa'))->toBe(['background' => '#1676dc', 'text' => '#ffffff'])
        // Yellow would turn olive brown when deepened, so it keeps its colour with dark text.
        ->and(AnnouncementBarColours::for('#FDE047'))->toBe(['background' => '#fde047', 'text' => '#0b1220']);

    $mid = AnnouncementBarColours::for('#797979');
    expect($mid['text'])->toBe('#ffffff')
        ->and($mid['background'])->not->toBe('#797979')
        ->and(AnnouncementBarColours::ratio($mid['background'], $mid['text']))->toBeGreaterThanOrEqual(4.5);

    foreach (announceAccents() as $accent) {
        $bar = AnnouncementBarColours::for($accent);
        if ($bar['text'] !== AnnouncementBarColours::LIGHT_TEXT) {
            expect(AccentColours::isVeryLight($accent))->toBeTrue("dark text only on a very light accent, not {$accent}")
                ->and($bar['background'])->toBe($accent, "a very light accent keeps its colour: {$accent}");
        }
    }
});

test('invalid colours fall back to the default accent', function () {
    expect(AnnouncementBarColours::for('not-a-colour'))->toBe(AnnouncementBarColours::for('#155eef'))
        ->and(AnnouncementBarColours::normalise('#ABC'))->toBe('#aabbcc')
        ->and(AnnouncementBarColours::normalise('red'))->toBeNull();
});

test('every shipped look keeps the bar readable in light and dark', function () {
    $source = (string) file_get_contents(base_path('themes/default/settings.schema.php'));
    preg_match_all("/'(#[0-9A-Fa-f]{6})'/", $source, $m);

    expect($m[1])->not->toBeEmpty();
    foreach (array_unique($m[1]) as $hex) {
        $bar = AnnouncementBarColours::for($hex);
        expect(AnnouncementBarColours::ratio($bar['background'], $bar['text']))->toBeGreaterThanOrEqual(4.5, $hex);
    }
});

test('the stylesheet defaults for the bar pass and the button is a tint of the bar text colour', function () {
    $css = announceCss();

    expect($css)
        ->toContain('--theme-announce-bg: var(--theme-announce-light-bg, #155eef);')
        ->toContain('--theme-announce-text: var(--theme-announce-light-text, #ffffff);')
        ->toContain('--theme-announce-bg: var(--theme-announce-dark-bg, #1676dc);')
        ->toContain('--theme-announce-text: var(--theme-announce-dark-text, #ffffff);')
        ->toContain('background: color-mix(in srgb, var(--theme-announce-text) 18%, transparent);')
        ->toContain('color: var(--theme-announce-text);');

    // Hover deepens the tint, it does not underline the label.
    preg_match('/\.store-usp__cta:hover \{.*?\n\}/s', $css, $hover);
    expect($hover[0])->toContain('28%, transparent')->not->toContain('underline');

    // No hardcoded white or translucent white left in the bar rules.
    preg_match('/\.store-usp \{.*?\n\}/s', $css, $bar);
    preg_match('/\.store-usp__cta \{.*?\n\}/s', $css, $cta);
    expect($bar[0].$cta[0])->not->toContain('#fff;')->not->toContain('#fff ');

    foreach ([['#155eef', '#ffffff'], ['#1676dc', '#ffffff']] as [$bg, $text]) {
        expect(AnnouncementBarColours::ratio($bg, $text))->toBeGreaterThanOrEqual(4.5);
    }
});

test('the storefront prints the bar colours of both colour modes from the merchant accents', function () {
    $config = app(ThemeManager::class)->config();
    $config->set('colors.accent', '#fde047');
    $config->set('colors.dark_accent', '#1e3a8a');

    $this->get('/')
        ->assertOk()
        ->assertSee('--theme-announce-light-bg: #fde047', false)
        ->assertSee('--theme-announce-light-text: #0b1220', false)
        ->assertSee('--theme-announce-dark-bg: #1e3a8a', false)
        ->assertSee('--theme-announce-dark-text: #ffffff', false);
});
