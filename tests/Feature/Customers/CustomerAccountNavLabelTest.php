<?php

declare(strict_types=1);

use App\Livewire\Customer\Account\Credits;
use App\Livewire\Customer\Account\Profile;
use App\Models\Customer;
use Livewire\Livewire;

function customerAccountActiveNavLabel(string $html): string
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

    $active = (new DOMXPath($document))->query('//aside//a[@aria-current="page"]');

    expect($active->length)->toBe(1);

    return trim(preg_replace('/\s+/', ' ', $active->item(0)->textContent) ?? '');
}

function customerAccountPageHeading(string $html): string
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

    $headings = (new DOMXPath($document))->query('//h1');

    expect($headings->length)->toBe(1);

    return trim(preg_replace('/\s+/', ' ', $headings->item(0)->textContent) ?? '');
}

it('uses the same name for the account nav entry and the page heading', function (string $locale, string $component): void {
    app()->setLocale($locale);

    $customer = Customer::factory()->create();
    $html = Livewire::actingAs($customer->user)->test($component)->assertOk()->html();

    expect(customerAccountActiveNavLabel($html))->toBe(customerAccountPageHeading($html))
        ->and(customerAccountPageHeading($html))->not->toBe('');
})->with([
    'profile en' => ['en', Profile::class],
    'profile nl' => ['nl', Profile::class],
    'store credit en' => ['en', Credits::class],
    'store credit nl' => ['nl', Credits::class],
]);
