<?php

declare(strict_types=1);

/*
 * Walks the Agovena web installer over HTTP, the way a browser does, for the install-matrix
 * workflow (interactive case). It speaks the Livewire update protocol directly, so it needs only
 * PHP with curl on the test system.
 *
 *   WALK_LINK=<setup link> WALK_EMAIL=<owner email> WALK_PASSWORD=<owner password> php wizard-walk.php
 *
 * Steps: the setup link opens step 1 of the wizard (and only through the redirect that drops the
 * token from the URL), the seven steps run with the "downloadable" preset (its Module is downloaded
 * from the package repository by PHP-FPM, as for a merchant), the installation finishes,
 * the link and /install are gone (404), the owner signs in, sets up two-factor authentication as
 * Admin requires, and /admin answers 200 with the dashboard. Values come from the environment so
 * they never show up in the process list.
 */

$link = (string) getenv('WALK_LINK');
$email = (string) getenv('WALK_EMAIL');
$password = (string) getenv('WALK_PASSWORD');
$preset = (string) (getenv('WALK_PRESET') ?: 'downloadable');

if (! preg_match('#^(https?://[^/]+)/install\?token=[0-9a-f]+$#', $link, $m) || $email === '' || $password === '') {
    fwrite(STDERR, "WALK FAILED: set WALK_LINK (a setup link), WALK_EMAIL and WALK_PASSWORD\n");
    exit(2);
}
$base = $m[1];
$jar = tempnam(sys_get_temp_dir(), 'walk-cookies');
register_shutdown_function(static fn () => @unlink($jar));

function fail(string $message): never
{
    fwrite(STDERR, 'WALK FAILED: '.$message."\n");
    exit(1);
}

function ok(string $message): void
{
    echo 'ok: '.$message."\n";
}

/**
 * @param  array<string, string>  $headers
 * @return array{status: int, body: string, location: string}
 */
function request(string $method, string $url, ?string $json = null, array $headers = [], int $timeout = 60): array
{
    global $jar;
    $curl = curl_init($url);
    $sendHeaders = [];
    foreach ($headers as $name => $value) {
        $sendHeaders[] = $name.': '.$value;
    }
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => $sendHeaders,
        CURLOPT_USERAGENT => 'agovena-install-matrix-walk',
    ]);
    if ($json !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $json);
    }
    $body = curl_exec($curl);
    if ($body === false) {
        fail("$method $url: ".curl_error($curl));
    }

    return [
        'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'body' => (string) $body,
        'location' => (string) (curl_getinfo($curl, CURLINFO_REDIRECT_URL) ?: ''),
    ];
}

/** Follows redirects on the same site, like a browser, and returns the last response. */
function get(string $url): array
{
    for ($i = 0; $i < 6; $i++) {
        $response = request('GET', $url);
        if ($response['status'] < 300 || $response['status'] >= 400 || $response['location'] === '') {
            return $response + ['url' => $url];
        }
        $url = $response['location'];
    }
    fail("too many redirects from $url");
}

/** A Livewire component on a page, by the end of its name (for example installer.wizard). */
final class Component
{
    public function __construct(
        public string $snapshot,
        public string $csrf,
        public string $updateUri,
    ) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        $decoded = json_decode($this->snapshot, true);

        return is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
    }

    public static function find(string $html, string $name): self
    {
        preg_match('/data-csrf="([^"]+)"/', $html, $csrf) || fail('no CSRF token on the page');
        preg_match('/data-update-uri="([^"]+)"/', $html, $uri) || fail('no Livewire update URI on the page');
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $snapshots);
        foreach ($snapshots[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5);
            $decoded = json_decode($snapshot, true);
            $memoName = (string) ($decoded['memo']['name'] ?? '');
            if ($memoName === $name || str_ends_with($memoName, '.'.$name)) {
                return new self($snapshot, html_entity_decode($csrf[1]), html_entity_decode($uri[1]));
            }
        }
        fail("no Livewire component $name on the page");
    }

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed> the effects
     */
    public function call(string $method, array $updates = [], int $timeout = 60): array
    {
        $payload = json_encode([
            '_token' => $this->csrf,
            'components' => [[
                'snapshot' => $this->snapshot,
                'updates' => (object) $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]],
        ], JSON_THROW_ON_ERROR);
        $response = request('POST', $this->updateUri, $payload, [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Livewire' => '1',
        ], $timeout);
        if ($response['status'] !== 200) {
            fail("Livewire $method answered HTTP {$response['status']}: ".substr(strip_tags($response['body']), 0, 400));
        }
        $decoded = json_decode($response['body'], true);
        $component = $decoded['components'][0] ?? null;
        if (! is_array($component) || ! is_string($component['snapshot'] ?? null)) {
            fail("Livewire $method returned no snapshot");
        }
        $this->snapshot = $component['snapshot'];

        return is_array($component['effects'] ?? null) ? $component['effects'] : [];
    }

    public function step(): string
    {
        return (string) ($this->data()['step'] ?? '');
    }
}

