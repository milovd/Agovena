<?php

declare(strict_types=1);

use App\Agovena\Audit\AuditLogger;
use App\Livewire\Admin\Audit\Index as AuditIndex;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function auditXpath(string $html): DOMXPath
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

function auditClass(string $class): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
}

test('audit filters collapse into a Filters disclosure and keep the search field in view', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    app(AuditLogger::class)->log('payment.captured', null, []);

    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        $xpath = auditXpath(Livewire::test(AuditIndex::class)->html());
        $root = $xpath->query('//*['.auditClass('audit-log__filters').']//*[@x-data="agDisclosure"]')->item(0);

        expect($root)->not->toBeNull();
        $toggle = $xpath->query('.//button[@aria-controls="audit-filter-panel"]', $root)->item(0);
        $panel = $xpath->query('.//*[@id="audit-filter-panel"]', $root)->item(0);

        expect($toggle)->not->toBeNull()
            ->and($toggle->textContent)->toContain(__('admin.audit.filters'))
            ->and(__('admin.audit.filters'))->not->toBe('admin.audit.filters')
            ->and($panel)->not->toBeNull()
            ->and($xpath->query('.//select', $panel))->toHaveCount(4)
            ->and($xpath->query('.//input[@type="search"]', $panel))->toHaveCount(0)
            ->and($xpath->query('.//input[@type="search"]', $root))->toHaveCount(1);
    }
});

test('the Filters toggle counts the filters that are applied', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    app(AuditLogger::class)->log('payment.captured', null, []);

    $none = auditXpath(Livewire::test(AuditIndex::class)->html());
    expect($none->query('//*['.auditClass('audit-log__filter-count').']'))->toHaveCount(0);

    $two = auditXpath(Livewire::test(AuditIndex::class)->set('category', 'payment')->set('outcome', 'success')->html());
    $count = $two->query('//*['.auditClass('audit-log__filter-count').']');
    expect($count)->toHaveCount(1)->and(trim($count->item(0)->textContent))->toBe('2');
});

test('the audit detail page leads with the action name and keeps every recorded value', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    $entry = app(AuditLogger::class)->log('category.updated', null, ['source' => 'customizer'], ['name' => 'Old name'], ['name' => 'New name'], 'success');

    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        $html = $this->get(route('admin.audit.show', $entry))->assertOk()->getContent();
        $xpath = auditXpath($html);
        $header = $xpath->query('//header['.auditClass('admin-page__header').']')->item(0);

        expect($xpath->query('//h1'))->toHaveCount(1)
            ->and(trim($xpath->query('//h1')->item(0)->textContent))->toBe('category.updated')
            // Badges and time sit in the header summary line, like the order detail page.
            ->and($xpath->query('.//*['.auditClass('admin-audit__summary').']//*['.auditClass('ag-badge').']', $header))->toHaveCount(2)
            ->and($html)->not->toContain('audit-log__eyebrow')
            ->and($html)->not->toContain('audit-log-detail__status')
            ->and(mb_strtolower(strip_tags($html)))->not->toContain('read-only audit entry')->not->toContain('read only')
            ->not->toContain('alleen-lezen auditregel')->not->toContain('alleen lezen')
            ->and($html)->toContain($entry->event_id)
            ->toContain(e(__('admin.audit.integrity_valid')))
            ->toContain(e(__('admin.audit.request_id')))
            ->toContain(e(__('admin.audit.correlation_id')))
            ->toContain('Old name')
            ->toContain('New name')
            ->toContain('customizer');
    }
});

test('every audit detail card header carries an icon tile on the left and a left aligned title', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    $entry = app(AuditLogger::class)->log('category.updated', null, ['source' => 'customizer']);

    $xpath = auditXpath($this->get(route('admin.audit.show', $entry))->assertOk()->getContent());
    $headers = $xpath->query('//main//*['.auditClass('ag-card').']/header['.auditClass('ag-card__header').']');

    // Summary, integrity, network and the four payload cards.
    expect($headers->length)->toBeGreaterThanOrEqual(7);
    foreach ($headers as $header) {
        $first = $xpath->query('./*[1]', $header)->item(0);
        expect($first->getAttribute('class'))->toContain('ag-icon-tile')
            ->and($xpath->query('./*['.auditClass('ag-card__title').']', $header))->toHaveCount(1);
    }
    expect($xpath->query('//*['.auditClass('audit-log-detail__payload-heading').']'))->toHaveCount(0);
});
