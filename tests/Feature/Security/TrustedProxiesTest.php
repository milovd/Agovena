<?php

use App\Agovena\Security\TrustedProxyList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Process\Process;

/**
 * Runs one request through a fresh HTTP kernel in a separate PHP process, in the same order as
 * public/index.php: the kernel is resolved (and the middleware callback runs) before the
 * environment file is loaded. The parent test process already has its .env loaded, so only a
 * subprocess can prove that a value which lives in .env alone reaches web requests.
 *
 * @param  array<string, string|false>  $env
 * @return array{ip: string|null, secure: bool, proxies: list<string>}
 */
function trustedProxyProbe(string $envDirectory, array $env = []): array
{
    $script = $envDirectory.'/probe.php';
    File::put($script, <<<'PHP'
<?php
define('LARAVEL_START', microtime(true));
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->useEnvironmentPath($argv[2]);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::create('http://shop.test/up', 'GET', server: [
    'REMOTE_ADDR' => '10.0.0.1',
    'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
    'HTTP_X_FORWARDED_PROTO' => 'https',
]);
$kernel->handle($request);
echo "\nPROBE:".json_encode([
    'ip' => $request->ip(),
    'secure' => $request->isSecure(),
    'proxies' => Illuminate\Http\Request::getTrustedProxies(),
]);
PHP);

    $process = new Process(
        [PHP_BINARY, $script, base_path(), $envDirectory],
        base_path(),
        // The parent process loaded the repository .env into the real environment: make sure
        // the child only sees TRUSTED_PROXIES through the file or variable this test chooses.
        ['TRUSTED_PROXIES' => false, 'APP_CONFIG_CACHE' => false, ...$env],
        null,
        120,
    );
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput());
    $output = $process->getOutput();
    $marker = strrpos($output, 'PROBE:');
    expect($marker)->not->toBeFalse($output);

    /** @var array{ip: string|null, secure: bool, proxies: list<string>} $result */
    $result = json_decode(substr($output, (int) $marker + 6), true, flags: JSON_THROW_ON_ERROR);

    return $result;
}

function trustedProxyScratchDirectory(): string
{
    $directory = sys_get_temp_dir().'/agovena-trusted-proxies-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($directory);

    return $directory;
}

test('a TRUSTED_PROXIES value that only lives in .env reaches web requests', function () {
    $directory = trustedProxyScratchDirectory();

    try {
        File::put($directory.'/.env', "TRUSTED_PROXIES=\"10.0.0.2, 10.0.0.1\"\n");

        $probe = trustedProxyProbe($directory);

        expect($probe['proxies'])->toBe(['10.0.0.2', '10.0.0.1'])
            ->and($probe['ip'])->toBe('203.0.113.7')
            ->and($probe['secure'])->toBeTrue();
    } finally {
        File::deleteDirectory($directory);
    }
});

test('a cached config keeps trusting the proxy without the variable or the .env file', function () {
    $directory = trustedProxyScratchDirectory();
    $cache = $directory.'/config.php';

    try {
        $cacheProcess = new Process(
            [PHP_BINARY, 'artisan', 'config:cache'],
            base_path(),
            ['TRUSTED_PROXIES' => '10.0.0.1', 'APP_CONFIG_CACHE' => $cache],
            null,
            120,
        );
        $cacheProcess->run();
        expect($cacheProcess->getExitCode())->toBe(0, $cacheProcess->getErrorOutput())
            ->and(File::exists($cache))->toBeTrue();

        // An empty environment directory: the value can only come from the cached config.
        $empty = $directory.'/empty-env';
        File::ensureDirectoryExists($empty);
        $probe = trustedProxyProbe($empty, ['APP_CONFIG_CACHE' => $cache]);

        expect($probe['proxies'])->toBe(['10.0.0.1'])
            ->and($probe['ip'])->toBe('203.0.113.7')
            ->and($probe['secure'])->toBeTrue();
    } finally {
        File::deleteDirectory($directory);
    }
});

test('a wildcard in TRUSTED_PROXIES from .env trusts no proxy at all', function () {
    $directory = trustedProxyScratchDirectory();

    try {
        File::put($directory.'/.env', "TRUSTED_PROXIES=\"10.0.0.1,*\"\n");

        $probe = trustedProxyProbe($directory);

        expect($probe['proxies'])->toBe([])
            ->and($probe['ip'])->toBe('10.0.0.1')
            ->and($probe['secure'])->toBeFalse();
    } finally {
        File::deleteDirectory($directory);
    }
});

test('the trusted proxy list parses a comma list and refuses every form of trust-all', function (mixed $value, array $expected) {
    expect(TrustedProxyList::parse($value))->toBe($expected);
})->with([
    'unset' => [null, []],
    'empty' => ['', []],
    'single' => ['10.0.0.1', ['10.0.0.1']],
    'list with spaces and blanks' => [' 10.0.0.1 , ,192.168.0.0/16 ', ['10.0.0.1', '192.168.0.0/16']],
    'array from a config override' => [['10.0.0.1', ' 10.0.0.2 '], ['10.0.0.1', '10.0.0.2']],
    'wildcard' => ['*', []],
    'wildcard in a list' => ['10.0.0.1,*', []],
    'double wildcard' => ['**', []],
    'calling address' => ['REMOTE_ADDR', []],
]);

test('a configured proxy is trusted for the client address and scheme, other callers are not', function () {
    config(['agovena.security.trusted_proxies' => '10.0.0.1']);
    TrustedProxyList::apply();
    Route::get('/_trusted-proxy-probe', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
    ]);
    $forwarded = ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'];
    // Absolute http URLs: a relative URI would reuse the https root of the previous request.

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders($forwarded)
        ->get('http://localhost/_trusted-proxy-probe')
        ->assertOk()
        ->assertExactJson(['ip' => '203.0.113.7', 'secure' => true]);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeaders($forwarded)
        ->get('http://localhost/_trusted-proxy-probe')
        ->assertOk()
        ->assertExactJson(['ip' => '198.51.100.9', 'secure' => false]);
});

test('hsts is sent behind a trusted proxy that terminates tls', function () {
    config(['agovena.security.trusted_proxies' => '10.0.0.1']);
    TrustedProxyList::apply();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get('http://localhost/')
        ->assertHeader('Strict-Transport-Security');

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get('http://localhost/')
        ->assertHeaderMissing('Strict-Transport-Security');
});
