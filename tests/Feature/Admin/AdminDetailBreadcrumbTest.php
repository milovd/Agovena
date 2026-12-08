<?php

declare(strict_types=1);

use App\Agovena\Audit\AuditLogger;
use App\Models\Page;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * The topbar already shows where the merchant is. A detail or edit page adds the back link and
 * nothing else, so there are never three navigation rows above the heading.
 */
test('detail and editor pages show the back link and no second breadcrumb under the topbar', function (): void {
    $staff = $this->createStaff([], ['audit.view', 'notifications.view', 'notifications.manage', 'pages.view', 'pages.manage']);
    $entry = app(AuditLogger::class)->log('category.updated', null, ['name' => 'Books']);
    $page = Page::query()->create(['title' => 'Existing page', 'slug' => 'existing-page', 'body' => 'Safe copy', 'status' => 'draft']);

    $urls = [
        route('admin.notifications.edit', 'order_placed'),
        route('admin.notifications.create'),
        route('admin.audit.show', $entry),
        route('admin.appearance.pages.edit', $page),
        route('admin.appearance.pages.create'),
    ];

    foreach ($urls as $url) {
        $this->actingAs($staff)->get($url)
            ->assertOk()
            ->assertSee('admin-topbar__breadcrumb', false)
            ->assertSee('class="ag-back"', false)
            ->assertDontSee('class="admin-breadcrumbs"', false);
    }
});
