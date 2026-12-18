<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Webhooks;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Webhooks\DeliverWebhook;
use App\Agovena\Webhooks\WebhookEndpointRules;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookEventDefinition;
use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookUrlValidator;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public const DELIVERY_STATUSES = ['queued', 'in_progress', 'retrying', 'delivered', 'dead_letter', 'skipped'];

    public string $name = '';

    public string $destination = 'http';

    public string $url = '';

    public string $secret = '';

    /** @var list<string> */
    public array $events = [];

    public bool $allEvents = false;

    public bool $includePersonalData = false;

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $endpointSearch = '';

    public string $deliverySearch = '';

    public string $deliveryEndpoint = '';

    public string $deliveryStatus = '';

    public function updatedEndpointSearch(): void
    {
        $this->resetPage('endpointsPage');
    }

    public function updatedDeliverySearch(): void
    {
        $this->resetPage('deliveriesPage');
    }

    public function updatedDeliveryEndpoint(): void
    {
        $this->resetPage('deliveriesPage');
    }

    public function updatedDeliveryStatus(): void
    {
        $this->resetPage('deliveriesPage');
    }

    public function mount(WebhookEventCatalog $catalog): void
    {
        $this->authorize('webhooks.view');
        $this->events = $this->defaultEvents($catalog);
    }

    public function save(WebhookEventCatalog $catalog, AuditLogger $audit): void
    {
        $this->authorize('webhooks.manage');

        $endpoint = $this->editingId !== null ? WebhookEndpoint::query()->findOrFail($this->editingId) : null;
        $rules = new WebhookEndpointRules($catalog);

        $data = $this->validate(
            $rules->livewire($endpoint, $this->allEvents, $this->destination),
            [],
            $rules->attributes(),
        );

        // The stored URL never reaches the browser: an empty field while editing keeps it.
        $url = (string) ($data['url'] ?? '');
        if ($url === '' && $endpoint !== null) {
            $url = $endpoint->url;
            if ($data['destination'] === 'discord' && ! WebhookEndpointRules::isDiscordWebhookUrl($url)) {
                $this->addError('url', __('admin.webhooks.validation_discord_url'));

                return;
            }
        }

        if (! WebhookUrlValidator::isAllowed($url)) {
            $this->addError('url', __('admin.webhooks.validation_url'));

            return;
        }

        $events = $this->allEvents ? [WebhookEventCatalog::ALL] : $rules->normaliseEvents($data['events'] ?? []);
        $secret = (string) ($data['secret'] ?? '');

        if ($endpoint !== null) {
            $before = $this->auditState($endpoint);
            $endpoint->name = $data['name'];
            $endpoint->destination = $data['destination'];
            $endpoint->url = $url;
            $endpoint->events = $events;
            $endpoint->include_personal_data = $this->includePersonalData;
            if ($secret !== '') {
                $endpoint->secret = $secret;
            }
            $endpoint->save();
            $audit->logChange('webhook.endpoint_updated', $endpoint, $before, $this->auditState($endpoint));
            session()->flash('status', __('admin.webhooks.updated'));
        } else {
            $endpoint = WebhookEndpoint::query()->create([
                'name' => $data['name'],
                'destination' => $data['destination'],
                'url' => $url,
                // Discord does not check signatures, so its secret may be left blank.
                'secret' => $secret !== '' ? $secret : Str::random(48),
                'events' => $events,
                'include_personal_data' => $this->includePersonalData,
                'active' => true,
            ]);
            $audit->log('webhook.endpoint_created', $endpoint, $this->auditState($endpoint));
            session()->flash('status', __('admin.webhooks.created'));
        }

        $this->resetForm($catalog);
    }

    /** The page header button opens the form, or closes it again (also while an endpoint is being edited). */
    public function toggleForm(WebhookEventCatalog $catalog): void
    {
        $this->authorize('webhooks.manage');

        if ($this->showForm) {
            $this->resetForm($catalog);

            return;
        }

        $this->resetForm($catalog);
        $this->showForm = true;
    }

    public function edit(int $id, WebhookEventCatalog $catalog): void
    {
        $this->authorize('webhooks.manage');
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $this->resetValidation();
        $this->showForm = true;
        $this->editingId = $endpoint->id;
        $this->name = $endpoint->name;
        $this->destination = $endpoint->destination ?? 'http';
        $this->url = '';
        $this->secret = '';
        $stored = $endpoint->events ?? [];
        $this->allEvents = in_array(WebhookEventCatalog::ALL, $stored, true);
        $this->events = $this->allEvents ? $catalog->all() : $stored;
        $this->includePersonalData = (bool) $endpoint->include_personal_data;
    }

    public function cancelEdit(WebhookEventCatalog $catalog): void
    {
        $this->authorize('webhooks.manage');
        $this->resetForm($catalog);
    }

    public function toggleActive(int $id, AuditLogger $audit): void
    {
        $this->authorize('webhooks.manage');
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $endpoint->active = ! $endpoint->active;
        $endpoint->save();
        $audit->log('webhook.endpoint_'.($endpoint->active ? 'enabled' : 'disabled'), $endpoint, [
            'active' => $endpoint->active,
        ]);
    }

    public function deleteEndpoint(int $id, AuditLogger $audit): void
    {
        $this->authorize('webhooks.manage');
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $audit->log('webhook.endpoint_deleted', $endpoint, [
            'name' => $endpoint->name,
        ]);
        $endpoint->delete();
        if ($this->deliveryEndpoint === (string) $id) {
            $this->deliveryEndpoint = '';
        }
    }

    /**
     * Send a test message right away, also to a disabled webhook, and report how it went.
     */
    public function sendTest(int $id, WebhookEventPublisher $publisher, AuditLogger $audit): void
    {
        $this->authorize('webhooks.manage');
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $delivery = $publisher->sendTest($endpoint);
        $audit->log('webhook.test_sent', $endpoint, [
            'delivery_id' => $delivery->delivery_id,
            'status' => $delivery->status,
        ]);

        $this->deliveryEndpoint = (string) $endpoint->id;
        $this->deliveryStatus = '';
        $this->resetPage('deliveriesPage');

        match ($delivery->status) {
            'delivered' => session()->flash('status', __('admin.webhooks.test_delivered', ['name' => $endpoint->name])),
            'queued', 'in_progress' => session()->flash('status', __('admin.webhooks.test_queued', ['name' => $endpoint->name])),
            default => $this->addError('delivery', __('admin.webhooks.test_failed', [
                'name' => $endpoint->name,
                'reason' => $delivery->response_status !== null ? 'HTTP '.$delivery->response_status : (string) ($delivery->failure_code ?? $delivery->status),
            ])),
        };
    }

    public function retryDelivery(int $id, AuditLogger $audit): void
    {
        $this->authorize('webhooks.manage');
        $delivery = WebhookDelivery::query()->with('endpoint')->findOrFail($id);
        if ($delivery->endpoint === null || ! $delivery->endpoint->active) {
            $this->addError('delivery', __('admin.webhooks.retry_inactive'));

            return;
        }
        if (! in_array($delivery->status, ['retrying', 'dead_letter', 'failed'], true)) {
            return;
        }

        $delivery->update([
            'status' => 'queued',
            'last_error' => null,
            'failure_code' => null,
            'failed_at' => null,
            'dead_lettered_at' => null,
            'next_attempt_at' => null,
        ]);
        DeliverWebhook::dispatch($delivery->id);
        $audit->log('webhook.delivery_retried', $delivery, [
            'delivery_id' => $delivery->delivery_id,
            'event_type' => $delivery->event_type,
        ]);
    }

    public function render(AdminRegistrar $admin, WebhookEventCatalog $catalog): View
    {
        $this->authorize('webhooks.view');

        $endpointQuery = WebhookEndpoint::query()->withCount('deliveries')->with('latestDelivery')->latest('id');
        if (($term = trim($this->endpointSearch)) !== '') {
            $endpointQuery->where('name', 'like', '%'.$term.'%');
        }
        $endpoints = $endpointQuery->paginate(20, ['*'], 'endpointsPage');
        if ($endpoints->isEmpty() && $endpoints->total() > 0) {
            $this->setPage($endpoints->lastPage(), 'endpointsPage');
            $endpoints = $endpointQuery->paginate(20, ['*'], 'endpointsPage');
        }

        $deliveryQuery = WebhookDelivery::query()->with('endpoint')->latest('id');
        if (($term = trim($this->deliverySearch)) !== '') {
            $deliveryQuery->where(static fn ($query) => $query->where('delivery_id', 'like', '%'.$term.'%')
                ->orWhere('event_type', 'like', '%'.$term.'%')
                ->orWhereHas('endpoint', static fn ($endpoint) => $endpoint->where('name', 'like', '%'.$term.'%')));
        }
        if (ctype_digit($this->deliveryEndpoint)) {
            $deliveryQuery->where('webhook_endpoint_id', (int) $this->deliveryEndpoint);
        }
        if (in_array($this->deliveryStatus, self::DELIVERY_STATUSES, true)) {
            $deliveryQuery->where('status', $this->deliveryStatus);
        }
        $deliveries = $deliveryQuery->paginate(20, ['*'], 'deliveriesPage');
        if ($deliveries->isEmpty() && $deliveries->total() > 0) {
            $this->setPage($deliveries->lastPage(), 'deliveriesPage');
            $deliveries = $deliveryQuery->paginate(20, ['*'], 'deliveriesPage');
        }

        return view('livewire.admin.webhooks.index', [
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'eventGroups' => $catalog->groups(),
            'catalog' => $catalog,
            'subscribableCount' => count($catalog->all()),
            'endpointOptions' => WebhookEndpoint::query()->orderBy('name')->pluck('name', 'id'),
            'deliveryStatuses' => self::DELIVERY_STATUSES,
            'deliveryFiltering' => trim($this->deliverySearch) !== '' || $this->deliveryEndpoint !== '' || $this->deliveryStatus !== '',
            'editingUrl' => $this->editingId !== null ? WebhookEndpoint::query()->find($this->editingId)?->maskedUrl() : null,
        ])->layout('layouts.admin', [
            'title' => __('admin.webhooks.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /** @return array<string, mixed> */
    private function auditState(WebhookEndpoint $endpoint): array
    {
        return [
            'name' => $endpoint->name,
            'destination' => $endpoint->destination,
            'events' => $endpoint->events,
            'include_personal_data' => (bool) $endpoint->include_personal_data,
            'active' => (bool) $endpoint->active,
        ];
    }

    private function resetForm(WebhookEventCatalog $catalog): void
    {
        $this->reset(['name', 'destination', 'url', 'secret', 'editingId', 'showForm', 'allEvents', 'includePersonalData']);
        $this->events = $this->defaultEvents($catalog);
        $this->resetValidation();
    }

    /**
     * A new webhook starts with the order events only: with dozens of events, everything
     * selected would flood a channel and send more than most receivers need.
     *
     * @return list<string>
     */
    private function defaultEvents(WebhookEventCatalog $catalog): array
    {
        $orders = $catalog->groups()['orders']['events'] ?? [];

        return array_map(static fn (WebhookEventDefinition $definition): string => $definition->name, $orders);
    }
}
