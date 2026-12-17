<span @class([
    'ag-badge',
    'ag-badge--success' => $delivery->status === 'delivered',
    'ag-badge--warning' => in_array($delivery->status, ['queued', 'in_progress', 'retrying'], true),
    'ag-badge--danger' => in_array($delivery->status, ['dead_letter', 'failed'], true),
    'ag-badge--muted' => ! in_array($delivery->status, ['delivered', 'queued', 'in_progress', 'retrying', 'dead_letter', 'failed'], true),
])>{{ \Illuminate\Support\Facades\Lang::has('admin.webhooks.delivery_statuses.'.$delivery->status) ? __('admin.webhooks.delivery_statuses.'.$delivery->status) : $delivery->status }}</span>
