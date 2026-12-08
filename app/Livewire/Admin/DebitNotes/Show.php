<?php

declare(strict_types=1);

namespace App\Livewire\Admin\DebitNotes;

use App\Agovena\Admin\AdminRegistrar;
use App\Models\DebitNote;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

final class Show extends Component
{
    use AuthorizesRequests;

    public DebitNote $debitNote;

    public function mount(DebitNote $debitNote): void
    {
        $this->authorize('invoices.view');
        $this->debitNote = $debitNote->load(['items', 'invoice', 'order', 'creator']);
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('invoices.view');

        return view('livewire.admin.debit-notes.show', [
            'debitNote' => $this->debitNote,
        ])->layout('layouts.admin', [
            'title' => __('admin.debit_notes.show_title', ['number' => $this->debitNote->number]),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
