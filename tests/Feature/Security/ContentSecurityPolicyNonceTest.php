<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Security\ContentSecurityPolicy;
use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/** @return array<string, string> directive => value */
function cspDirectives(TestResponse $response): array
{
    $header = (string) $response->headers->get('Content-Security-Policy');
    $directives = [];
    foreach (array_filter(array_map('trim', explode(';', $header))) as $directive) {
        [$name, $value] = array_pad(explode(' ', $directive, 2), 2, '');
        $directives[$name] = $value;
    }

    return $directives;
}

function cspNonceOf(TestResponse $response): string
{
    $scriptSrc = cspDirectives($response)['script-src'] ?? '';
    expect($scriptSrc)->toMatch("/'nonce-[A-Za-z0-9+\\/=_-]{16,}'/");
    preg_match("/'nonce-([^']+)'/", $scriptSrc, $matches);

    return $matches[1];
}

/**
 * Every executable script element in the page must carry the nonce of the response header.
 * JSON data blocks (structured data) never execute, so they need none.
 *
 * @return list<string> the offending tags
 */
function scriptsWithoutNonce(TestResponse $response, string $nonce): array
{
    preg_match_all('/<script\b[^>]*>/i', (string) $response->getContent(), $matches);

    return array_values(array_filter($matches[0], static function (string $tag) use ($nonce): bool {
        if (preg_match('/\btype\s*=\s*"application\/(ld\+)?json"/i', $tag) === 1) {
            return false;
        }

        return ! str_contains($tag, 'nonce="'.$nonce.'"');
    }));
}

function assertNonceProtectedPage(TestResponse $response, string $uri): void
{
    expect($response->status())->toBe(200, $uri);
    $directives = cspDirectives($response);
    $nonce = cspNonceOf($response);

    expect($directives['script-src'])->not->toContain("'unsafe-inline'")
        ->and($directives['script-src'])->not->toContain("'unsafe-eval'")
        ->and($directives['script-src'])->toContain("'self'")
        ->and(scriptsWithoutNonce($response, $nonce))->toBe([], $uri);
}

test('storefront, checkout, account and admin pages allow scripts by nonce instead of unsafe-inline', function (): void {
    $staff = $this->createStaff();
    $product = Product::factory()->active()->create(['slug' => 'nonce-product', 'price_amount' => 1500]);
    $customer = Customer::factory()->create(['email' => 'nonce-customer@example.test']);

    foreach (['/', '/products/'.$product->slug, '/login', '/register', '/cart'] as $uri) {
        assertNonceProtectedPage($this->get($uri), $uri);
    }

    app(CartService::class)->add($product->id, 1);
    assertNonceProtectedPage($this->get('/checkout'), '/checkout');

    $this->actingAs($customer->user);
    foreach ([route('customer.account'), route('customer.security'), route('customer.orders.index')] as $uri) {
        assertNonceProtectedPage($this->get($uri), $uri);
    }

    $this->actingAs($staff);
    foreach ([route('admin.dashboard'), route('admin.products.index'), route('admin.api-tokens'), route('admin.settings.index')] as $uri) {
        assertNonceProtectedPage($this->get($uri), $uri);
    }
});

test('the error page script carries the nonce too', function (): void {
    $response = $this->get('/products/no-such-product');

    $response->assertNotFound();
    expect(scriptsWithoutNonce($response, cspNonceOf($response)))->toBe([]);
});

test('the printable invoice document prints through a nonce script, not an inline handler', function (): void {
    $customer = Customer::factory()->create();
    $invoice = Invoice::query()->create([
        'number' => 'INV-CSP-00001',
        'status' => InvoiceStatus::Paid,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 1000,
        'tax_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'EUR',
    ]);

    $response = $this->actingAs($customer->user)->get(route('customer.invoices.print', $invoice));

    assertNonceProtectedPage($response, 'invoice print');
    expect((string) $response->getContent())->toContain('data-inv-print')
        ->not->toContain('onclick=');
});

test('every request gets a fresh nonce', function (): void {
    $first = cspNonceOf($this->get('/'));
    $second = cspNonceOf($this->get('/'));

    expect($first)->not->toBe($second)
        ->and(strlen(base64_decode($first, true) ?: $first))->toBeGreaterThanOrEqual(16);
});

test('styles keep unsafe-inline because a nonce would switch it off', function (): void {
    $directives = cspDirectives($this->get('/'));

    expect($directives['style-src'])->toContain("'unsafe-inline'")
        ->and($directives['style-src'])->not->toContain("'nonce-");
});

test('the legacy inline script mode stays available as an explicit opt out', function (): void {
    config(['agovena.security.headers.csp_script_nonce' => false]);

    $directives = cspDirectives($this->get('/'));

    expect($directives['script-src'])->toBe("'self' 'unsafe-inline'");
});

test('themes and modules print the nonce with the cspNonce directive', function (): void {
    // Outside a request that sends the header there is no nonce, and the directive prints nothing.
    expect(Blade::render('<script @cspNonce>1</script>'))->toBe('<script >1</script>');

    Route::middleware('web')->get('/__csp-nonce-probe', static fn (): string => Blade::render('<script @cspNonce>1</script>'));
    $response = $this->get('/__csp-nonce-probe');

    expect($response->getContent())->toBe('<script nonce="'.cspNonceOf($response).'">1</script>');
});

test('extensions can add https sources to a directive for one response', function (): void {
    Route::middleware('web')->get('/__csp-source-probe', static function (): string {
        app(ContentSecurityPolicy::class)->allow('script-src', 'https://www.example-pay.test', 'https://*.example-pay.test');
        app(ContentSecurityPolicy::class)->allow('frame-src', 'https://*.example-pay.test');

        return 'ok';
    });

    $directives = cspDirectives($this->get('/__csp-source-probe'));

    expect($directives['script-src'])->toContain('https://www.example-pay.test https://*.example-pay.test')
        ->and($directives['frame-src'])->toBe("'self' https://*.example-pay.test")
        ->and(cspDirectives($this->get('/'))['script-src'])->not->toContain('example-pay');
});

test('extension sources cannot weaken or rewrite the policy', function (string $directive, string $source): void {
    expect(fn () => app(ContentSecurityPolicy::class)->allow($directive, $source))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'unsafe-inline' => ['script-src', "'unsafe-inline'"],
    'unsafe-eval' => ['script-src', "'unsafe-eval'"],
    'wildcard' => ['script-src', '*'],
    'plain http' => ['script-src', 'http://cdn.example.test'],
    'directive injection' => ['script-src', 'https://cdn.example.test; script-src *'],
    'data scheme' => ['script-src', 'data:'],
    'unknown directive' => ['default-src', 'https://cdn.example.test'],
    'frame ancestors' => ['frame-ancestors', 'https://cdn.example.test'],
]);

test('no view uses inline event handler attributes, which a nonce cannot allow', function (): void {
    $violations = [];
    $roots = [base_path('themes'), resource_path('views')];
    $packages = (string) env('AGOVENA_OPTIONAL_PACKAGES_PATH', '');
    if ($packages !== '' && is_dir(base_path($packages))) {
        $roots[] = base_path($packages);
    } elseif ($packages !== '' && is_dir($packages)) {
        $roots[] = $packages;
    }

    foreach ($roots as $root) {
        foreach (File::allFiles($root) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php') || str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }

            if (preg_match('/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i', $file->getContents()) === 1) {
                $violations[] = $file->getPathname();
            }
        }
    }

    expect($violations)->toBe([]);
});
