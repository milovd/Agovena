<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Agovena\Auth\TwoFactorThrottle;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security notice when wrong two-factor codes for an account hit the limit: whoever entered
 * them got past the password. Not a catalogued template: it cannot be switched off.
 */
final class TwoFactorAttemptsLimited extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly string $occurredAt;

    public function __construct(CarbonInterface $occurredAt)
    {
        $this->occurredAt = $occurredAt->copy()->timezone((string) config('app.timezone'))->format('Y-m-d H:i T');
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject((string) __('notifications.two_factor_attempts_limited.subject'))
            ->line((string) __('notifications.two_factor_attempts_limited.line', [
                'minutes' => intdiv(TwoFactorThrottle::ACCOUNT_DECAY, 60),
            ]))
            ->line((string) __('notifications.two_factor_attempts_limited.time', ['time' => $this->occurredAt]))
            ->line((string) __('notifications.two_factor_attempts_limited.advice'))
            ->action((string) __('notifications.two_factor_attempts_limited.action'), route('customer.security'));
    }
}
