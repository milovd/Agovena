<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use App\Models\Menu;
use App\Models\MenuItem;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Texts are typed straight into the customizer preview. Theme texts go into the draft for the
 * edited language, like the panel fields; menu labels are saved for that language at once.
 */

function inlineSectionIndex(object $editor, string $type): int
{
    foreach ($editor->get('sections') as $index => $section) {
        if (($section['type'] ?? null) === $type) {
            return $index;
        }
    }
    throw new RuntimeException("The default homepage has no {$type} section.");
}

test('a section text typed in the preview goes into the draft as plain text for the edited language', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class);
    $hero = inlineSectionIndex($editor, 'hero');

    $editor->call('updateInlineText', "sections.{$hero}.title.en", "Hello <b>tea</b>\n lovers")
        ->assertSet("sections.{$hero}.title.en", 'Hello tea lovers')
        ->call('updateInlineText', "sections.{$hero}.lede.en", "Line one\nLine two")
        ->assertSet("sections.{$hero}.lede.en", "Line one\nLine two")
        ->assertNotDispatched('customizer-preview-refresh');

    $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->assertOk()->assertSeeText('Hello tea lovers');
    $this->actingAs($staff)->get('/')->assertOk()->assertDontSeeText('Hello tea lovers');
});

test('typing the shown default back keeps the text following the theme default', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $faq = inlineSectionIndex($editor, 'faq');
    $defaultQuestion = __('storefront.faq.defaults')[0]['question'];
    $defaultTitle = app(ThemeManager::class)->config()->defaultText('faq', 'title', 'en');

    // The field keeps showing the typed text; saving stores nothing for a text equal to its default.
    $editor->call('updateInlineText', "sections.{$faq}.title.en", 'Questions?!')
        ->call('updateInlineText', "sections.{$faq}.title.en", $defaultTitle)
        ->assertSet("sections.{$faq}.title.en", $defaultTitle)
        ->call('updateInlineText', "sections.{$faq}.items.0.question.en", $defaultQuestion)
        ->call('updateInlineText', 'footerTagline.en', __('storefront.theme_defaults.footer_tagline'))
        ->call('save');

    $config = app(ThemeManager::class)->config();
    $stored = $config->get('homepage.sections');
    expect($stored[$faq]['title'])->toBe([])
        // An item list equal to the theme defaults is not stored at all.
        ->and($stored[$faq])->not->toHaveKey('items')
        ->and($config->get('footer.tagline'))->toBe([]);
});

test('paths in another language, unknown paths and fields a section does not have are ignored', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $hero = inlineSectionIndex($editor, 'hero');
    $before = $editor->get('sections');

    $editor->call('updateInlineText', "sections.{$hero}.title.nl", 'Andere taal')
        ->call('updateInlineText', "sections.{$hero}.image.en", 'evil.png')
        ->call('updateInlineText', 'sections.99.title.en', 'Nope')
        ->call('updateInlineText', 'values.colors.accent.en', '#000000')
        ->call('updateInlineText', 'previewToken.en', 'x')
        ->assertSet('sections', $before);
});

test('typing a theme default item makes the list editable without reloading the preview', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $faq = inlineSectionIndex($editor, 'faq');
    $sections = $editor->get('sections');
    unset($sections[$faq]['items']);
    $editor->set('sections', $sections);
    $layout = $editor->get('layoutHash');

    $editor->call('updateInlineText', "sections.{$faq}.items.1.question.en", 'Do you ship abroad?')
        ->assertSet("sections.{$faq}.items.1.question.en", 'Do you ship abroad?')
        ->assertSet("sections.{$faq}.items.1.preset", 1)
        ->assertSet("sections.{$faq}.items.0.preset", 0)
        ->assertNotDispatched('customizer-preview-refresh');

    expect($editor->get('layoutHash'))->toBe($layout);
});

test('benefits bar texts and the footer tagline are typed in place too', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    expect($editor->get('uspItems'))->not->toBeEmpty();
    // A new item without text is not shown yet, so the storefront numbering skips it.
    $editor->set('uspItems', array_merge([['text' => [], 'short' => [], 'emphasis' => [], 'href' => '', 'highlight' => false]], $editor->get('uspItems')));

    $editor->call('updateInlineText', 'uspItems.0.text.en', "Free\nreturns")
        ->assertSet('uspItems.1.text.en', 'Free returns')
        ->assertSet('uspItems.0.text', [])
        ->call('updateInlineText', 'footerTagline.en', 'Tea since 1890')
        ->assertSet('footerTagline.en', 'Tea since 1890');
});

