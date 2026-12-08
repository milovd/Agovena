<?php

declare(strict_types=1);

use App\Livewire\Admin\Notifications\Templates;
use App\Models\NotificationTemplate;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function notificationFormXpath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    return new DOMXPath($document);
}

function notificationFormClass(string $class): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
}

test('the create form shows the event choice once, in a single event card', function (): void {
    $staff = $this->createStaff();

    $html = $this->actingAs($staff)->get('/admin/notifications/create')->assertOk()->getContent();
    $xpath = notificationFormXpath($html);

    expect($xpath->query('//*[@id="tpl-event"]'))->toHaveCount(1)
        ->and($xpath->query('//*['.notificationFormClass('notification-templates__event').']'))->toHaveCount(1)
        ->and($xpath->query('//*['.notificationFormClass('notification-templates__event').']//*[@id="tpl-event"]'))->toHaveCount(1)
        ->and($xpath->query('//*['.notificationFormClass('notification-templates__form-heading').']'))->toHaveCount(0)
        ->and($xpath->query('//*['.notificationFormClass('notification-templates__eyebrow').']'))->toHaveCount(0)
        ->and($xpath->query('//*['.notificationFormClass('notification-templates__event-selector').']'))->toHaveCount(0);
});

test('the edit form names the event in the same card instead of repeating a selector', function (): void {
    $staff = $this->createStaff();

    $html = $this->actingAs($staff)->get('/admin/notifications/order_placed/edit')->assertOk()->getContent();
    $xpath = notificationFormXpath($html);
    $card = $xpath->query('//*['.notificationFormClass('notification-templates__event').']')->item(0);

    expect($card)->not->toBeNull()
        ->and($xpath->query('//*[@id="tpl-event"]'))->toHaveCount(0)
        ->and($card->textContent)->toContain(__('admin.notifications.keys.order_placed'));
});

test('placeholders are help directly under the body fields they apply to', function (): void {
    $staff = $this->createStaff();

    $html = $this->actingAs($staff)->get('/admin/notifications/order_placed/edit')->assertOk()->getContent();
    $xpath = notificationFormXpath($html);
    $help = $xpath->query('//*[@id="tpl-body"]/ancestor::*['.notificationFormClass('ag-field').'][1]//*['.notificationFormClass('ag-field__help').']')->item(0);

    expect($help)->not->toBeNull()
        ->and($help->textContent)->toContain('{{name}}')->toContain('{{number}}')
        ->and($xpath->query('//*[@id="tpl-body"]')->item(0)->getAttribute('aria-describedby'))->toBe($help->getAttribute('id'));

    $inApp = Livewire::actingAs($staff)->test(Templates::class, ['key' => 'order_placed'])->set('tab', 'notifications')->html();
    $inAppXpath = notificationFormXpath($inApp);
    $inAppHelp = $inAppXpath->query('//*[@id="tpl-notification-body"]/ancestor::*['.notificationFormClass('ag-field').'][1]//*['.notificationFormClass('ag-field__help').']')->item(0);
    expect($inAppHelp)->not->toBeNull()->and($inAppHelp->textContent)->toContain('{{name}}');
});

test('the mail switch has its own field row apart from the mail format', function (): void {
    $staff = $this->createStaff();

    $xpath = notificationFormXpath($this->actingAs($staff)->get('/admin/notifications/order_placed/edit')->assertOk()->getContent());
    $switchField = $xpath->query('//*[@id="tpl-mail-enabled"]/ancestor::*['.notificationFormClass('ag-field').'][1]')->item(0);

    expect($switchField)->not->toBeNull()
        ->and($xpath->query('.//*[@id="tpl-mail-format"]', $switchField))->toHaveCount(0);
});

test('managers get one card footer with save first and a single cancel', function (): void {
    $staff = $this->createStaff();

    foreach (['/admin/notifications/create', '/admin/notifications/order_placed/edit'] as $url) {
        $xpath = notificationFormXpath($this->actingAs($staff)->get($url)->assertOk()->getContent());
        $footer = $xpath->query('//form[@id="notification-template-form"]//*['.notificationFormClass('ag-card__footer').']');

        expect($footer)->toHaveCount(1)
            ->and($xpath->query('.//button[@type="submit"]', $footer->item(0)))->toHaveCount(1)
            ->and($xpath->query('.//a[contains(@href, "/admin/notifications") and '.notificationFormClass('ag-btn').']', $footer->item(0)))->toHaveCount(1)
            ->and($xpath->query('//*['.notificationFormClass('ag-form__sticky').']'))->toHaveCount(0)
            ->and($xpath->query('//*[normalize-space(text())="'.__('common.cancel').'"]'))->toHaveCount(1);
        // Save comes before Cancel, like the other Admin forms.
        $order = $xpath->query('.//*[@type="submit" or (self::a and '.notificationFormClass('ag-btn').')]', $footer->item(0));
        expect($order->item(0)->nodeName)->toBe('button');
    }
});

test('view-only staff see a footer with a back link and no submit control', function (): void {
    $viewer = $this->createStaff(permissions: ['notifications.view']);
    NotificationTemplate::query()->create(['key' => 'order_placed', 'subject' => 'Readable subject', 'body' => 'Readable body', 'enabled' => true]);

    $xpath = notificationFormXpath($this->actingAs($viewer)->get('/admin/notifications/order_placed/edit')->assertOk()->getContent());
    $footer = $xpath->query('//*['.notificationFormClass('ag-card__footer').']');

    expect($footer)->toHaveCount(1)
        ->and($xpath->query('.//button[@type="submit"]', $footer->item(0)))->toHaveCount(0)
        ->and($xpath->query('.//a['.notificationFormClass('ag-btn').']', $footer->item(0)))->toHaveCount(1)
        ->and($xpath->query('//*[normalize-space(text())="'.__('common.back').'"]'))->not->toHaveCount(0);
});

test('the in-app tab keeps the same card footer', function (): void {
    $staff = $this->createStaff();

    $xpath = notificationFormXpath(Livewire::actingAs($staff)->test(Templates::class, ['key' => 'order_placed'])->set('tab', 'notifications')->html());

    expect($xpath->query('//form[@id="notification-template-form"]//*['.notificationFormClass('ag-card__footer').']//button[@type="submit"]'))->toHaveCount(1);
});
