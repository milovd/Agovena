<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\EditableTexts;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Content\MenuEditor;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Customizer second pass: every homepage, header and footer text is editable, fields show the
 * real text, only changes are stored, category names translate in place and menus reorder.
 */

beforeEach(function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
});

function previewHtml(object $editor, object $test): string
{
    $html = $test->get('/?theme_preview='.$editor->get('previewToken'))->assertOk()->getContent();
    app(ThemePreview::class)->deactivate();

    return $html;
}

test('fixed homepage, header and footer texts are prefilled, editable in place and stored only when changed', function (): void {
    Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)
        ->assertSet('texts.storefront.hero.orders.en', 'Your orders')
        ->assertSet('texts.storefront.hero.orders.nl', __('storefront.hero.orders', [], 'nl'))
        ->assertSet('texts.storefront.footer.rights.en', __('storefront.footer.rights'));

    $html = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->getContent();
    foreach (['storefront.nav.browse_categories', 'storefront.hero.account_heading', 'storefront.hero.orders', 'storefront.hero.browse_catalog', 'storefront.nav.all_categories', 'storefront.footer.rights', 'storefront.footer.legal'] as $key) {
        expect($html)->toContain('data-ag-edit="texts.'.$key.'.en"');
    }
    expect($html)->toContain('data-ag-placeholder="texts.storefront.search.placeholder.en"');
    // The test reuses one app; leave the preview request's draft behind before reading saved settings.
    app(ThemePreview::class)->deactivate();

    $editor->call('updateInlineText', 'texts.storefront.hero.orders.en', '<b>My</b> purchases')
        ->assertSet('texts.storefront.hero.orders.en', 'My purchases')
        // Not an editable key: ignored.
        ->call('updateInlineText', 'texts.storefront.checkout.title.en', 'Pay now')
        ->call('save')
        ->assertHasNoErrors();

    $stored = app(ThemeManager::class)->config()->get('texts');
    expect($stored)->toBe(['storefront' => ['hero' => ['orders' => ['en' => 'My purchases']]]]);
    $this->actingAs($staff)->get('/')->assertSeeText('My purchases')->assertDontSeeText('Pay now');
});

test('a cleared text falls back to the default and an old override of another key is kept', function (): void {
    app(ThemeManager::class)->config()->set('texts', ['storefront' => ['product' => ['add_to_cart' => ['en' => 'Grab it']], 'hero' => ['orders' => ['en' => 'Old orders']]]]);
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->assertSet('texts.storefront.hero.orders.en', 'Old orders')
        ->set('texts.storefront.hero.orders.en', '')
        ->call('save');

    expect(app(ThemeManager::class)->config()->get('texts'))->toBe(['storefront' => ['product' => ['add_to_cart' => ['en' => 'Grab it']]]]);
    $this->get('/')->assertSeeText(__('storefront.hero.orders'));
    $editor->assertSet('texts.storefront.hero.orders.en', '');
});

