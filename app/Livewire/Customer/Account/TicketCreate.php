<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Account;

use App\Agovena\Support\CreateTicket;
use App\Agovena\Support\TicketAttachmentPolicy;
use App\Agovena\Theme\ThemeManager;
use App\Enums\TicketPriority;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

final class TicketCreate extends Component
{
    use WithFileUploads;

    /** Identifies this rendered form so a repeated submit cannot create a second ticket. */
    #[Locked]
    public string $submissionToken = '';

    public string $subject = '';

    public string $body = '';

    public string $priority = 'normal';

    public ?int $order_id = null;

    /** @var array<int, mixed> */
    public array $attachments = [];

    public function mount(): void
    {
        $this->submissionToken = (string) Str::uuid();
    }

    public function save(CreateTicket $createTicket): void
    {
        $data = $this->validate(array_merge([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'order_id' => ['nullable', 'integer'],
        ], TicketAttachmentPolicy::validationRules()));

        /** @var Customer $customer */
        $customer = authenticated_customer();

        $claim = 'tickets.create.'.$customer->id.'.'.$this->submissionToken;
        if (! Cache::add($claim, 0, now()->addMinutes(10))) {
            $this->redirectToCreatedTicket((int) Cache::get($claim));

            return;
        }

        // Each ticket notifies staff and may store attachments, so a customer opens a few at a time.
        $throttleKey = 'ticket-create:'.$customer->id;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            Cache::forget($claim);
            $this->addError('body', __('common.too_many_attempts', ['seconds' => RateLimiter::availableIn($throttleKey)]));

            return;
        }
        RateLimiter::hit($throttleKey, 600);

        try {
            $ticket = $createTicket->handle(
                $customer,
                $data['subject'],
                $data['body'],
                TicketPriority::from($data['priority']),
                orderId: $data['order_id'],
                attachments: array_values($this->attachments),
            );
        } catch (\Throwable $exception) {
            Cache::forget($claim);

            throw $exception;
        }

        Cache::put($claim, $ticket->id, now()->addMinutes(10));

        $this->reset('attachments');
        session()->flash('status', __('customer.tickets.created'));
        $this->redirectToCreatedTicket($ticket->id);
    }

    /** A repeated submit lands on the ticket the first one created; a request still in flight stays put. */
    private function redirectToCreatedTicket(int $ticketId): void
    {
        if ($ticketId > 0) {
            $this->redirect(route('customer.tickets.show', $ticketId), navigate: true);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'subject' => __('customer.tickets.subject'),
            'body' => __('customer.tickets.message'),
            'priority' => __('customer.tickets.priority_label'),
            'order_id' => __('customer.tickets.order'),
            'attachments' => __('customer.tickets.attachments'),
            'attachments.*' => __('customer.tickets.attachment'),
        ];
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
    }

    public function render(ThemeManager $themes): View
    {
        $theme = $themes->active();
        /** @var Customer $customer */
        $customer = authenticated_customer();

        return view($theme->view('account.tickets.create'), [
            'orders' => $customer->orders()->latest()->get(['id', 'number']),
            'accountSection' => 'tickets',
            'maxAttachments' => TicketAttachmentPolicy::MAX_FILES,
            'maxKilobytes' => TicketAttachmentPolicy::MAX_KILOBYTES,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.tickets.create_title'),
            'theme' => $theme,
        ]);
    }
}