test('a menu label typed in the preview is saved for the edited language with the menu rules', function (): void {
    $staff = $this->createStaff();
    app(SettingsRepository::class)->set('general', 'locale', 'en');
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Shop', 'type' => 'url', 'url' => '/shop', 'sort' => 1]);

    $editor = Livewire::actingAs($staff)->test(Customize::class)
        ->call('updateInlineText', "menu.{$item->id}.label.en", "All\nproducts")
        ->assertDispatched('customizer-menu-relabeled', id: $item->id);
    expect($item->refresh()->label)->toBe('All products');

    $editor->call('switchLocale', 'nl')
        ->call('updateInlineText', "menu.{$item->id}.label.nl", 'Alle producten');
    expect($item->refresh()->label)->toBe('All products')
        ->and($item->translatedLabel('nl'))->toBe('Alle producten');

    // An empty translation falls back to the base label; an empty base label or a too long one is refused.
    $editor->call('updateInlineText', "menu.{$item->id}.label.nl", '');
    expect($item->refresh()->translation('nl'))->toBeNull();

    $editor->call('switchLocale', 'en')
        ->call('updateInlineText', "menu.{$item->id}.label.en", '   ')
        ->assertDispatched('customizer-preview-refresh')
        ->call('updateInlineText', "menu.{$item->id}.label.en", str_repeat('a', MenuItem::LABEL_MAX_LENGTH + 1));
    expect($item->refresh()->label)->toBe('All products');
});

test('staff without menu rights cannot rename menu items from the preview', function (): void {
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Shop', 'type' => 'url', 'url' => '/shop', 'sort' => 1]);

    Livewire::actingAs($this->createStaff([], ['theme.view', 'theme.manage']))->test(Customize::class)
        ->call('updateInlineText', "menu.{$item->id}.label.en", 'Hijacked')
        ->assertForbidden();

    expect($item->refresh()->label)->toBe('Shop');
});

test('the preview marks every merchant text as editable, the live store marks none', function (): void {
    $staff = $this->createStaff();
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Journal', 'type' => 'url', 'url' => '/journal', 'sort' => 1]);
    $footer = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    $footerItem = MenuItem::query()->create(['menu_id' => $footer->id, 'label' => 'Wholesale', 'type' => 'url', 'url' => '/wholesale', 'sort' => 1]);
    $editor = Livewire::actingAs($staff)->test(Customize::class);
    $faq = inlineSectionIndex($editor, 'faq');

    $preview = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->assertOk()->getContent();

    expect($preview)->toContain('data-ag-edit="menu.'.$item->id.'.label.en"')
        ->toContain('data-ag-edit="menu.'.$footerItem->id.'.label.en"')
        ->toContain('data-ag-edit="uspItems.0.text.en"')
        ->toContain('data-ag-edit="footerTagline.en"')
        ->toContain('data-ag-edit="sections.'.$faq.'.items.0.question.en"')
        ->toContain('data-ag-max="'.MenuItem::LABEL_MAX_LENGTH.'"');

    $live = $this->actingAs($staff)->get('/')->assertOk()->getContent();
    expect($live)->not->toContain('data-ag-edit=')->not->toContain('data-ag-max=');
});

test('the panel shows one field per text directly, with no disclosure anywhere', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $hero = inlineSectionIndex($editor, 'hero');
    $html = $editor->call('selectSection', $hero)->html();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($dom);
    $detail = '//article[@aria-labelledby="section-'.$hero.'-heading"]';

    expect($xpath->query('//details')->length)->toBe(0)
        ->and($xpath->query('//*[@data-preview="sections.'.$hero.'.title.en"]')->length)->toBe(1)
        ->and($xpath->query($detail.'//*[@data-preview="sections.'.$hero.'.promises.0.title.en"]')->length)->toBe(1)
        ->and($xpath->query($detail.'//*[@data-preview="texts.storefront.hero.orders.en"]')->length)->toBe(1)
        ->and($xpath->query($detail.'//input[@id="section-'.$hero.'-cta-href"]')->length)->toBe(1)
        ->and($html)->not->toContain(__('admin.appearance.customize.sections.lede').'</label>'.'x');

    foreach (['header', 'storefront'] as $tab) {
        $tabHtml = $editor->set('tab', $tab)->html();
        expect($tabHtml)->not->toContain('<details')
            ->not->toContain('Edit texts here');
    }
    $header = $editor->set('tab', 'header')->html();
    expect(substr_count($header, 'data-preview="uspItems.0.text.en"'))->toBe(1)
        ->and(app(ThemeManager::class)->config()->get('texts'))->toBeNull();
});
