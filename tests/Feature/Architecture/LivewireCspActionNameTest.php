<?php

declare(strict_types=1);
use Livewire\Component;

/*
 * Livewire runs in CSP-safe mode here. Its expression parser rejects JavaScript keywords as
 * method names, so wire:click="delete(1)" only logs a console warning and never reaches the
 * server, while Livewire::test()->call('delete') still passes. Component actions therefore
 * need non-keyword names such as deleteDiscount().
 */

/** @return list<string> */
function bladeViewsForExpressionScan(bool $packages = false): array
{
    $roots = [resource_path('views'), base_path('themes')];
    if ($packages) {
        $roots = [optionalPackagesRoot().DIRECTORY_SEPARATOR.'modules', optionalPackagesRoot().DIRECTORY_SEPARATOR.'extensions'];
    }

    $files = [];
    foreach ($roots as $root) {
        if (! is_dir($root)) {
            continue;
        }
        foreach (new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)), '/\.blade\.php$/') as $file) {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

/** @return list<string> */
function keywordActionsIn(array $files): array
{
    $keywords = 'break|case|catch|class|const|continue|debugger|default|delete|do|else|enum|export|extends|finally|for|function|if|import|in|instanceof|new|return|super|switch|this|throw|try|typeof|var|void|while|with|yield|let|static|await';
    $offenders = [];

    foreach ($files as $path) {
        $blade = (string) file_get_contents($path);
        preg_match_all('/\s(?:wire:[\w.-]+|x-on:[\w.-]+|@[a-z][\w.-]*|x-init|x-data)\s*=\s*"([^"]*)"/', $blade, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[1] as [$expression, $offset]) {
            if (preg_match('/(?:^|[\s;(&|!?:,]|\$wire\.)('.$keywords.')\s*\(/', $expression, $keyword) === 1) {
                $offenders[] = basename($path).':'.(substr_count(substr($blade, 0, $offset), "\n") + 1).' '.$keyword[1].'()';
            }
        }
    }

    return $offenders;
}

test('Core and theme actions never call a JavaScript keyword as a method', function (): void {
    $files = bladeViewsForExpressionScan();

    expect(implode("\n", $files))->toContain('discounts')->toContain('addresses-panel')
        ->and(keywordActionsIn($files))->toBe([]);
});

test('optional package actions never call a JavaScript keyword as a method', function (): void {
    $files = bladeViewsForExpressionScan(packages: true);

    expect(keywordActionsIn($files))->toBe([]);
});

/*
 * A public property and a public action sharing one name make wire:submit="reply" resolve to
 * the property in the browser, so nothing is sent while Livewire::test()->call('reply') passes.
 */
test('Livewire components never name an action like one of their public properties', function (): void {
    $root = app_path('Livewire');
    $offenders = [];

    foreach (new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)), '/\.php$/') as $file) {
        $class = 'App\\Livewire\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));
        if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);
        $properties = array_map(fn (ReflectionProperty $property): string => $property->getName(), $reflection->getProperties(ReflectionProperty::IS_PUBLIC));

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && in_array($method->getName(), $properties, true)) {
                $offenders[] = $class.'::'.$method->getName();
            }
        }
    }

    expect($offenders)->toBe([]);
});
