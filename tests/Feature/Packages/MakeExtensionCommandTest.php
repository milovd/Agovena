<?php

use Agovena\Modules\Domains\DomainRegistrarRegistry;
use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Checkout\CartRequirementComposer;
use App\Agovena\Extensions\Contracts\Extension;
use App\Agovena\Extensions\ExtensionCategory;
use App\Agovena\Extensions\ExtensionContext;
use App\Agovena\Extensions\ExtensionManifest;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Invoices\InvoiceDocumentView;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Scaffolding\ExtensionBlueprint;
use App\Agovena\Shipping\ShippingCarrierRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

test('make-extension scaffolds a valid category instead of integration', function () {
    $id = 'contract-kit-example';
    $root = optionalExtensionRoot('payments', $id);

    try {
        $this->artisan('agovena:make-extension', [
            'id' => $id,
            '--category' => 'payment_gateway',
            '--force' => true,
        ])->assertSuccessful();

        $manifest = json_decode((string) File::get($root.'/extension.json'), true);
        expect($manifest)->toBeArray()
            ->and($manifest['category'])->toBe(ExtensionCategory::PaymentGateway->value)
            ->and(File::exists($root.'/src/ContractKitExampleExtension.php'))->toBeTrue()
            ->and(File::exists($root.'/src/ContractKitExamplePaymentGateway.php'))->toBeTrue();
    } finally {
        File::deleteDirectory($root);
    }
});

test('make-extension rejects unknown categories', function () {
    $this->artisan('agovena:make-extension', [
        'id' => 'bad-category-example',
        '--category' => 'integration',
    ])->assertFailed();

    expect(File::isDirectory(optionalExtensionRoot('bad-category-example')))->toBeFalse()
        ->and(File::isDirectory(optionalExtensionRoot('other', 'bad-category-example')))->toBeFalse();
});

test('make-extension refuses to overwrite without --force', function () {
    $path = scaffoldTempRoot('refuse');
    $id = 'probe-overwrite';

    try {
        $this->artisan('agovena:make-extension', ['id' => $id, '--category' => 'other', '--path' => $path])
            ->assertSuccessful();
        $this->artisan('agovena:make-extension', ['id' => $id, '--category' => 'other', '--path' => $path])
            ->assertFailed();
    } finally {
        File::deleteDirectory($path);
    }
});

