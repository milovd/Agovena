<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Imports;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Models\SourceImport;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

final class Index extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public function mount(): void
    {
        $this->authorize('imports.manage');
    }

    public function start(string $source, SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $user = Auth::user();

        try {
            $import = $manager->start($source, $user instanceof User ? $user : null);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['source' => $exception->getMessage()]);
        }

        $this->redirectRoute('admin.imports.show', ['import' => $import->id], navigate: true);
    }

    public function render(AdminRegistrar $admin, ImportSources $sources): View
    {
        $this->authorize('imports.manage');

        $labels = [];
        foreach ($sources->all() as $source) {
            $labels[$source->id()] = $source->label();
        }

        return view('livewire.admin.imports.index', [
            'sources' => $sources->all(),
            'sourceLabels' => $labels,
            'imports' => SourceImport::query()->with('creator')->latest('id')->paginate(20),
        ])->layout('layouts.admin', [
            'title' => __('imports.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
