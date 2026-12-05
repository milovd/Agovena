<?php

declare(strict_types=1);

use Agovena\Modules\Digital\Http\Livewire\Admin\AssetsIndex;
use Agovena\Modules\Digital\Models\DigitalAsset;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Models\Product;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('digital assets stay readable on mobile for view-only staff', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);
    $viewer = $this->createStaff(permissions: ['digital.view']);
    $product = Product::factory()->active()->create(['name' => 'Downloadable handbook']);
    app(ProductCapabilityManager::class)->enable($product, 'digital');
    DigitalAsset::query()->create([
        'product_id' => $product->id,
        'label' => 'Handbook',
        'disk' => 'local',
        'path' => 'digital/'.$product->id.'/handbook.pdf',
        'filename' => 'handbook.pdf',
        'download_limit' => 3,
        'is_active' => true,
    ]);

    Livewire::actingAs($viewer)
        ->test(AssetsIndex::class)
        ->assertSee('ag-table--mobile-cards', false)
        ->assertSee('data-label="'.__('digital::admin.filename').'"', false)
        ->assertSee('handbook.pdf')
        ->assertSee('data-label="'.__('digital::admin.download_limit').'"', false)
        ->assertDontSee('wire:submit="save"', false)
        ->assertDontSee('wire:click="$wire.call(\'delete\', ', false);
});

test('deleting a downloadable asset requires localized confirmation', function (string $locale): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);
    app()->setLocale($locale);
    $manager = $this->createStaff();
    $product = Product::factory()->active()->create();
    app(ProductCapabilityManager::class)->enable($product, 'digital');
    $filename = 'handbook "edition" & <intro>.pdf';
    DigitalAsset::query()->create([
        'product_id' => $product->id,
        'label' => 'Handbook',
        'disk' => 'local',
        'path' => 'digital/'.$product->id.'/handbook.pdf',
        'filename' => $filename,
        'is_active' => true,
    ]);

    $confirmation = Lang::has('digital::admin.delete_confirm')
        ? __('digital::admin.delete_confirm', ['name' => $filename])
        : __('common.confirm_irreversible_delete', ['name' => $filename]);

    Livewire::actingAs($manager)
        ->test(AssetsIndex::class)
        ->assertSee('wire:confirm="'.e($confirmation).'"', false)
        ->assertSee('wire:click="$wire.call(\'delete\', ', false);
})->with(['en', 'nl']);

test('asset upload is reached from the manager header and delete stays a labelled confirmed icon', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);
    $product = Product::factory()->active()->create();
    app(ProductCapabilityManager::class)->enable($product, 'digital');
    DigitalAsset::query()->create([
        'product_id' => $product->id, 'label' => 'Guide', 'disk' => 'local',
        'path' => 'digital/guide.pdf', 'filename' => 'guide.pdf', 'is_active' => true,
    ]);

    $viewerHtml = Livewire::actingAs($this->createStaff(permissions: ['digital.view']))->test(AssetsIndex::class)->html();
    expect($viewerHtml)->not->toContain('aria-controls="digital-add-form"')
        ->not->toContain('wire:click="$wire.call(\'delete\', ');

    $managerHtml = Livewire::actingAs($this->createStaff())->test(AssetsIndex::class)->html();
    expect($managerHtml)->toContain('@click="toggle()" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="digital-add-form"')
        ->toContain('id="digital-add-form" x-show="open" x-cloak')
        ->toContain('wire:submit="save"')
        ->toContain('class="ag-icon-btn ag-icon-btn--danger" aria-label="'.__('common.delete').' guide.pdf"')
        ->toContain('wire:confirm=');
});

test('the add asset form shows validation feedback for every field', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);

    $page = Livewire::actingAs($this->createStaff())
        ->test(AssetsIndex::class)
        ->set('label', str_repeat('a', 121))
        ->set('download_limit', '0')
        ->call('save')
        ->assertHasErrors(['product_id', 'label', 'download_limit', 'file']);

    $html = $page->html();
    foreach (['d-product', 'd-label', 'd-limit'] as $field) {
        expect($html)->toMatch('/id="'.$field.'"[^>]*>(?:(?!<\/div>).)*class="ag-field__error"/s');
    }
    // The themed upload keeps its error inside its own upload block.
    expect($html)->toMatch('/class="ag-file-upload[^"]*"(?:(?!class="ag-field").)*id="d-file"(?:(?!class="ag-field").)*class="ag-field__error"/s');
});

test('the downloads list uses a labelled shared card, list toolbar spacing and accessible headers', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);
    $manager = $this->createStaff();

    $empty = Livewire::actingAs($manager)->test(AssetsIndex::class)->html();
    expect($empty)->toContain('class="admin-page ag-list-page" x-data="agDisclosure"')
        ->toContain('class="ag-card ag-form" id="digital-add-form" x-show="open" x-cloak aria-labelledby="digital-add-heading"')
        ->toContain('<h2 id="digital-add-heading" class="ag-card__title">')
        ->toContain('class="ag-file-upload')
        ->toContain('<footer class="ag-card__footer">')
        ->toContain('@click="close()"')
        ->toContain('class="ag-empty" role="status"')
        ->not->toContain('href="#digital-add-heading"')
        ->not->toContain('class="ag-input" type="file"')
        ->not->toContain('style="')
        ->not->toContain('<h3');

    $product = Product::factory()->active()->create();
    app(ProductCapabilityManager::class)->enable($product, 'digital');
    DigitalAsset::query()->create([
        'product_id' => $product->id,
        'label' => 'Guide',
        'disk' => 'local',
        'path' => 'digital/'.$product->id.'/guide.pdf',
        'filename' => 'guide.pdf',
        'is_active' => true,
    ]);

    $list = Livewire::actingAs($manager)->test(AssetsIndex::class)->html();
    expect(substr_count($list, '<th scope="col"'))->toBe(5)
        ->and($list)->toContain('aria-label="'.e(__('common.delete').' guide.pdf').'"');
});

test('a downloads search without matches offers a secondary clear search action in the empty box', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);

    Livewire::actingAs($this->createStaff(permissions: ['digital.view']))
        ->test(AssetsIndex::class)
        ->assertSee(__('digital::admin.empty'))
        ->set('search', 'unfindable')
        ->assertSee(__('common.no_matching_results'))
        ->assertSee('<p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="$set(\'search\', \'\')">', false);
});
