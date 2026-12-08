<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Notifications;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Notifications\NotificationTemplateCatalog;
use App\Models\NotificationTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Index extends Component
{
    use AuthorizesRequests;

    private const MAX_SELECTION = 500;

    public string $search = '';

    /** '' for every template, 'customized' or 'default'. */
    public string $source = '';

    public ?string $confirmingRemove = null;

    /** @var array<int, mixed> */
    public array $selectedKeys = [];

    /** @var array{reset: int, unchanged: int, skipped: int}|null */
    #[Locked]
    public ?array $bulkResult = null;

    public function mount(): void
    {
        $this->authorize('notifications.view');
    }

    public function updatedSearch(): void
    {
        $this->selectedKeys = [];
    }

    public function updatedSource(): void
    {
        if (! in_array($this->source, ['', 'customized', 'default'], true)) {
            $this->source = '';
        }
        $this->selectedKeys = [];
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->source = '';
        $this->selectedKeys = [];
    }

    public function confirmRemove(string $key, NotificationTemplateCatalog $catalog): void
    {
        $this->authorize('notifications.manage');
        abort_unless($catalog->find($key) !== null, 404);

        $this->confirmingRemove = $key;
    }

    public function cancelRemove(): void
    {
        $this->confirmingRemove = null;
    }

    public function remove(NotificationTemplateCatalog $catalog): void
    {
        $this->authorize('notifications.manage');

        if ($this->confirmingRemove === null) {
            return;
        }

        abort_unless($catalog->find($this->confirmingRemove) !== null, 404);

        NotificationTemplate::query()
            ->where('key', $this->confirmingRemove)
            ->delete();

        session()->flash('status', __('admin.notifications.removed'));
        $this->confirmingRemove = null;
    }

    /**
     * Bulk counterpart of remove(): drops the custom override of every selected catalog
     * template, so those events fall back to their default content and channels.
     */
    public function bulkResetTemplates(NotificationTemplateCatalog $catalog): void
    {
        $this->authorize('notifications.manage');

        // Check the raw count before deduplicating hostile Livewire state.
        if (count($this->selectedKeys) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedKeys' => __('admin.notifications.bulk_empty')]);
        }
        $requested = array_values(array_unique(array_filter(array_map(
            static fn (mixed $key): string => is_string($key) ? $key : '',
            $this->selectedKeys,
        ))));
        if ($requested === []) {
            throw ValidationException::withMessages(['selectedKeys' => __('admin.notifications.bulk_empty')]);
        }

        $known = array_values(array_filter($requested, static fn (string $key): bool => $catalog->find($key) !== null));
        $reset = $known === [] ? 0 : (int) NotificationTemplate::query()->whereIn('key', $known)->delete();

        $this->selectedKeys = [];
        $this->bulkResult = [
            'reset' => $reset,
            'unchanged' => count($known) - $reset,
            'skipped' => count($requested) - count($known),
        ];
    }

    public function render(AdminRegistrar $admin, NotificationTemplateCatalog $catalog): View
    {
        $this->authorize('notifications.view');
        $allDefinitions = $catalog->all();
        $customizedKeys = NotificationTemplate::query()->pluck('key')->all();
        $term = mb_strtolower(trim($this->search));
        $definitions = array_values(array_filter($allDefinitions, function ($definition) use ($term, $customizedKeys): bool {
            if ($term !== '' && ! Str::contains(mb_strtolower($definition->key.' '.__($definition->label)), $term)) {
                return false;
            }
            $customized = in_array($definition->key, $customizedKeys, true);

            return match ($this->source) {
                'customized' => $customized,
                'default' => ! $customized,
                default => true,
            };
        }));
        $templates = NotificationTemplate::query()
            ->whereIn('key', array_map(static fn ($definition): string => $definition->key, $definitions))
            ->get()
            ->keyBy('key');

        return view('livewire.admin.notifications.index', [
            'definitions' => $definitions,
            'hasDefinitions' => $allDefinitions !== [],
            'templates' => $templates,
            'confirmingDefinition' => $this->confirmingRemove === null
                ? null
                : $catalog->find($this->confirmingRemove),
        ])->layout('layouts.admin', [
            'title' => __('admin.notifications.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
