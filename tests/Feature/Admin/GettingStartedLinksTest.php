<?php

declare(strict_types=1);

use App\Agovena\Admin\GettingStartedChecklist;
use App\Agovena\Admin\GettingStartedItem;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * @return array<string, string> step id => href
 */
function gettingStartedLinks(): array
{
    $links = [];
    foreach (app(GettingStartedChecklist::class)->items() as $item) {
        $links[$item->id] = $item->href;
    }

    return $links;
}

test('every getting started step links to a route that exists and opens for the owner', function (): void {
    $staff = $this->createStaff();
    $links = gettingStartedLinks();

    expect(array_keys($links))->toContain('product', 'payment', 'theme', 'mail');

    foreach ($links as $id => $href) {
        $path = parse_url($href, PHP_URL_PATH);
        expect($path)->toBeString()->and($path)->toStartWith('/admin/');

        // The router must resolve the link (a missing route throws NotFoundHttpException here).
        $route = app('router')->getRoutes()->match(Request::create($href));
        expect($route->getName())->toBeString("step {$id} has a named route");

        $this->actingAs($staff)->get($href)->assertOk();
    }
});

test('the getting started steps deep link to the specific place instead of a generic list', function (): void {
    $this->createStaff();
    $links = gettingStartedLinks();

    parse_str((string) parse_url($links['payment'], PHP_URL_QUERY), $payment);
    expect(parse_url($links['payment'], PHP_URL_PATH))->toBe(parse_url(route('admin.extensions.index'), PHP_URL_PATH))
        ->and($payment['category'] ?? null)->toBe('payment_gateway')
        ->and($payment['tab'] ?? null)->toBeIn(['installed', 'available']);

    parse_str((string) parse_url($links['mail'], PHP_URL_QUERY), $mail);
    expect(parse_url($links['mail'], PHP_URL_PATH))->toBe(parse_url(route('admin.settings.index'), PHP_URL_PATH))
        ->and($mail['tab'] ?? null)->toBe('mail')
        ->and(parse_url($links['mail'], PHP_URL_FRAGMENT))->toBe('setting-from_address');

    parse_str((string) parse_url($links['theme'], PHP_URL_QUERY), $logo);
    expect($logo['tab'] ?? null)->toBe('branding')
        ->and(parse_url($links['theme'], PHP_URL_FRAGMENT))->toBe('setting-logo_path');
});

test('the anchors of the settings deep links exist on the settings page', function (): void {
    $staff = $this->createStaff();
    $links = gettingStartedLinks();

    foreach (['mail', 'theme'] as $id) {
        $fragment = (string) parse_url($links[$id], PHP_URL_FRAGMENT);
        $this->actingAs($staff)->get($links[$id])->assertOk()->assertSee('id="'.$fragment.'"', false);
    }
});

test('the extensions list opens filtered on the category of the link and ignores an unknown one', function (): void {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->withQueryParams(['tab' => 'available', 'category' => 'payment_gateway'])
        ->test(ExtensionsIndex::class)
        ->assertSet('category', 'payment_gateway')
        ->assertSet('tab', 'available');

    Livewire::actingAs($staff)->withQueryParams(['category' => 'not-a-category'])
        ->test(ExtensionsIndex::class)
        ->assertSet('category', '');
});

test('each getting started row has one link, also when the step is done', function (): void {
    $staff = $this->createStaff();

    $html = Livewire::actingAs($staff)->test(Dashboard::class)->html();
    preg_match_all('/<li class="ag-checklist__item[^"]*"[^>]*>(.*?)<\/li>/s', $html, $rows);

    expect($rows[1])->not->toBeEmpty();
    foreach ($rows[1] as $row) {
        expect(substr_count($row, '<a '))->toBe(1)
            ->and(substr_count($row, '<button'))->toBe(0)
            ->and($row)->toContain('class="ag-checklist__link"');
    }

    $doneRow = view('livewire.admin.dashboard', [
        'gettingStarted' => [new GettingStartedItem('product', 'admin.dashboard.getting_started.product', '/admin/products/create', true, 'admin.dashboard.getting_started.product_description')],
        'metrics' => [],
        'revenueSeries' => ['labels' => [], 'values' => [], 'currency' => 'EUR', 'precision' => 2],
        'orderSeries' => ['labels' => [], 'values' => []],
        'chartRange' => '14',
        'chartType' => 'line',
        'chartRanges' => [],
        'chartTypes' => [],
        'recentOrders' => collect(),
        'attentionItems' => [],
    ])->render();

    expect($doneRow)->toContain('href="/admin/products/create"')
        ->and($doneRow)->toContain('('.__('admin.dashboard.getting_started.done').')');
});
