<?php

declare(strict_types=1);

use App\Agovena\Catalog\Capabilities\ProductCapabilityDefinition;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Options\ConfigurableProductOptionDefinition;
use App\Agovena\Catalog\Options\ProductOptionPricer;
use App\Agovena\Provisioning\Contracts\ProvidesConfigurableProductOptions;
use App\Agovena\Provisioning\Contracts\Provisioner;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Enums\ProductOptionType;
use App\Livewire\Storefront\ProductConfigure;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;
use Livewire\Livewire;

/*
 * The configuration page: option cards beside an ink summary with the price build-up,
 * and on phones a fixed total bar. Presentation only: cart data stays what it was.
 */

function makeSummaryProduct(): Product
{
    $product = Product::factory()->active()->create([
        'name' => 'Summary Server',
        'slug' => 'summary-server',
        'price_amount' => 1199,
        'currency' => 'EUR',
    ]);

    $add = function (string $key, string $label, ProductOptionType $type, bool $required, int $sort, array $choices = [], int $adjustment = 0) use ($product): void {
        $option = ProductOption::query()->create([
            'product_id' => $product->id, 'key' => $key, 'label' => $label, 'type' => $type,
            'is_required' => $required, 'is_active' => true, 'sort' => $sort,
            'price_adjustment_amount' => $adjustment, 'constraints' => [],
        ]);
        foreach ($choices as $index => [$value, $choiceLabel, $price]) {
            ProductOptionChoice::query()->create([
                'product_option_id' => $option->id, 'value' => $value, 'label' => $choiceLabel,
                'price_adjustment_amount' => $price, 'sort' => $index, 'is_active' => true,
            ]);
        }
    };

    $add('memory', 'Memory', ProductOptionType::Radio, true, 1, [['4', '4 GB', 0], ['8', '8 GB', 300]]);
    $add('software', 'Software', ProductOptionType::Select, true, 2, [['java', 'Java', 0], ['paper', 'Paper', 0]]);
    $add('backups', 'Add-ons', ProductOptionType::Checkbox, false, 3, [['daily', 'Daily backups', 200]]);
    $add('name', 'Server name', ProductOptionType::Text, true, 4);

    return $product->fresh(['purchaseOptions.choices']);
}

test('the price breakdown lists the base, every priced choice and included choices, and sums to the unit price', function (): void {
    $product = makeSummaryProduct();
    $selections = ['memory' => '8', 'software' => 'java', 'backups' => ['daily'], 'name' => 'My secret server'];

    $breakdown = app(ProductOptionPricer::class)->breakdown($product, $selections, 'EUR');

    expect($breakdown['base']->amount)->toBe(1199)
        ->and($breakdown['total']->amount)->toBe(1199 + 300 + 200)
        ->and($breakdown['total']->amount)->toBe(app(ProductOptionPricer::class)->unitPrice($product, $selections, 'EUR')->amount)
        ->and(array_column($breakdown['lines'], 'amount'))->toBe([300, 0, 200])
        ->and(array_column($breakdown['lines'], 'display'))->toBe(['8 GB', 'Java', 'Daily backups']);
});

test('a typed value never becomes part of a breakdown line', function (): void {
    $product = makeSummaryProduct();

    $breakdown = app(ProductOptionPricer::class)->breakdown($product, ['memory' => '4', 'software' => 'java', 'name' => 'My secret server'], 'EUR');

    expect(json_encode($breakdown['lines']))->not->toContain('secret');
});

test('the breakdown lines add up to the converted unit price', function (): void {
    $product = makeSummaryProduct();
    $selections = ['memory' => '8', 'software' => 'java', 'backups' => ['daily']];
    $pricer = app(ProductOptionPricer::class);

    $breakdown = $pricer->breakdown($product, $selections, 'EUR');

    expect($breakdown['base']->amount + array_sum(array_column($breakdown['lines'], 'amount')))->toBe($breakdown['total']->amount);
});

test('the summary shows the build-up and a total that follows the quantity', function (): void {
    $product = makeSummaryProduct();

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->set('optionSelections.memory', '8')
        ->set('optionSelections.software', 'paper')
        ->set('optionSelections.backups', ['daily'])
        ->set('quantity', 2)
        ->assertSee(__('storefront.product.base_price'))
        ->assertSee('Memory, 8 GB')
        ->assertSee('Software, Paper')
        ->assertSee(__('storefront.product.included'))
        ->assertSee('Add-ons, Daily backups')
        ->assertSee('€33.98') // (11.99 + 3.00 + 2.00) x 2
        ->assertSeeHtml('class="store-configure-summary__bar"');
});

