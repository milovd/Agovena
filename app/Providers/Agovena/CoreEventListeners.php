<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Webhooks\WebhookEventSubscriber;
use App\Events\CreditNoteIssued;
use App\Events\OrderCancelled;
use App\Events\OrderCreated;
use App\Events\OrderPaid;
use App\Events\PaymentRecorded;
use App\Events\PlanChangeApplied;
use App\Events\ProductStockChanged;
use App\Events\RefundRecorded;
use App\Listeners\ApplyPlanChangeWhenOrderPaid;
use App\Listeners\AttachGuestOrdersWhenCustomerVerified;
use App\Listeners\CaptureAccountBalanceWhenOrderPaid;
use App\Listeners\DispatchBackInStockNotifications;
use App\Listeners\IssueInvoiceWhenOrderCreated;
use App\Listeners\IssueInvoiceWhenOrderPaid;
use App\Listeners\LogFailedNotification;
use App\Listeners\LogSentMail;
use App\Listeners\ReleaseAccountBalanceWhenOrderCancelled;
use App\Listeners\SendCreditNoteIssuedNotification;
use App\Listeners\SendOrderPlacedNotification;
use App\Listeners\SendPaymentRecordedNotification;
use App\Listeners\SendPlanChangeAppliedNotification;
use App\Listeners\SendRefundProcessedNotification;
use App\Listeners\SettleReferralRewardWhenOrderPaid;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Event;

/**
 * Registers the core event subscribers and listeners.
 */
final class CoreEventListeners
{
    public function register(): void
    {
        Event::subscribe(WebhookEventSubscriber::class);
        Event::listen(Registered::class, SendEmailVerificationNotification::class);
        Event::listen(Verified::class, AttachGuestOrdersWhenCustomerVerified::class);
        Event::listen(OrderCreated::class, SendOrderPlacedNotification::class);
        Event::listen(OrderCreated::class, IssueInvoiceWhenOrderCreated::class);
        Event::listen(OrderPaid::class, IssueInvoiceWhenOrderPaid::class);
        Event::listen(OrderPaid::class, ApplyPlanChangeWhenOrderPaid::class);
        Event::listen(OrderPaid::class, SettleReferralRewardWhenOrderPaid::class);
        Event::listen(OrderPaid::class, CaptureAccountBalanceWhenOrderPaid::class);
        Event::listen(OrderCancelled::class, ReleaseAccountBalanceWhenOrderCancelled::class);
        Event::listen(ProductStockChanged::class, DispatchBackInStockNotifications::class);
        Event::listen(PaymentRecorded::class, SendPaymentRecordedNotification::class);
        Event::listen(CreditNoteIssued::class, SendCreditNoteIssuedNotification::class);
        Event::listen(RefundRecorded::class, SendRefundProcessedNotification::class);
        Event::listen(PlanChangeApplied::class, SendPlanChangeAppliedNotification::class);
        Event::listen(MessageSent::class, LogSentMail::class);
        Event::listen(NotificationFailed::class, LogFailedNotification::class);
    }
}