function errorsIn(array $effects): string
{
    $html = (string) ($effects['html'] ?? '');
    preg_match_all('/class="ag-field__error"[^>]*>([^<]+)</', $html, $errors);

    return implode('; ', array_map('trim', $errors[1]));
}

function expectStep(Component $wizard, array $effects, string $expected, string $after): void
{
    if ($wizard->step() !== $expected) {
        fail("after $after the wizard shows step '{$wizard->step()}', expected '$expected'. ".errorsIn($effects));
    }
    ok("$after: step $expected");
}

function totp(string $base32Secret, int $time): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $base32Secret))) as $char) {
        $bits .= str_pad(decbin((int) strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $key .= chr((int) bindec($byte));
        }
    }
    $hash = hash_hmac('sha1', pack('J', intdiv($time, 30)), $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

    return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
}

// 1. The setup link opens step 1, through a redirect that drops the token from the address bar.
$first = request('GET', $link);
if ($first['status'] !== 302 || $first['location'] !== $base.'/install') {
    fail("the setup link answered {$first['status']} to '{$first['location']}', expected 302 to $base/install");
}
$page = get($first['location']);
if ($page['status'] !== 200 || ! str_contains($page['body'], 'wire:snapshot')) {
    fail("/install after the setup link answered {$page['status']}");
}
$wizard = Component::find($page['body'], 'installer.wizard');
if ($wizard->step() !== 'welcome') {
    fail("the wizard starts at '{$wizard->step()}'");
}
ok('the setup link opens step 1 of the web installer (Getting started)');

// 2. The seven steps.
$effects = $wizard->call('next');
expectStep($wizard, $effects, 'owner', 'Getting started');
$effects = $wizard->call('next', [
    'ownerName' => 'Matrix Owner',
    'ownerEmail' => $email,
    'ownerPassword' => $password,
    'ownerPasswordConfirmation' => $password,
]);
expectStep($wizard, $effects, 'store', 'Account');
$effects = $wizard->call('next', ['siteName' => 'Matrix Wizard Store']);
expectStep($wizard, $effects, 'catalog', 'Store');
$effects = $wizard->call('next', ['presetIds' => [$preset]]);
expectStep($wizard, $effects, 'regional', "Selling ($preset)");
$effects = $wizard->call('next', ['locale' => 'en', 'timezone' => 'Europe/Brussels', 'currency' => 'EUR']);
expectStep($wizard, $effects, 'branding', 'Locale');
$effects = $wizard->call('skipBranding');
expectStep($wizard, $effects, 'theme', 'Branding (skipped)');
$effects = $wizard->call('install', ['themeId' => 'default'], timeout: 900);
if ($wizard->step() !== 'complete') {
    fail("Install Agovena did not finish: step '{$wizard->step()}', error '".($wizard->data()['installError'] ?? '')."'");
}
ok('Theme: Install Agovena finished, the wizard shows the ready page');

// 3. The link and the installer are gone.
$again = request('GET', $link);
$again['status'] === 404 || fail("the used setup link answered {$again['status']}, expected 404");
$installer = request('GET', $base.'/install');
$installer['status'] === 404 || fail("/install answered {$installer['status']} after the installation, expected 404");
ok('after the installation the setup link and /install answer 404');
$home = get($base.'/');
$home['status'] === 200 || fail("the storefront answered {$home['status']}");
str_contains($home['body'], 'Matrix Wizard Store') || fail('the storefront does not show the store name from the wizard');
ok('the storefront answers 200 with the store name from the wizard');

// 4. The owner signs in; Admin first asks for two-factor authentication.
$loginPage = get($base.'/admin');
str_contains($loginPage['url'], '/login') || fail("/admin did not lead a guest to the sign-in page ({$loginPage['url']})");
$login = Component::find($loginPage['body'], 'login');
$effects = $login->call('login', ['email' => $email, 'password' => $password]);
$redirect = (string) ($effects['redirect'] ?? '');
$redirect !== '' || fail('signing in did not redirect: '.errorsIn($effects));
ok('the owner signs in');

$admin = request('GET', $base.'/admin');
if ($admin['status'] === 302 && str_contains($admin['location'], '/account/security')) {
    $security = get($admin['location']);
    $security['status'] === 200 || fail("the security page answered {$security['status']}");
    $component = Component::find($security['body'], 'security');
    $effects = $component->call('startSetup');
    preg_match('/data-copy-text="([A-Z2-7]{16,})"/', (string) ($effects['html'] ?? ''), $secret) || fail('no two-factor secret after startSetup');
    $effects = $component->call('confirmSetup', ['code' => totp($secret[1], time())]);
    ($component->data()['showingRecoveryCodes'] ?? false) === true || fail('two-factor setup was not confirmed: '.errorsIn($effects));
    ok('Admin asked for two-factor authentication; set up with an authenticator code');
    $admin = request('GET', $base.'/admin');
}

$admin['status'] === 200 || fail("/admin answered {$admin['status']} ".($admin['location'] !== '' ? "to {$admin['location']}" : ''));
str_contains($admin['body'], 'Matrix Wizard Store') || fail('/admin does not show the store name');
ok('/admin answers 200 with the dashboard of the new store');

echo "Wizard walk passed.\n";
