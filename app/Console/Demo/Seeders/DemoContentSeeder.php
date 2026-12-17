<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;

/**
 * Demo pages and the header, footer and legal menu items that link them. Existing pages and menus are reused.
 */
final class DemoContentSeeder
{
    public function seed(): void
    {
        $journeys = [
            'a download entitlement',
            'a demo license',
            'a physical shipment',
            'an event ticket',
            'a synthetic Pterodactyl service',
            'a reserved .test domain',
        ];

        $about = Page::query()->firstOrCreate(['slug' => 'about'], [
            'title' => 'About Agovena',
            'body' => "Agovena is an open-source, self-hosted and modular commerce platform.\n\nThis storefront uses synthetic demo data for the available products. No real provider is contacted.",
            'status' => 'published',
        ]);
        $guide = Page::query()->firstOrCreate(['slug' => 'demo-guide'], [
            'title' => 'Demo Guide',
            'body' => "Use the demo customer account to inspect paid orders and customer services.\n\nThe dataset includes ".implode(', ', $journeys).'. No external provider call is made.',
            'status' => 'published',
        ]);
        $terms = Page::query()->firstOrCreate(['slug' => 'demo-terms'], [
            'title' => 'Demo Terms',
            'body' => 'This is synthetic demo content. It is not a real offer, invoice, license, domain registration, shipment, event booking or provider connection.',
            'status' => 'published',
        ]);
        $privacy = Page::query()->firstOrCreate(['slug' => 'demo-privacy'], [
            'title' => 'Demo Privacy',
            'body' => 'This local dataset contains synthetic customer and order records created only by the explicit demo seed command.',
            'status' => 'published',
        ]);

        $header = Menu::query()->firstOrCreate(['handle' => 'header'], ['name' => 'Header']);
        $footer = Menu::query()->firstOrCreate(['handle' => 'footer'], ['name' => 'Footer']);
        $legal = Menu::query()->firstOrCreate(['handle' => 'footer_legal'], ['name' => 'Footer legal']);

        $ensureMenuItem = static function (Menu $menu, array $attributes): void {
            MenuItem::query()->updateOrCreate(
                ['menu_id' => $menu->id, 'label' => $attributes['label']],
                $attributes + ['menu_id' => $menu->id],
            );
        };

        $ensureMenuItem($header, ['label' => 'Products', 'type' => 'url', 'url' => '/#catalog', 'sort' => 0]);
        $ensureMenuItem($header, ['label' => 'About Us', 'type' => 'page', 'page_id' => $about->id, 'sort' => 1]);
        $ensureMenuItem($footer, ['label' => 'Demo Guide', 'type' => 'page', 'page_id' => $guide->id, 'sort' => 0]);
        $ensureMenuItem($legal, ['label' => 'Demo Terms', 'type' => 'page', 'page_id' => $terms->id, 'sort' => 0]);
        $ensureMenuItem($legal, ['label' => 'Demo Privacy', 'type' => 'page', 'page_id' => $privacy->id, 'sort' => 1]);
    }
}