test('section, benefit and footer fields show their defaults as values and an unchanged save stores no copy', function (): void {
    $config = app(ThemeManager::class)->config();
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->assertSet('sections.0.lede.en', __('storefront.theme_defaults.hero.lede'))
        ->assertSet('sections.0.lede.nl', __('storefront.theme_defaults.hero.lede', [], 'nl'))
        ->assertSet('uspItems.0.text.en', __('storefront.theme_defaults.usp.0.text'))
        ->assertSet('footerTagline.en', __('storefront.theme_defaults.footer_tagline'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('sections.0.lede.en', __('storefront.theme_defaults.hero.lede'));

    $sections = $config->get('homepage.sections');
    expect($sections[0]['lede'])->toBe([])
        ->and($sections[0])->not->toHaveKey('promises')
        ->and($config->get('header.usp_items')[0]['text'])->toBe([])
        ->and($config->get('footer.tagline'))->toBe([])
        ->and($config->get('texts'))->toBe([]);
});

test('a changed lang file default shows at once in the store and in the customizer', function (): void {
    $staff = $this->createStaff();
    Livewire::actingAs($staff)->test(Customize::class)->call('save');

    app('translator')->addLines([
        'storefront.theme_defaults.hero.lede' => 'Brand new slogan.',
        'storefront.hero.orders' => 'Order history',
    ], 'en');

    $this->get('/')->assertOk()->assertSeeText('Brand new slogan.');
    $this->actingAs($staff)->get('/')->assertSeeText('Order history');
    Livewire::actingAs($staff)->test(Customize::class)
        ->assertSet('sections.0.lede.en', 'Brand new slogan.')
        ->assertSet('texts.storefront.hero.orders.en', 'Order history');
});

test('counters and filled-in names keep their placeholder when typed in the preview', function (): void {
    Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class);
    $html = previewHtml($editor, $this->actingAs($staff));

    expect($html)->toContain('data-ag-edit="texts.storefront.hero.categories_one.en"')
        ->toContain('data-ag-vars="{&quot;count&quot;:&quot;1&quot;}"')
        ->toContain('1 category');
    expect(EditableTexts::count('storefront.hero.categories', 7))->toBe('7 categories')
        ->and(EditableTexts::countKey('storefront.home.category_products', 1))->toBe('storefront.home.category_products_one');

    $editor->call('updateInlineText', 'texts.storefront.hero.categories_other.en', ':count groups')->call('save');
    Category::query()->create(['name' => 'Coffee', 'slug' => 'coffee', 'is_active' => true]);
    $this->get('/')->assertSeeText('2 groups');
});

test('the default theme has no trust strip and the section list offers no add menu', function (): void {
    $schema = app(ThemeManager::class)->schemaFor(app(ThemeManager::class)->active());
    expect(collect($schema->field('homepage.sections')->default)->pluck('type'))->not->toContain('trust_strip')
        ->and(view()->exists('theme::sections.trust-strip'))->toBeFalse()
        ->and(__('admin.appearance.customize.sections.types.promo_split'))->toBe('Image with text')
        ->and(__('admin.appearance.customize.sections.lede'))->toBe('Description');

    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->assertDontSeeHtml('addSection(')
        ->assertDontSee(__('admin.appearance.customize.sections.types.highlights').' toevoegen');
});

test('focusing a text in the preview opens the place in the panel that edits it', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $faq = collect($editor->get('sections'))->search(fn (array $section): bool => $section['type'] === 'faq');

    $editor->call('reveal', "sections.{$faq}.items.0.question.en")
        ->assertSet('tab', 'homepage')->assertSet('selectedSection', $faq)
        ->assertDispatched('customizer-section-selected')
        ->call('reveal', 'texts.storefront.footer.rights.en')->assertSet('tab', 'storefront')
        ->call('reveal', 'uspItems.0.text.en')->assertSet('tab', 'header')
        ->call('reveal', 'texts.storefront.hero.orders.en')->assertSet('tab', 'homepage')->assertSet('selectedSection', 0)
        ->call('reveal', 'values.colors.accent')->assertSet('tab', 'homepage');
});

test('menu items reorder by position and open in their own detail view', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    foreach (['One', 'Two', 'Three'] as $sort => $label) {
        MenuItem::query()->create(['menu_id' => $menu->id, 'label' => $label, 'type' => 'url', 'url' => '/'.strtolower($label), 'sort' => $sort + 1]);
    }

    $editor = Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'footer'])
        ->assertSeeHtml('data-sort-action="moveItemTo"')
        ->call('moveItemTo', 2, 0)
        ->assertDispatched('customizer-preview-refresh')
        ->call('moveItemTo', 0, 9);
    expect($menu->allItems()->pluck('label')->all())->toBe(['Three', 'One', 'Two']);

    $editor->call('openForm')
        ->assertSeeHtml('c-menu-editor is-drilled')
        ->assertDontSeeHtml('data-sort-action="moveItemTo"')
        ->call('cancelForm')
        ->assertDontSeeHtml('is-drilled');

    expect(app(SettingsRepository::class)->get('general', 'locale', 'en'))->toBe('en');
});
