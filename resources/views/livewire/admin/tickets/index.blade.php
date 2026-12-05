<div class="admin-page ag-list-page c-ticket-list">
    <x-ag.page-header :heading="__('admin.tickets.title')" :lede="__('admin.tickets.lede')" />

    <x-ag.table-toolbar filters class="c-ticket-list__filters">
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline">
                <label class="ag-field__label" for="ticket-status">{{ __('common.status') }}</label>
                <select id="ticket-status" class="ag-select" wire:model.live="status">
                    <option value="">{{ __('admin.tickets.all_statuses') }}</option>
                    @foreach (\App\Enums\TicketStatus::cases() as $status)
                        <option value="{{ $status->value }}">{{ __('admin.tickets.status.'.$status->value) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-ag.table-toolbar>

    @if ($tickets->isEmpty())
        <div class="ag-empty" role="status"><p class="ag-empty__title">{{ __('admin.tickets.empty') }}</p></div>
    @else
        <div class="ag-table-wrap c-ticket-list__wrap" role="region" aria-label="{{ __('admin.tickets.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="status">
            <table class="ag-table c-ticket-list__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.tickets.subject') }}</th>
                        <th scope="col">{{ __('admin.tickets.customer') }}</th>
                        <th scope="col">{{ __('common.status') }}</th>
                        <th scope="col">{{ __('admin.tickets.assignee') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr wire:key="ticket-{{ $ticket->id }}">
                            <td class="c-ticket-list__identity">
                                <div class="c-ticket-list__identity-inner">
                                    <x-ag.icon-tile name="ticket" tone="blue" />
                                    <div class="c-ticket-list__primary">
                                        <strong class="ag-table__name">{{ $ticket->subject }}</strong>
                                        <a class="c-ticket-list__number" href="{{ route('admin.tickets.show', $ticket) }}">{{ $ticket->number }}</a>
                                    </div>
                                </div>
                            </td>
                            <td data-label="{{ __('admin.tickets.customer') }}">{{ $ticket->customer->name }}</td>
                            <td data-label="{{ __('common.status') }}">
                                <span @class([
                                    'ag-badge',
                                    'ag-badge--info' => $ticket->status->value === 'open',
                                    'ag-badge--warning' => $ticket->status->value === 'pending',
                                    'ag-badge--success' => $ticket->status->value === 'answered',
                                    'ag-badge--muted' => $ticket->status->value === 'closed',
                                ])>{{ __('admin.tickets.status.'.$ticket->status->value) }}</span>
                            </td>
                            <td data-label="{{ __('admin.tickets.assignee') }}">{{ $ticket->assignee?->name ?? __('admin.tickets.unassigned') }}</td>
                            <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                <x-ag.row-actions>
                                    <a class="ag-icon-btn" href="{{ route('admin.tickets.show', $ticket) }}" title="{{ __('common.view') }}" aria-label="{{ __('common.view') }}: {{ $ticket->subject }}"><x-ag.icon name="eye" :size="16" /></a>
                                </x-ag.row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <div class="ag-pagination">{{ $tickets->links() }}</div>
</div>