test('make-extension generates the contract methods for every category', function (ExtensionCategory $category) {
    $path = scaffoldTempRoot($category->value);
    $id = 'probe-'.str_replace('_', '-', $category->value);
    $class = Str::studly($id);
    $namespace = 'Agovena\\Extensions\\'.$class;
    $root = $path.'/'.$category->directoryName().'/'.$id;
    $blueprint = ExtensionBlueprint::for($category);

    try {
        $this->artisan('agovena:make-extension', [
            'id' => $id,
            '--category' => $category->value,
            '--path' => $path,
        ])->assertSuccessful();

        // The manifest must be one Core can parse.
        $data = json_decode((string) File::get($root.'/extension.json'), true);
        $manifest = ExtensionManifest::fromArray($data, $root);
        expect($manifest->id)->toBe($id)
            ->and($manifest->category)->toBe($category)
            ->and($manifest->provider)->toBe($namespace.'\\'.$class.'ServiceProvider')
            ->and($manifest->moduleDependencies)->toBe($blueprint->moduleDependencies)
            ->and($data['production_ready'])->toBeFalse()
            ->and($data['settings'])->toBeArray()
            ->and(File::exists($root.'/README.md'))->toBeTrue()
            ->and(File::exists($root.'/lang/en/messages.php'))->toBeTrue();

        $readme = (string) File::get($root.'/README.md');
        expect($readme)->toContain("agovena:make-extension {$id} --category={$category->value}");

        foreach (File::allFiles($root.'/src') as $file) {
            expect(scaffoldLint($file->getPathname()))->toBe('ok', $file->getFilename());
        }
        expect(scaffoldLint($root.'/lang/en/messages.php'))->toBe('ok');

        if ($category === ExtensionCategory::Domain) {
            // The registrar contracts live in the Domains Module; discovery registers its autoloader
            // and the Module's provider normally owns the registry singleton.
            app(ModuleManager::class)->discover();
            $this->app->singleton(DomainRegistrarRegistry::class);
        }

        foreach (File::allFiles($root.'/src') as $file) {
            require_once $file->getPathname();
        }

        $extensionClass = $namespace.'\\'.$class.'Extension';
        $providerClass = $namespace.'\\'.$class.'ServiceProvider';
        expect(is_a($extensionClass, Extension::class, true))->toBeTrue()
            ->and(method_exists($providerClass, 'extension'))->toBeTrue();

        if ($blueprint->hasAdapter()) {
            $adapterFile = $root.'/src/'.$class.$blueprint->adapterSuffix.'.php';
            $adapterClass = $namespace.'\\'.$class.$blueprint->adapterSuffix;
            expect(File::exists($adapterFile))->toBeTrue()
                ->and((string) File::get($adapterFile))->toContain('// TODO:');

            $reflection = new ReflectionClass($adapterClass);
            foreach ($blueprint->contracts as $contract) {
                expect($reflection->implementsInterface($contract))->toBeTrue("{$adapterClass} must implement {$contract}");
                foreach ((new ReflectionClass($contract))->getMethods() as $method) {
                    expect($reflection->hasMethod($method->getName()))->toBeTrue($method->getName());
                }
            }
            expect($reflection->hasMethod('health'))->toBeTrue();

            // Booting the scaffold through a real ExtensionContext must not throw and must hit the Core seam.
            $this->app->register($providerClass);
            $context = scaffoldContext($id);
            app($extensionClass)->register($context);
            expect($context->healthCallback())->not->toBeNull();

            $registered = match ($category) {
                ExtensionCategory::PaymentGateway => app(PaymentGatewayRegistry::class)->get($id),
                ExtensionCategory::Provisioning => app(ProvisionerRegistry::class)->get($id),
                ExtensionCategory::Shipping => app(ShippingCarrierRegistry::class)->get($id),
                ExtensionCategory::Domain => app(DomainRegistrarRegistry::class)->get($id),
                default => app($blueprint->contracts[0]),
            };
            expect($registered)->toBeInstanceOf($adapterClass);

            if ($blueprint->settings !== []) {
                expect($context->settingDefinitions())->not->toBeEmpty();
            }
        } else {
            expect(File::allFiles($root.'/src'))->toHaveCount(2)
                ->and((string) File::get($root.'/src/'.$class.'Extension.php'))->toContain('no provider contract');
        }
    } finally {
        File::deleteDirectory($path);
    }
})->with(array_combine(
    array_map(static fn (ExtensionCategory $case): string => $case->value, ExtensionCategory::cases()),
    array_map(static fn (ExtensionCategory $case): array => [$case], ExtensionCategory::cases()),
));

function scaffoldTempRoot(string $suffix): string
{
    $root = storage_path('framework/testing/scaffold-'.$suffix.'-'.Str::lower(Str::random(6)));
    File::deleteDirectory($root);
    File::ensureDirectoryExists($root);

    return $root;
}

function scaffoldLint(string $file): string
{
    $output = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $status);

    return $status === 0 ? 'ok' : implode("\n", $output);
}

function scaffoldContext(string $id): ExtensionContext
{
    return new ExtensionContext(
        $id,
        app(AdminRegistrar::class),
        app(PaymentGatewayRegistry::class),
        app(ProvisionerRegistry::class),
        app(ShippingCarrierRegistry::class),
        app(ExtensionSettingsRepository::class),
        app(CartRequirementComposer::class),
        app(InvoiceDocumentView::class),
    );
}
