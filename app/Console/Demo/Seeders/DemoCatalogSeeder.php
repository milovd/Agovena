<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Console\Demo\DemoAssets;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductCapability;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;

/**
 * Demo categories and one product per selling intent, with images, capabilities and options.
 */
final class DemoCatalogSeeder
{
    public function __construct(private readonly DemoAssets $assets) {}

    /**
     * @return array{categories: array<string, Category>, products: array<string, Product>}
     */
    public function seed(): array
    {
        $categories = [];
        $categoryDefinitions = [
            ['key' => 'provisioning', 'name' => 'Provisioning', 'slug' => 'provisioning', 'description' => 'Provisioned services that connect a purchase to an external service lifecycle.', 'asset' => 'minecraft-survival-server'],
            ['key' => 'physical', 'name' => 'Physical Products', 'slug' => 'physical-products', 'description' => 'Agovena merchandise prepared for physical fulfilment and delivery tracking.', 'asset' => 'agovena-essential-tee'],
            ['key' => 'downloads', 'name' => 'Downloadable Products', 'slug' => 'downloadable-products', 'description' => 'Files delivered through a controlled download entitlement.', 'asset' => 'python-automation-starter-kit'],
            ['key' => 'digital', 'name' => 'Digital Products', 'slug' => 'digital-products', 'description' => 'Digital value such as licenses and other fulfilment secrets.', 'asset' => 'agovena-pro-license'],
            ['key' => 'events', 'name' => 'Events', 'slug' => 'events', 'description' => 'Ticketed experiences with performances, ticket types and customer tickets.', 'asset' => 'agovena-launch-night'],
        ];

        foreach ($categoryDefinitions as $definition) {
            $categories[$definition['key']] = Category::query()->create([
                'name' => $definition['name'],
                'slug' => $definition['slug'],
                'description' => $definition['description'],
                'image_path' => $this->assets->store($definition['asset']),
                'is_active' => true,
            ]);
        }

        $categories['game-hosting'] = Category::query()->create([
            'parent_id' => $categories['provisioning']->id,
            'name' => 'Game Hosting',
            'slug' => 'game-hosting',
            'description' => 'Game server plans that can be provisioned through a compatible provider.',
            'image_path' => $this->assets->store('minecraft-survival-server'),
            'is_active' => true,
        ]);

        $categories['domain-services'] = Category::query()->create([
            'parent_id' => $categories['provisioning']->id,
            'name' => 'Domain Services',
            'slug' => 'domain-services',
            'description' => 'Domain registration and DNS zone management services.',
            'image_path' => $this->assets->store('domain-registration-and-dns-management'),
            'is_active' => true,
        ]);

        $definitions = [
            [
                'key' => 'minecraft',
                'name' => 'Minecraft Survival Server',
                'slug' => 'minecraft-survival-server',
                'sku' => 'AGV-MC-SURVIVAL',
                'subtitle' => 'A ready-to-configure Minecraft service plan for the Pterodactyl demo flow.',
                'description' => 'A synthetic Minecraft hosting plan that demonstrates product options, provider mapping, service provisioning and the customer Go to server action. No real panel or server is contacted by the demo. NOT AN OFFICIAL MINECRAFT SERVICE. NOT APPROVED BY OR ASSOCIATED WITH MOJANG OR MICROSOFT.',
                'price' => 1199,
                'category' => 'game-hosting',
                'asset' => 'minecraft-survival-server',
                'specifications' => [
                    ['label' => 'Service type', 'value' => 'Provisioned game hosting'],
                    ['label' => 'Provider mapping', 'value' => 'Pterodactyl demo provider'],
                    ['label' => 'Memory', 'value' => '8 GB'],
                    ['label' => 'Runtime', 'value' => 'Java Minecraft'],
                ],
                'capabilities' => [
                    ['key' => 'provisionable', 'config' => [
                        'provider_key' => 'pterodactyl',
                        'plan_key' => 'minecraft-survival-8gb',
                        'server_template_key' => 'minecraft-java',
                        'panel_url' => 'https://panel.demo.invalid',
                        'external_ref' => 'demo-minecraft-server-001',
                        'mode' => 'demo',
                        'calls_enabled' => false,
                    ]],
                ],
                'options' => [
                    ['key' => 'memory', 'label' => 'Memory', 'type' => 'select', 'required' => true, 'choices' => [['value' => '4gb', 'label' => '4 GB', 'price' => 0], ['value' => '8gb', 'label' => '8 GB', 'price' => 300], ['value' => '16gb', 'label' => '16 GB', 'price' => 1000]]],
                    ['key' => 'region', 'label' => 'Server region', 'type' => 'radio', 'required' => true, 'choices' => [['value' => 'eu-central', 'label' => 'EU Central', 'price' => 0], ['value' => 'us-east', 'label' => 'US East', 'price' => 0]]],
                ],
            ],
            [
                'key' => 'domain',
                'name' => 'Domain Registration and DNS Management',
                'slug' => 'domain-registration-and-dns-management',
                'sku' => 'AGV-DOMAIN-DNS',
                'subtitle' => 'A safe domain workflow with registration and DNS zone management states.',
                'description' => 'A synthetic domain service using the reserved demo domain demo.agovena.test and the domains Module demo adapters. No external provider is contacted and no real domain is registered.',
                'price' => 1299,
                'category' => 'domain-services',
                'asset' => 'domain-registration-and-dns-management',
                'specifications' => [
                    ['label' => 'Registration', 'value' => 'Domain registration demo'],
                    ['label' => 'DNS', 'value' => 'DNS zone management demo'],
                    ['label' => 'Registrar mapping', 'value' => 'Internal demo registrar'],
                    ['label' => 'Domain', 'value' => 'demo.agovena.test'],
                ],
                'capabilities' => [
                    ['key' => 'domain_registration', 'config' => [
                        'provider_key' => 'demo-registrar',
                        'registrar_key' => 'demo-registrar',
                        'dns_provider_key' => 'demo-dns',
                        'domain_name' => 'demo.agovena.test',
                        'allowed_tlds' => ['test', 'invalid'],
                        'auto_renew' => true,
                        'mode' => 'demo',
                        'calls_enabled' => false,
                    ]],
                ],
                'options' => [
                    ['key' => 'domain_name', 'label' => 'Domain name', 'type' => 'text', 'required' => true, 'constraints' => ['minlength' => 4]],
                ],
            ],
            [
                'key' => 'physical',
                'name' => 'Agovena Merch',
                'slug' => 'agovena-essential-tee',
                'sku' => 'AGV-MERCH-TEE',
                'subtitle' => 'Official Agovena merchandise for the physical fulfilment demo.',
                'description' => 'A synthetic Agovena merchandise product that demonstrates product options, payment, invoice, shipment creation and a dummy carrier tracking link.',
                'price' => 2499,
                'category' => 'physical',
                'asset' => 'agovena-essential-tee',
                'specifications' => [
                    ['label' => 'Product type', 'value' => 'Physical merchandise'],
                    ['label' => 'Material', 'value' => 'Organic cotton'],
                    ['label' => 'Fulfilment', 'value' => 'Demo shipment with tracking'],
                ],
                'capabilities' => [],
                'options' => [
                    ['key' => 'size', 'label' => 'Size', 'type' => 'select', 'required' => true, 'choices' => [['value' => 's', 'label' => 'Small', 'price' => 0], ['value' => 'm', 'label' => 'Medium', 'price' => 0], ['value' => 'l', 'label' => 'Large', 'price' => 0]]],
                    ['key' => 'color', 'label' => 'Color', 'type' => 'radio', 'required' => true, 'choices' => [['value' => 'ink', 'label' => 'Ink black', 'price' => 0], ['value' => 'cloud', 'label' => 'Cloud white', 'price' => 0]]],
                ],
            ],
            [
                'key' => 'download',
                'name' => 'Python Automation Starter Kit',
                'slug' => 'python-automation-starter-kit',
                'sku' => 'AGV-DL-PYTHON',
                'subtitle' => 'A practical Python script delivered as a controlled download entitlement.',
                'description' => 'A synthetic downloadable product containing a small, safe Python automation script. The demo shows a paid order, entitlement, download limit and customer download page.',
                'price' => 899,
                'category' => 'downloads',
                'asset' => 'python-automation-starter-kit',
                'specifications' => [
                    ['label' => 'Product type', 'value' => 'Downloadable file'],
                    ['label' => 'File', 'value' => 'agovena_automation_starter.py'],
                    ['label' => 'Delivery', 'value' => 'Customer download entitlement'],
                ],
                'capabilities' => [
                    ['key' => 'digital', 'config' => ['delivery' => 'download', 'mode' => 'demo']],
                ],
                'options' => [
                    ['key' => 'edition', 'label' => 'Edition', 'type' => 'radio', 'required' => true, 'choices' => [['value' => 'standard', 'label' => 'Standard script', 'price' => 0], ['value' => 'annotated', 'label' => 'Annotated script', 'price' => 300]]],
                ],
            ],
            [
                'key' => 'license',
                'name' => 'Agovena Pro License',
                'slug' => 'agovena-pro-license',
                'sku' => 'AGV-LIC-PRO',
                'subtitle' => 'A synthetic license delivered through the digital delivery module.',
                'description' => 'A clearly marked demo license product that demonstrates encrypted digital delivery, masked list output and customer license visibility. It is not valid for any real software.',
                'price' => 4999,
                'category' => 'digital',
                'asset' => 'agovena-pro-license',
                'specifications' => [
                    ['label' => 'Product type', 'value' => 'Digital license'],
                    ['label' => 'Delivery', 'value' => 'Encrypted demo secret delivery'],
                    ['label' => 'Validity', 'value' => 'Demo only, not a real license'],
                ],
                'capabilities' => [
                    ['key' => 'digital_secret', 'config' => ['secret_type' => 'license', 'fulfillment_mode' => 'pool', 'mode' => 'demo']],
                ],
                'options' => [
                    ['key' => 'seats', 'label' => 'Seats', 'type' => 'select', 'required' => true, 'choices' => [['value' => '1', 'label' => '1 seat', 'price' => 0], ['value' => '5', 'label' => '5 seats', 'price' => 2000]]],
                    ['key' => 'support', 'label' => 'Include priority support', 'type' => 'toggle', 'required' => false, 'price' => 900],
                ],
            ],
            [
                'key' => 'event',
                'name' => 'Concert Demo',
                'slug' => 'agovena-launch-night',
                'sku' => 'AGV-EVENT-DEMO',
                'subtitle' => 'A fictional concert example for the events and ticketing demo.',
                'description' => 'A synthetic concert ticket that demonstrates event dates, performance capacity, ticket types, order fulfilment and customer ticket download. This is not a real event.',
                'price' => 2999,
                'category' => 'events',
                'asset' => 'agovena-launch-night',
                'specifications' => [
                    ['label' => 'Event type', 'value' => 'Demo concert'],
                    ['label' => 'Venue', 'value' => 'Demo Venue'],
                    ['label' => 'Ticket delivery', 'value' => 'Customer account ticket'],
                ],
                'capabilities' => [
                    ['key' => 'event_ticket', 'config' => ['event_slug' => 'agovena-launch-night', 'mode' => 'demo']],
                ],
                'options' => [
                    ['key' => 'ticket_tier', 'label' => 'Ticket tier', 'type' => 'radio', 'required' => true, 'choices' => [['value' => 'standard', 'label' => 'Standard entry', 'price' => 0], ['value' => 'front-row', 'label' => 'Front row', 'price' => 1200]]],
                ],
            ],
        ];

        $products = [];
        foreach ($definitions as $definition) {
            $product = Product::query()->create([
                'name' => $definition['name'],
                'subtitle' => $definition['subtitle'],
                'slug' => $definition['slug'],
                'sku' => $definition['sku'],
                'description' => $definition['description'],
                'specifications' => $definition['specifications'],
                'show_details' => true,
                'show_specifications' => true,
                'status' => ProductStatus::Active,
                'price_amount' => $definition['price'],
                'currency' => 'EUR',
                'image_path' => $this->assets->store($definition['asset']),
                'category_id' => $categories[$definition['category']]->id,
            ]);
            $products[$definition['key']] = $product;

            ProductImage::query()->create([
                'product_id' => $product->id,
                'path' => $product->image_path,
                'sort' => 0,
            ]);

            foreach ($definition['capabilities'] as $capability) {
                ProductCapability::query()->create([
                    'product_id' => $product->id,
                    'capability' => $capability['key'],
                    'config' => $capability['config'],
                ]);
            }

            foreach ($definition['options'] as $sort => $option) {
                $this->createProductOption($product, $option, $sort);
            }
        }

        return ['categories' => $categories, 'products' => $products];
    }

    /** @param array<string, mixed> $definition */
    private function createProductOption(Product $product, array $definition, int $sort): void
    {
        // updateOrCreate: a Module may already have added its own option for a capability
        // (Domains 1.5.0 keeps "domain_name" on every domain product).
        $option = ProductOption::query()->updateOrCreate([
            'product_id' => $product->id,
            'key' => $definition['key'],
        ], [
            'label' => $definition['label'],
            'type' => $definition['type'],
            'is_required' => (bool) ($definition['required'] ?? false),
            'is_active' => true,
            'sort' => $sort,
            'price_adjustment_amount' => (int) ($definition['price'] ?? 0),
            'constraints' => $definition['constraints'] ?? null,
        ]);

        foreach ($definition['choices'] ?? [] as $choiceSort => $choice) {
            ProductOptionChoice::query()->create([
                'product_option_id' => $option->id,
                'value' => $choice['value'],
                'label' => $choice['label'],
                'price_adjustment_amount' => (int) ($choice['price'] ?? 0),
                'sort' => $choiceSort,
                'is_active' => true,
            ]);
        }
    }
}
