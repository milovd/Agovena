<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

/**
 * Content and configuration: pages, navigation menus, product capabilities and
 * the currency actions of the Admin currency screen.
 *
 * @internal Used by OpenApiDocument only.
 */
final class AdminContentPaths implements PathGroup
{
    public function __construct(private readonly SpecBuilder $spec) {}

    /** @return array<string, mixed> */
    public function paths(): array
    {
        $str = ['type' => 'string'];
        $nullableStr = ['type' => 'string', 'nullable' => true];
        $int = ['type' => 'integer'];
        $nullableInt = ['type' => 'integer', 'nullable' => true];
        $notFound = $this->spec->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->spec->errorResponse($description);
        $data = static fn (string $description, array $schema): array => [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => $schema]]]],
        ];
        $page = ['type' => 'object', 'properties' => [
            'id' => $int,
            'title' => $str,
            'slug' => $str,
            'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
            'body' => $nullableStr,
            'body_format' => ['type' => 'string', 'enum' => ['plain', 'html']],
            'url' => ['type' => 'string', 'nullable' => true, 'description' => 'Storefront URL while published.'],
            'created_at' => ['type' => 'string', 'format' => 'date-time'],
            'updated_at' => ['type' => 'string', 'format' => 'date-time'],
        ]];
        $pageInput = [
            'title' => ['type' => 'string', 'maxLength' => 255],
            'slug' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Letters, digits and hyphens; reserved words such as admin or cart are refused. Defaults to the slugged title.'],
            'body' => ['type' => 'string', 'nullable' => true, 'maxLength' => 200000, 'description' => 'HTML, cleaned by the page sanitizer (scripts and event attributes are removed).'],
            'status' => ['type' => 'string', 'enum' => ['draft', 'published'], 'description' => 'Defaults to draft on create.'],
        ];
        $menuItem = ['type' => 'object', 'properties' => [
            'id' => $int,
            'parent_id' => $nullableInt,
            'label' => ['type' => 'string', 'description' => 'Label in the store language.'],
            'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Label per extra store language, for example {"nl": "Over ons"}.'],
            'type' => ['type' => 'string', 'enum' => ['url', 'page', 'category']],
            'url' => $nullableStr,
            'page_id' => $nullableInt,
            'category_id' => $nullableInt,
            'sort' => $int,
            'resolved_url' => ['type' => 'string', 'nullable' => true, 'description' => 'Null while the target page or category is not public.'],
        ]];
        $menu = ['type' => 'object', 'properties' => [
            'handle' => ['type' => 'string', 'enum' => ['header', 'footer', 'footer_legal']],
            'name' => $str,
            'base_locale' => $str,
            'translation_locales' => ['type' => 'array', 'items' => $str],
            'items' => ['type' => 'array', 'items' => $menuItem],
        ]];
        $menuItemInput = [
            'label' => ['type' => 'string', 'maxLength' => 120],
            'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'nullable' => true, 'maxLength' => 120], 'description' => 'Keys are store languages other than the base language; null or "" removes a translation.'],
            'type' => ['type' => 'string', 'enum' => ['url', 'page', 'category']],
            'url' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Path starting with /, #anchor, http(s) URL, mailto: or tel:. Required for type url.'],
            'page_id' => ['type' => 'integer', 'description' => 'Required for type page.'],
            'category_id' => ['type' => 'integer', 'description' => 'Required for type category.'],
        ];
        $capabilities = ['type' => 'object', 'properties' => [
            'product_id' => $int,
            'enabled' => ['type' => 'array', 'items' => $str],
            'unavailable' => ['type' => 'array', 'items' => $str, 'description' => 'Enabled capabilities whose Module is off; kept untouched.'],
            'capabilities' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'key' => $str,
                'label' => $str,
                'description' => $nullableStr,
                'requires' => ['type' => 'array', 'items' => $str],
                'module' => $nullableStr,
                'enabled' => ['type' => 'boolean'],
                'config' => ['type' => 'object', 'nullable' => true, 'description' => 'Secret provider settings are shown as [REDACTED].'],
            ]]],
            'stock_quantity' => $nullableInt,
        ]];
        $handle = $this->spec->pathParam('handle', 'string');

        return [
            '/admin/pages' => [
                'get' => $this->spec->adminOp('Admin: Content', 'List content pages', 'pages.view', [
                    'parameters' => $this->spec->listParameters(['status' => ['type' => 'string', 'enum' => ['draft', 'published']]], ['id', 'title', 'slug', 'status', 'created_at', 'updated_at'], 'Searches title and slug. Default sort: title.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated pages')],
                ]),
                'post' => $this->spec->adminOp('Admin: Content', 'Create a content page', 'pages.manage', [
                    'requestBody' => $this->spec->jsonBody($pageInput, ['title']),
                    'responses' => ['201' => $data('Page', $page), '422' => $invalid()],
                ]),
            ],
            '/admin/pages/{page}' => [
                'get' => $this->spec->adminOp('Admin: Content', 'Page detail', 'pages.view', [
                    'parameters' => [$this->spec->pathParam('page')],
                    'responses' => ['200' => $data('Page', $page), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Content', 'Update a page (partial)', 'pages.manage', [
                    'parameters' => [$this->spec->pathParam('page')],
                    'requestBody' => $this->spec->jsonBody($pageInput),
                    'responses' => ['200' => $data('Page', $page), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->spec->adminOp('Admin: Content', 'Delete a page', 'pages.manage', [
                    'parameters' => [$this->spec->pathParam('page')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/menus' => [
                'get' => $this->spec->adminOp('Admin: Content', 'The store menus (header, footer, footer legal) with their items', 'navigation.view', [
                    'responses' => ['200' => $data('Menus', ['type' => 'array', 'items' => $menu])],
                ]),
            ],
            '/admin/menus/{handle}' => [
                'get' => $this->spec->adminOp('Admin: Content', 'One menu with its items', 'navigation.view', [
                    'parameters' => [$handle],
                    'responses' => ['200' => $data('Menu', $menu), '404' => $notFound],
                ]),
            ],
            '/admin/menus/{handle}/items' => [
                'post' => $this->spec->adminOp('Admin: Content', 'Add a menu item at the end of the menu', 'navigation.manage', [
                    'parameters' => [$handle],
                    'requestBody' => $this->spec->jsonBody($menuItemInput, ['label', 'type']),
                    'responses' => ['201' => $data('Menu item', $menuItem), '404' => $notFound, '422' => $invalid('Validation error or unsafe link')],
                ]),
            ],
            '/admin/menus/{handle}/items/reorder' => [
                'post' => $this->spec->adminOp('Admin: Content', 'Set the order of the top-level menu items', 'navigation.manage', [
                    'parameters' => [$handle],
                    'requestBody' => $this->spec->jsonBody(['items' => ['type' => 'array', 'items' => $int, 'description' => 'Every top-level item id of the menu, exactly once, in the new order.']], ['items']),
                    'responses' => ['200' => $data('Menu', $menu), '404' => $notFound, '422' => $invalid('The list does not match the menu items')],
                ]),
            ],
            '/admin/menus/{handle}/items/{item}' => [
                'patch' => $this->spec->adminOp('Admin: Content', 'Update a menu item (partial; translations are merged per language)', 'navigation.manage', [
                    'parameters' => [$handle, $this->spec->pathParam('item')],
                    'requestBody' => $this->spec->jsonBody($menuItemInput),
                    'responses' => ['200' => $data('Menu item', $menuItem), '404' => $notFound, '422' => $invalid('Validation error or unsafe link')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Content', 'Remove a menu item', 'navigation.manage', [
                    'parameters' => [$handle, $this->spec->pathParam('item')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/products/{product}/capabilities' => [
                'get' => $this->spec->adminOp('Admin: Products', 'Capabilities the product can use (enabled Modules only) and their settings', 'products.view', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'responses' => ['200' => $data('Product capabilities', $capabilities), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Products', 'Replace the enabled capabilities and change their settings', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'requestBody' => $this->spec->jsonBody([
                        'capabilities' => ['type' => 'array', 'items' => $str, 'description' => 'Full set of capabilities to enable; each must be available and come with the capabilities it requires.'],
                        'shippable' => ['type' => 'object', 'properties' => ['weight_grams' => ['type' => 'integer', 'minimum' => 0]]],
                        'subscribable' => ['type' => 'object', 'properties' => [
                            'interval' => ['type' => 'string', 'enum' => ['day', 'week', 'month', 'year']],
                            'interval_count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                            'trial_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                        ]],
                        'provisionable' => ['type' => 'object', 'properties' => [
                            'server_id' => $nullableInt,
                            'provider_key' => $nullableStr,
                            'provider_settings' => ['type' => 'object', 'description' => 'Provider product settings; send [REDACTED] or "" to keep a stored secret.'],
                        ]],
                        'domain_registration' => ['type' => 'object', 'properties' => [
                            'registrar_key' => $nullableStr,
                            'dns_provider_key' => $nullableStr,
                            'domain_name' => $nullableStr,
                            'auto_renew' => ['type' => 'boolean'],
                            'years' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                            'allowed_tlds' => ['type' => 'array', 'items' => $str],
                        ]],
                        'digital_secret' => ['type' => 'object', 'properties' => ['source' => ['type' => 'string', 'enum' => ['pool', 'manual', 'provider']]]],
                        'stock_quantity' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Applied when the product has inventory.'],
                    ], ['capabilities']),
                    'responses' => ['200' => $data('Product capabilities', $capabilities), '404' => $notFound, '422' => $invalid('Validation error, unavailable capability or missing requirement')],
                ]),
            ],
            '/admin/currencies/sync-rates' => [
                'post' => $this->spec->adminOp('Admin: Currencies and taxes', 'Fetch exchange rates against the base currency now (synchronous)', 'currencies.update', [
                    'responses' => [
                        '200' => $data('Sync result', ['type' => 'object', 'properties' => ['updated' => $int, 'base' => $str]]),
                        '502' => $this->spec->errorResponse('The rate provider could not be reached (exchange_rates_unavailable)'),
                    ],
                ]),
            ],
            '/admin/currencies/{currency}/base' => [
                'post' => $this->spec->adminOp('Admin: Currencies and taxes', 'Make an active currency the base currency (its rate becomes 1)', 'settings.update', [
                    'parameters' => [$this->spec->pathParam('currency')],
                    'responses' => ['200' => $this->spec->resource('Currency', 'AdminCurrency'), '404' => $notFound, '422' => $invalid('The currency is not active')],
                ]),
            ],
        ];
    }
}
