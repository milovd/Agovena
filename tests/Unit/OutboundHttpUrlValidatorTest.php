<?php

declare(strict_types=1);

use App\Agovena\Security\OutboundHttpUrlValidator;
use App\Agovena\Security\PublicIpAddress;
use App\Agovena\Webhooks\WebhookUrlValidator;
use Illuminate\Validation\ValidationException;

it('accepts HTTPS provider URLs without credentials or fragments', function (): void {
    expect(app(OutboundHttpUrlValidator::class)->validate('https://provider.example.test:8443/api'))
        ->toBe('https://provider.example.test:8443/api');
});

it('rejects local and private provider targets', function (string $url): void {
    expect(fn () => app(OutboundHttpUrlValidator::class)->validate($url))
        ->toThrow(ValidationException::class);
})->with([
    'http://127.0.0.1:8080',
    'https://localhost/api',
    'https://169.254.169.254/latest/meta-data',
    'https://10.0.0.5/api',
    'https://[::1]/api',
    'carrier-grade NAT' => 'https://100.64.0.1/api',
    'benchmark range' => 'https://198.18.0.1/api',
]);

// PHP's private and reserved flags miss these ranges; they reach internal or translated hosts.
it('treats shared, benchmark and IPv6 translation ranges as non-public', function (string $ip): void {
    expect(PublicIpAddress::isPublic($ip))->toBeFalse();
})->with([
    '100.64.0.1', '100.127.255.254', '198.18.0.1', '198.19.255.1',
    '64:ff9b::7f00:1', '64:ff9b:1::a9fe:a9fe', '2002:7f00:1::', '2001:0:4136:e378::1',
]);

it('still treats ordinary public addresses as public', function (string $ip): void {
    expect(PublicIpAddress::isPublic($ip))->toBeTrue();
})->with(['93.184.215.14', '2606:2800:21f:cb07:6820:80da:af6b:8b2c']);

it('refuses webhook targets on IPv6 translation addresses', function (): void {
    expect(WebhookUrlValidator::allowedPublicIp('https://[64:ff9b::a9fe:a9fe]/hook'))->toBeNull();
});

it('rejects provider URLs with credentials, fragments, or insecure schemes', function (string $url): void {
    expect(fn () => app(OutboundHttpUrlValidator::class)->validate($url))
        ->toThrow(ValidationException::class);
})->with([
    'https://token:secret@provider.example.test/api',
    'https://provider.example.test/api#fragment',
    'ftp://provider.example.test/api',
]);

it('only allows disabled TLS verification in local or testing environments', function (): void {
    config()->set('app.env', 'production');

    expect(fn () => app(OutboundHttpUrlValidator::class)->assertTlsVerification(true))
        ->not->toThrow(Throwable::class)
        ->and(fn () => app(OutboundHttpUrlValidator::class)->assertTlsVerification(false))
        ->toThrow(ValidationException::class);
});
