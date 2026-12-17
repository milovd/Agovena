<?php

declare(strict_types=1);

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A stand-in for a Discord webhook endpoint. It checks every message against the rules Discord
 * applies to webhook messages (and answers 400 like Discord when one is broken), records what it
 * accepted, and can answer with a rate limit (429 with retry_after) or an empty rate limit bucket.
 */
final class FakeDiscordWebhook
{
    public const URL = 'https://discord.com/api/webhooks/123456789012345678/fake-token_ABC';

    /** @var list<array<string, mixed>> */
    public array $accepted = [];

    /** @var list<string> */
    public array $rejections = [];

    /** @var list<array{status: int, retry_after?: float, remaining?: string, reset_after?: string}> */
    private array $script = [];

    public static function fake(): self
    {
        $fake = new self;
        Http::fake(['https://discord.com/*' => fn (Request $request): PromiseInterface => $fake->handle($request)]);

        return $fake;
    }

    /** The next request is answered with a 429 asking to wait this many seconds. */
    public function rateLimitNext(float $retryAfter, bool $global = false): self
    {
        $this->script[] = ['status' => 429, 'retry_after' => $retryAfter, 'global' => $global];

        return $this;
    }

    /** The next request succeeds but reports an empty bucket that resets after this many seconds. */
    public function emptyBucketNext(string $resetAfter): self
    {
        $this->script[] = ['status' => 204, 'remaining' => '0', 'reset_after' => $resetAfter];

        return $this;
    }

    private function handle(Request $request): PromiseInterface
    {
        $next = array_shift($this->script);
        if (($next['status'] ?? null) === 429) {
            return Http::response([
                'message' => 'You are being rate limited.',
                'retry_after' => $next['retry_after'],
                'global' => $next['global'] ?? false,
            ], 429, ['Retry-After' => (string) (int) ceil((float) $next['retry_after'])]);
        }

        $body = json_decode($request->body(), true);
        $errors = is_array($body) ? self::validate($body) : ['body is not JSON'];
        if ($errors !== []) {
            $this->rejections = [...$this->rejections, ...$errors];

            return Http::response(['code' => 50035, 'message' => 'Invalid Form Body', 'errors' => $errors], 400);
        }

        $this->accepted[] = $body;
        $headers = ['X-RateLimit-Limit' => '5', 'X-RateLimit-Remaining' => $next['remaining'] ?? '4', 'X-RateLimit-Reset-After' => $next['reset_after'] ?? '1.000'];

        return Http::response('', 204, $headers);
    }

    /**
     * Discord's rules for a webhook message with embeds.
     *
     * @param  array<mixed>  $body
     * @return list<string>
     */
    public static function validate(array $body): array
    {
        $errors = [];
        $content = $body['content'] ?? null;
        $embeds = $body['embeds'] ?? [];
        if (($content === null || $content === '') && $embeds === []) {
            $errors[] = 'message is empty';
        }
        if (is_string($content) && mb_strlen($content) > 2000) {
            $errors[] = 'content longer than 2000';
        }
        if (! is_array($embeds) || count($embeds) > 10) {
            $errors[] = 'more than 10 embeds';

            return $errors;
        }

        $total = 0;
        foreach ($embeds as $index => $embed) {
            $title = (string) ($embed['title'] ?? '');
            $description = (string) ($embed['description'] ?? '');
            $footer = (string) ($embed['footer']['text'] ?? '');
            if (mb_strlen($title) > 256) {
                $errors[] = "embeds.$index.title longer than 256";
            }
            if (mb_strlen($description) > 4096) {
                $errors[] = "embeds.$index.description longer than 4096";
            }
            if (mb_strlen($footer) > 2048) {
                $errors[] = "embeds.$index.footer longer than 2048";
            }
            if (isset($embed['color']) && (! is_int($embed['color']) || $embed['color'] < 0 || $embed['color'] > 0xFFFFFF)) {
                $errors[] = "embeds.$index.color out of range";
            }
            if (isset($embed['url']) && filter_var($embed['url'], FILTER_VALIDATE_URL) === false) {
                $errors[] = "embeds.$index.url not a well formed URL";
            }
            if (isset($embed['timestamp']) && strtotime((string) $embed['timestamp']) === false) {
                $errors[] = "embeds.$index.timestamp invalid";
            }
            $fields = $embed['fields'] ?? [];
            if (count($fields) > 25) {
                $errors[] = "embeds.$index.fields more than 25";
            }
            $total += mb_strlen($title) + mb_strlen($description) + mb_strlen($footer);
            foreach ($fields as $fieldIndex => $field) {
                $name = (string) ($field['name'] ?? '');
                $value = (string) ($field['value'] ?? '');
                if ($name === '' || mb_strlen($name) > 256) {
                    $errors[] = "embeds.$index.fields.$fieldIndex.name empty or longer than 256";
                }
                if ($value === '' || mb_strlen($value) > 1024) {
                    $errors[] = "embeds.$index.fields.$fieldIndex.value empty or longer than 1024";
                }
                $total += mb_strlen($name) + mb_strlen($value);
            }
        }
        if ($total > 6000) {
            $errors[] = 'embeds longer than 6000 characters in total';
        }

        return $errors;
    }
}
