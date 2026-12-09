<?php

declare(strict_types=1);

namespace App\Notifications;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Security notice to the previous address after an account email change, so the owner
 * notices a takeover attempt. Not a catalogued template: it cannot be switched off.
 */
final class EmailAddressChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly string $maskedNewEmail;

    public readonly string $changedAt;

    public function __construct(string $newEmail, DateTimeInterface $changedAt)
    {
        $this->maskedNewEmail = self::mask($newEmail);
        $this->changedAt = Carbon::instance($changedAt)
            ->timezone((string) config('app.timezone'))
            ->format('Y-m-d H:i T');
        $this->afterCommit();
    }

    /**
     * Keeps the first character of the local part and the domain: enough for the owner to
     * recognise the address, without handing a full address to whoever reads the old inbox.
     */
    public static function mask(string $email): string
    {
        $local = Str::before($email, '@');
        $domain = Str::after($email, '@');
        if ($local === '' || $domain === '' || $domain === $email) {
            return '***';
        }

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject((string) __('notifications.email_changed.subject'))
            ->line((string) __('notifications.email_changed.line', ['email' => $this->maskedNewEmail]))
            ->line((string) __('notifications.email_changed.time', ['time' => $this->changedAt]))
            ->line((string) __('notifications.email_changed.not_you'));
    }
}
