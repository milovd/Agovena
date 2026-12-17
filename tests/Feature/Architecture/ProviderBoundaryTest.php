<?php

use App\Agovena\Payments\Gateways\ManualPaymentGateway;
use App\Agovena\Payments\PaymentGatewayRegistry;
use Tests\Support\ProviderContracts\ProviderContractAssertions;

test('core application and modules do not import first-party provider extension namespaces', function () {
    $roots = [base_path('app'), base_path('themes'), optionalModuleRoot()];
    $needles = [
        'Agovena\\Extensions\\Mollie\\',
        'Agovena\\Extensions\\Stripe\\',
        'Agovena\\Extensions\\Postnl\\',
        'Agovena\\Extensions\\Pterodactyl\\',
        'Mollie\\Api\\',
        'Stripe\\Webhook',
        'api.postnl.nl',
    ];
    $violations = [];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            foreach ($needles as $needle) {
                if (str_contains($contents, $needle)) {
                    $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).' ['.$needle.']';
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

test('core application and themes never reference a provider SDK namespace', function () {
    // Core ships these SDKs in vendor for the payment Extensions; only Extensions may use them.
    $sdkPackages = ['mollie/mollie-api-php', 'stripe/stripe-php'];
    $installed = json_decode((string) file_get_contents(base_path('vendor/composer/installed.json')), true);
    $namespaces = [];
    foreach ($installed['packages'] as $package) {
        if (in_array($package['name'], $sdkPackages, true)) {
            $namespaces = [...$namespaces, ...array_keys($package['autoload']['psr-4'] ?? [])];
        }
    }

    expect($namespaces)->toHaveCount(count($sdkPackages));

    $violations = [];
    foreach ([base_path('app'), base_path('themes')] as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            foreach ($namespaces as $namespace) {
                $pattern = '/(?<![\\\\\w])\\\\?'.preg_quote($namespace, '/').'/';
                if (preg_match($pattern, $contents) === 1) {
                    $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).' ['.$namespace.']';
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

test('core checkout does not branch on payment extension identifiers', function () {
    $files = [base_path('app/Livewire/Storefront/CheckoutPage.php'), ...glob(app_path('Agovena/Checkout/Checkout*.php'))];
    expect(count($files))->toBeGreaterThan(5);
    $checkout = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), $files));

    expect($checkout)->not->toContain("=== 'mollie'")
        ->and($checkout)->not->toContain('=== "mollie"')
        ->and($checkout)->not->toContain("=== 'stripe'")
        ->and($checkout)->not->toContain('=== "stripe"');
});

test('core payment gateways satisfy the provider contract kit', function () {
    ProviderContractAssertions::assertPaymentGateway(new ManualPaymentGateway);
    expect(app(PaymentGatewayRegistry::class))->toBeInstanceOf(PaymentGatewayRegistry::class);
});
