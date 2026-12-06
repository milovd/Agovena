<?php

declare(strict_types=1);

namespace App\Agovena\Scaffolding;

use App\Agovena\Extensions\ExtensionCategory;
use App\Agovena\Packages\OptionalPackagesPath;
use App\Agovena\Packages\PackageCompatibility;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class ScaffoldingGenerator
{
    private const THEME_TEXT_EXTENSIONS = ['php', 'css', 'js', 'json', 'md', 'txt'];

    private const SETTING_LABELS = ['api_key' => 'API key', 'panel_url' => 'Panel URL'];

    public function __construct(
        private readonly Filesystem $files,
        private readonly PackageCompatibility $compatibility,
    ) {}

    public function module(string $id, bool $force): string
    {
        $this->assertSafeId($id);
        $root = ($this->optionalModulesRoot() ?? base_path('modules')).'/'.$id;
        $this->assertWritable($root, $force);
        $class = Str::studly($id);
        $namespace = 'Agovena\\Modules\\'.$class;

        $this->write($root.'/module.json', json_encode([
            'id' => $id,
            'name' => Str::headline($id),
            'version' => '0.1.0',
            'description' => '',
            'author' => '',
            'agovena' => $this->compatibility->recommendedConstraint(),
            'provider' => $namespace.'\\'.$class.'ServiceProvider',
            'dependencies' => [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        $this->write($root.'/src/'.$class.'Module.php', $this->moduleClass($namespace, $class, $id));
        $this->write($root.'/src/'.$class.'ServiceProvider.php', $this->moduleProvider($namespace, $class));

        return $root;
    }

    /**
     * Generate a category-specific Extension. The adapter class implements the
     * Core contracts for the category with empty, documented method bodies.
     *
     * @param  string|null  $path  Alternative extensions root; defaults to the optional-packages checkout or Core extensions/.
     */
    public function extension(string $id, bool $force, string $category = 'other', ?string $path = null): string
    {
        $this->assertSafeId($id);
        $resolvedCategory = $this->assertExtensionCategoryEnum($category);
        $blueprint = ExtensionBlueprint::for($resolvedCategory);
        $categoryDir = $resolvedCategory->directoryName();
        $extensionsRoot = $path !== null && trim($path) !== ''
            ? rtrim($path, '/\\')
            : ($this->optionalExtensionsRoot() ?? base_path('extensions'));
        $root = $extensionsRoot.'/'.$categoryDir.'/'.$id;
        $this->assertWritable($root, $force);

        $class = Str::studly($id);
        $name = Str::headline($id);
        $namespace = 'Agovena\\Extensions\\'.$class;
        $adapterClass = $blueprint->hasAdapter() ? $class.$blueprint->adapterSuffix : null;

        $manifest = [
            'id' => $id,
            'name' => $name,
            'version' => '0.1.0',
            'description' => '',
            'author' => '',
            'category' => $resolvedCategory->value,
            'production_ready' => false,
            'agovena' => $this->compatibility->recommendedConstraint(),
            'provider' => $namespace.'\\'.$class.'ServiceProvider',
            'dependencies' => [],
            'module_dependencies' => $blueprint->moduleDependencies,
            'settings' => array_map(
                fn (array $setting): array => array_map(
                    fn (mixed $value): mixed => is_string($value) ? str_replace('{{ id }}', $id, $value) : $value,
                    $setting,
                ),
                $blueprint->settings,
            ),
        ];

        $this->write($root.'/extension.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        $this->write($root.'/README.md', $this->extensionReadme($blueprint, $id, $name, $class, $adapterClass));
        $this->write($root.'/lang/en/messages.php', $this->extensionLang($blueprint, $name));
        $this->write($root.'/src/'.$class.'Extension.php', $this->extensionClass($blueprint, $namespace, $class, $id, $name, $adapterClass));
        $this->write($root.'/src/'.$class.'ServiceProvider.php', $this->extensionProvider($blueprint, $namespace, $class, $id, $name, $adapterClass));

        if ($adapterClass !== null && $blueprint->adapterStub !== null) {
            $this->write($root.'/src/'.$adapterClass.'.php', $this->render('extension/'.$blueprint->adapterStub, [
                'namespace' => $namespace,
                'class' => $class,
                'adapterClass' => $adapterClass,
                'id' => $id,
                'name' => $name,
                'optionalContracts' => implode(",\n * ", $blueprint->optionalContractShortNames()),
            ]));
        }

        return $root;
    }

    /**
     * Create a new Theme as a full copy of the Default Theme so it renders
     * immediately. theme.json and every "themes/default/" path are rewritten.
     *
     * @param  string|null  $path  Alternative themes root; defaults to Core themes/.
     */
    public function theme(string $id, bool $force, ?string $path = null): string
    {
        $this->assertSafeId($id);
        if ($id === 'default') {
            throw new InvalidArgumentException('The id [default] is reserved for the shipped Default Theme.');
        }

        $source = base_path('themes/default');
        if (! $this->files->isDirectory($source) || ! $this->files->isFile($source.'/theme.json')) {
            throw new RuntimeException('The Default Theme is missing under themes/default; nothing to copy.');
        }

        $themesRoot = $path !== null && trim($path) !== '' ? rtrim($path, '/\\') : base_path('themes');
        $root = $themesRoot.'/'.$id;
        $this->assertWritable($root, $force);

        if ($this->files->isDirectory($root)) {
            $this->files->deleteDirectory($root);
        }
        $this->files->ensureDirectoryExists($root);
        if (! $this->files->copyDirectory($source, $root)) {
            throw new RuntimeException("Could not copy themes/default to {$root}.");
        }

        $this->rewriteThemeReferences($root, $id);

        /** @var mixed $decoded */
        $decoded = json_decode((string) $this->files->get($source.'/theme.json'), true);
        $default = is_array($decoded) ? $decoded : [];
        $capabilities = isset($default['capabilities']) && is_array($default['capabilities'])
            ? array_values(array_filter($default['capabilities'], 'is_string'))
            : ['storefront'];

        $this->write($root.'/theme.json', json_encode([
            'id' => $id,
            'name' => Str::headline($id),
            'version' => '0.1.0',
            'description' => 'Copy of the Default Theme. Describe your Theme here.',
            'css' => 'themes/'.$id.'/resources/css/theme.css',
            'admin_css' => 'themes/'.$id.'/resources/css/admin.css',
            'preview' => 'preview.png',
            'capabilities' => $capabilities,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        return $root;
    }

    private function rewriteThemeReferences(string $root, string $id): void
    {
        foreach ($this->files->allFiles($root) as $file) {
            if (! in_array(strtolower($file->getExtension()), self::THEME_TEXT_EXTENSIONS, true)) {
                continue;
            }

            $contents = $this->files->get($file->getPathname());
            $rewritten = str_replace('themes/default/', 'themes/'.$id.'/', $contents);
            if ($rewritten !== $contents) {
                $this->files->put($file->getPathname(), $rewritten);
            }
        }
    }

    private function assertSafeId(string $id): void
    {
        if (! preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id)) {
            throw new InvalidArgumentException('IDs must use lowercase letters, numbers, and single hyphens.');
        }
    }

    private function assertExtensionCategoryEnum(string $category): ExtensionCategory
    {
        $resolved = ExtensionCategory::tryFrom($category);
        if ($resolved === null) {
            $allowed = implode(', ', array_map(
                static fn (ExtensionCategory $case): string => $case->value,
                ExtensionCategory::cases(),
            ));

            throw new InvalidArgumentException("Unknown extension category [{$category}]. Use one of: {$allowed}.");
        }

        return $resolved;
    }

    private function assertWritable(string $root, bool $force): void
    {
        if ($this->files->exists($root) && ! $force) {
            throw new RuntimeException("{$root} already exists. Use --force to overwrite scaffold files.");
        }
    }

    private function write(string $path, string $contents): void
    {
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $contents);
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function render(string $stub, array $replacements): string
    {
        $path = __DIR__.'/stubs/'.$stub.'.stub';
        if (! $this->files->isFile($path)) {
            throw new RuntimeException("Scaffolding stub [{$stub}] is missing.");
        }

        $contents = $this->files->get($path);
        foreach ($replacements as $key => $value) {
            $contents = str_replace('{{ '.$key.' }}', $value, $contents);
        }

        return $contents;
    }

    private function optionalModulesRoot(): ?string
    {
        return OptionalPackagesPath::modulesRoot();
    }

    private function optionalExtensionsRoot(): ?string
    {
        return OptionalPackagesPath::extensionsRoot();
    }

    private function moduleClass(string $namespace, string $class, string $id): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use App\Agovena\Modules\Contracts\Module;
use App\Agovena\Modules\ModuleContext;

final class {$class}Module implements Module
{
    public function id(): string
    {
        return '{$id}';
    }

    public function register(ModuleContext \$context): void {}
}
PHP;
    }

    private function moduleProvider(string $namespace, string $class): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use App\Agovena\Modules\Contracts\Module;
use Illuminate\Support\ServiceProvider;

final class {$class}ServiceProvider extends ServiceProvider
{
    public function module(): Module
    {
        return new {$class}Module;
    }
}
PHP;
    }

    private function extensionClass(ExtensionBlueprint $blueprint, string $namespace, string $class, string $id, string $name, ?string $adapterClass): string
    {
        $uses = [
            'use App\Agovena\Extensions\Contracts\Extension;',
            'use App\Agovena\Extensions\ExtensionContext;',
        ];
        $body = [];

        if ($blueprint->settings !== []) {
            $uses[] = 'use App\Agovena\Extensions\ExtensionSettingDefinition;';
            foreach ($blueprint->settings as $setting) {
                $body[] = $this->settingDefinitionCode($setting, $id);
            }
            $body[] = '';
        }

        switch ($blueprint->registration) {
            case 'context':
                $method = match ($blueprint->category) {
                    ExtensionCategory::PaymentGateway => 'paymentGateway',
                    ExtensionCategory::Provisioning => 'provisioner',
                    ExtensionCategory::Shipping => 'shippingCarrier',
                    default => throw new RuntimeException('No ExtensionContext method for category '.$blueprint->category->value.'.'),
                };
                $body[] = '        $context->'.$method.'(app('.$adapterClass.'::class));';
                $body[] = '        $context->health(static fn () => app('.$adapterClass.'::class)->health());';
                break;
            case 'registry':
                $uses[] = 'use Agovena\Modules\Domains\DomainRegistrarRegistry;';
                $body[] = '        $context->health(static fn () => app('.$adapterClass.'::class)->health());';
                $body[] = '';
                $body[] = '        // The Domains Module owns the registrar registry; it must be enabled first.';
                $body[] = '        app(DomainRegistrarRegistry::class)->register(app('.$adapterClass.'::class));';
                break;
            case 'binding':
                $body[] = '        // '.$adapterClass.' is bound to the Core interface in '.$class.'ServiceProvider::register().';
                $body[] = '        $context->health(static fn () => app('.$adapterClass.'::class)->health());';
                break;
            default:
                $body[] = '        // TODO: Core has no provider contract for the '.$blueprint->category->value.' category yet.';
                $body[] = '        // Use $context->admin() for Admin pages, $context->setting() for settings fields,';
                $body[] = '        // $context->cartRequirements() for checkout rules, and $context->health() for a status check.';
                break;
        }

        return $this->render('extension/extension', [
            'namespace' => $namespace,
            'class' => $class,
            'id' => $id,
            'name' => $name,
            'category' => $blueprint->category->value,
            'uses' => $this->useBlock($uses),
            'classNote' => $blueprint->note !== null ? " *\n * ".$blueprint->note."\n" : '',
            'body' => implode("\n", $body),
        ]);
    }

    private function extensionProvider(ExtensionBlueprint $blueprint, string $namespace, string $class, string $id, string $name, ?string $adapterClass): string
    {
        $uses = [
            'use App\Agovena\Extensions\Contracts\Extension;',
            'use Illuminate\Support\ServiceProvider;',
        ];
        $bindings = [];

        if ($adapterClass !== null) {
            $bindings[] = '        $this->app->singleton('.$adapterClass.'::class);';
        }

        if ($blueprint->registration === 'binding') {
            foreach ($blueprint->contracts as $contract) {
                $uses[] = 'use '.$contract.';';
                $bindings[] = '        // Replaces the Core default while this Extension is enabled.';
                $bindings[] = '        $this->app->singleton('.ExtensionBlueprint::shortName($contract).'::class, '.$adapterClass.'::class);';
            }
        }

        return $this->render('extension/service-provider', [
            'namespace' => $namespace,
            'class' => $class,
            'id' => $id,
            'name' => $name,
            'uses' => $this->useBlock($uses),
            'bindings' => implode("\n", $bindings),
        ]);
    }

    private function extensionReadme(ExtensionBlueprint $blueprint, string $id, string $name, string $class, ?string $adapterClass): string
    {
        $contracts = $blueprint->contractShortNames();
        $optional = $blueprint->optionalContractShortNames();
        $code = static fn (string $value): string => '`'.$value.'`';

        if ($contracts === []) {
            $contractsSection = $blueprint->note ?? 'Core has no provider contract for this category yet.';
        } else {
            $contractsSection = "`src/{$adapterClass}.php` implements ".implode(', ', array_map($code, $contracts)).'.';
            if ($optional !== []) {
                $contractsSection .= "\n\nOptional capability interfaces: ".implode(', ', array_map($code, $optional)).'. Add them to the `implements` list only when the adapter really supports the behavior.';
            }
            if ($blueprint->note !== null) {
                $contractsSection .= "\n\n".$blueprint->note;
            }
        }

        $nextSteps = match ($blueprint->category) {
            ExtensionCategory::PaymentGateway => "5. Point the provider's webhooks at `/webhooks/payments/{$id}`. Core verifies with `verifyWebhook()` before it parses, then applies the normalized status.\n",
            ExtensionCategory::Domain => "5. Enable the Domains Module first; the registrar registry lives there.\n",
            ExtensionCategory::Provisioning => "5. Add a server in Admin > Provisioning > Servers with the fields from `serverSettings()`.\n",
            default => '',
        };

        return $this->render('extension/readme', [
            'id' => $id,
            'name' => $name,
            'class' => $class,
            'category' => $blueprint->category->value,
            'categoryLabel' => Str::headline($blueprint->category->value),
            'contractsSection' => $contractsSection,
            'adapterFileLine' => $adapterClass !== null ? "- `src/{$adapterClass}.php`: the adapter with the contract methods to fill in.\n" : '',
            'adapterHint' => $adapterClass !== null ? " in `src/{$adapterClass}.php`" : '',
            'nextSteps' => $nextSteps,
        ]);
    }

    private function extensionLang(ExtensionBlueprint $blueprint, string $name): string
    {
        $entries = [];
        if ($blueprint->category === ExtensionCategory::PaymentGateway) {
            $entries[] = "    'gateway' => [";
            $entries[] = "        'label' => '".addslashes($name)."',";
            $entries[] = '    ],';
        }

        $settings = [];
        foreach ($blueprint->settings as $setting) {
            $key = (string) $setting['key'];
            $settings[$key] = self::SETTING_LABELS[$key] ?? Str::headline($key);
            $settings[$key.'_help'] = 'Stored encrypted; never shown again after saving.';
        }
        if ($blueprint->category === ExtensionCategory::Provisioning) {
            $settings = [
                'panel_url' => 'Panel URL',
                'api_key' => 'API key',
            ];
        }
        if ($settings !== []) {
            $entries[] = "    'settings' => [";
            foreach ($settings as $key => $label) {
                $entries[] = "        '".$key."' => '".addslashes($label)."',";
            }
            $entries[] = '    ],';
        }

        return $this->render('extension/lang', [
            'name' => addslashes($name),
            'entries' => implode("\n", $entries),
        ]);
    }

    /**
     * Sorted use statements, the way Pint orders them (case-insensitive, by full name).
     *
     * @param  list<string>  $uses
     */
    private function useBlock(array $uses): string
    {
        $uses = array_values(array_unique($uses));
        usort($uses, static fn (string $a, string $b): int => strcasecmp(
            str_replace('\\', ' ', $a),
            str_replace('\\', ' ', $b),
        ));

        return implode("\n", $uses);
    }

    /**
     * @param  array<string, mixed>  $setting
     */
    private function settingDefinitionCode(array $setting, string $id): string
    {
        $lines = ['        $context->setting(new ExtensionSettingDefinition('];
        $lines[] = "            key: '".(string) $setting['key']."',";
        $lines[] = "            label: '".str_replace('{{ id }}', $id, (string) $setting['label'])."',";
        $lines[] = "            type: '".(string) ($setting['type'] ?? 'string')."',";
        if (! empty($setting['secret'])) {
            $lines[] = '            secret: true,';
        }
        if (! empty($setting['required'])) {
            $lines[] = '            required: true,';
        }
        if (isset($setting['help'])) {
            $lines[] = "            help: '".str_replace('{{ id }}', $id, (string) $setting['help'])."',";
        }
        $lines[] = '        ));';

        return implode("\n", $lines);
    }
}