test('options render as cards, radios as choice tiles with the price difference per choice', function (): void {
    $product = makeSummaryProduct();

    $html = Livewire::test(ProductConfigure::class, ['slug' => $product->slug])->html();

    expect(substr_count($html, 'class="store-option'))->toBeGreaterThanOrEqual(4)
        ->and($html)->toContain('store-option__tile')
        ->and($html)->toContain('+€3.00')
        ->and($html)->toContain(__('storefront.product.included'))
        // The select is labelled for assistive technology (it had a bare span before).
        ->and($html)->toMatch('/<label[^>]+for="option-\d+"/')
        ->and($html)->toMatch('/<select id="option-\d+"/');
});

test('a missing required option shows a summary alert and marks the option card', function (): void {
    $product = makeSummaryProduct();

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->set('optionSelections.memory', '4')
        ->call('continueConfiguration')
        ->assertHasErrors(['optionSelections.software'])
        ->assertSee(__('storefront.product.configure_check_options'))
        ->assertSeeHtml('store-option--invalid');
});

test('the price is unknown and Continue is disabled when the product has no price in the storefront currency', function (): void {
    $product = makeSummaryProduct();
    $product->forceFill(['currency' => 'XTS'])->saveQuietly();

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee(__('storefront.product.select_options_for_price'))
        ->assertSeeHtml('store-configure-summary__total-unknown')
        ->assertSeeHtml('disabled');
});

test('a provider that does not answer shows the failed state with a retry, not a validation error', function (): void {
    $product = Product::factory()->active()->create(['name' => 'Provider Server', 'slug' => 'provider-server', 'price_amount' => 1000, 'currency' => 'EUR']);
    ProductOption::query()->create([
        'product_id' => $product->id, 'key' => 'region', 'label' => 'Server region', 'type' => ProductOptionType::Radio,
        'is_required' => true, 'is_active' => true, 'sort' => 1, 'price_adjustment_amount' => 0, 'constraints' => [],
    ]);
    $product->capabilities()->create(['capability' => 'provisionable', 'config' => ['provider_key' => 'summary-test']]);
    app(ProductCapabilityRegistry::class)->register(new ProductCapabilityDefinition('provisionable', 'Provisionable'));
    $provider = Mockery::mock(Provisioner::class, ProvidesConfigurableProductOptions::class);
    $provider->shouldReceive('id')->andReturn('summary-test');
    $provider->shouldReceive('configurableProductOptions')->andReturn([
        new ConfigurableProductOptionDefinition('region', 'Server region', ProductOptionType::Radio, dynamicChoices: true),
    ]);
    $provider->shouldReceive('configurableProductOptionChoices')->andThrow(new RuntimeException('down'));
    $provider->shouldReceive('validateConfigurableProductOptionValue')->andReturnNull();
    $provider->shouldReceive('configurableProductOptionHint')->andReturnNull();
    app(ProvisionerRegistry::class)->register($provider);

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee(__('storefront.product.choices_failed_title', ['option' => 'Server region']))
        ->assertSee(__('storefront.product.choices_failed_hint'))
        ->assertSee(__('storefront.product.try_again'))
        ->assertSeeHtml('wire:click="$refresh"')
        ->assertDontSeeHtml('store-option--invalid');
});

test('the configuration trail ends with Configure and keeps the full path', function (): void {
    $product = makeSummaryProduct();

    $this->get(route('storefront.product.configure', $product->slug))
        ->assertOk()
        ->assertSee(__('storefront.product.configure_breadcrumb').'</span>', false)
        ->assertSee($product->name);

    expect(__('storefront.product.configure_breadcrumb'))->toBe('Configure');
});

test('the stylesheet fixes the total bar to the bottom on phones only', function (): void {
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_product-configure.css'));
    $phone = substr($css, (int) strpos($css, '@media (max-width: 48rem)'));
    $desktop = substr($css, 0, (int) strpos($css, '@media (max-width: 48rem)'));

    expect($phone)->toContain('.store-configure-summary__bar {')
        ->and($phone)->toMatch('/\.store-configure-summary__bar \{\s*position: fixed;\s*right: 0;\s*bottom: 0;\s*left: 0;/')
        ->and($desktop)->not->toContain('position: fixed')
        ->and($desktop)->toContain('position: sticky');
});
