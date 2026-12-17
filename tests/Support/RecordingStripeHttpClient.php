<?php

declare(strict_types=1);

namespace Tests\Support;

use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;
use Throwable;

/**
 * Transport for the real stripe-php SDK in tests: records what the SDK sends and answers with
 * queued responses, so the Stripe Extension's SDK adapter runs without network access.
 */
final class RecordingStripeHttpClient implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, params: mixed}> */
    public array $requests = [];

    /** @var list<array{0: int, 1: array<string, mixed>}|Throwable> */
    private array $responses = [];

    /** @param  array<string, mixed>  $body */
    public function queue(int $status, array $body): self
    {
        $this->responses[] = [$status, $body];

        return $this;
    }

    public function queueFailure(Throwable $exception): self
    {
        $this->responses[] = $exception;

        return $this;
    }

    /**
     * @param  'delete'|'get'|'post'  $method
     * @param  string  $absUrl
     * @param  list<string>  $headers
     * @param  mixed  $params
     * @param  bool  $hasFile
     * @param  string  $apiMode
     * @param  int|null  $maxNetworkRetries
     * @return array{0: string, 1: int, 2: CaseInsensitiveArray}
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $parsed = [];
        foreach ($headers as $header) {
            [$name, $value] = array_map('trim', explode(':', $header, 2)) + [1 => ''];
            $parsed[strtolower($name)] = $value;
        }
        $this->requests[] = ['method' => strtolower((string) $method), 'url' => (string) $absUrl, 'headers' => $parsed, 'params' => $params];

        $next = array_shift($this->responses);
        if ($next === null) {
            throw new \RuntimeException('No queued Stripe response for '.$method.' '.$absUrl);
        }
        if ($next instanceof Throwable) {
            throw $next;
        }

        return [(string) json_encode($next[1]), $next[0], new CaseInsensitiveArray(['request-id' => 'req_test_'.count($this->requests)])];
    }
}
