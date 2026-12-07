<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Api\ApiTokenAbilities;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Security notice to the token owner when a token gains sensitive access, so a token issued
 * from a hijacked session is noticed. Not a catalogued template: it cannot be switched off.
 */
final class SensitiveApiTokenIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly string $tokenName;

    /** @var list<string> */
    public readonly array $sensitiveAbilities;

    public readonly ?string $expiresOn;

    public function __construct(PersonalAccessToken $token, public readonly ?string $ip)
    {
        $abilities = is_array($token->abilities) ? $token->abilities : [];
        $this->tokenName = (string) $token->name;
        $this->sensitiveAbilities = array_values(array_filter(
            $abilities,
            static fn (mixed $ability): bool => is_string($ability) && AdminApiAbilities::isSensitive($ability),
        ));
        $this->expiresOn = $token->expires_at?->timezone(config('app.timezone'))->format('Y-m-d');
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $access = in_array(ApiTokenAbilities::ALL, $this->sensitiveAbilities, true)
            ? (string) __('admin.api_tokens.full_access')
            : implode(', ', $this->sensitiveAbilities);

        $message = (new MailMessage)
            ->subject((string) __('notifications.sensitive_api_token.subject', ['token' => $this->tokenName]))
            ->line((string) __('notifications.sensitive_api_token.line', ['token' => $this->tokenName]))
            ->line((string) __('notifications.sensitive_api_token.access', ['access' => $access]))
            ->line((string) __('notifications.sensitive_api_token.expires', ['date' => (string) $this->expiresOn]));
        if (filled($this->ip)) {
            $message->line((string) __('notifications.sensitive_api_token.ip', ['ip' => $this->ip]));
        }

        return $message
            ->line((string) __('notifications.sensitive_api_token.not_you'))
            ->action((string) __('notifications.sensitive_api_token.action'), route('admin.api-tokens'));
    }
}
