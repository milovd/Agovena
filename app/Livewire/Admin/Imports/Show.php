<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Imports;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Imports\Contracts\ImportSource;
use App\Agovena\Imports\Platform\ProcessSourceImport;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportConnectionField;
use App\Agovena\Imports\Sources\ImportSources;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\Product;
use App\Models\SourceImport;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/**
 * One import session: connection, dry-run with mapping, import, report and rollback. Starting
 * the import and rolling it back ask for the password. Secret connection fields are never sent
 * back to the browser.
 */
final class Show extends Component
{
    use AuthorizesRequests;
    use RequiresRecentPassword;

    /** Agovena products offered in the product mapping. */
    private const MAPPABLE_PRODUCTS = 1000;

    #[Locked]
    public int $importId;

    /** @var array<string, string> */
    public array $connection = [];

    public string $existingCustomers = 'skip';

    public string $invoicePrefix = '';

    public bool $takeOverRenewals = false;

    /** @var array<string, string> */
    public array $productLinks = [];

    public function mount(SourceImport $import): void
    {
        $this->authorize('imports.manage');
        $this->importId = (int) $import->id;
        $this->fillOptions($import);
        $source = app(ImportSources::class)->get((string) $import->source);
        if ($source !== null) {
            $this->fillConnection($import, $source);
        }
    }

    public function saveConnection(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        $source = $this->source($import);

        $rules = [];
        $labels = [];
        $stored = $import->hasConnection() ? ($import->connection_details ?? []) : [];
        foreach ($source->connectionFields() as $field) {
            $keepSecret = $field->isSecret() && ($this->connection[$field->key] ?? '') === '' && isset($stored[$field->key]);
            $rules['connection.'.$field->key] = [
                $field->required && ! $keepSecret ? 'required' : 'nullable',
                'string',
                'max:'.$field->maxLength,
                ...($field->type === 'number' ? ['regex:/\A\d{1,10}\z/'] : []),
            ];
            $labels['connection.'.$field->key] = __($field->label);
        }
        $this->validate($rules, [], $labels);

        $values = [];
        foreach ($source->connectionFields() as $field) {
            $value = trim((string) ($this->connection[$field->key] ?? ''));
            if ($field->isSecret() && $value === '' && isset($stored[$field->key])) {
                $value = (string) $stored[$field->key];
            }
            $values[$field->key] = $value;
        }

        try {
            $manager->saveConnection($import, $values);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['import' => $exception->getMessage()]);
        }
        $this->clearSecrets($source);
        $manager->testConnection($import);
    }

    public function testConnection(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $manager->testConnection($this->import());
    }

    public function forgetConnection(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        if ($import->isBusy()) {
            throw ValidationException::withMessages(['import' => __('imports.errors.wrong_step')]);
        }
        $manager->forgetConnection($import);
        $this->clearSecrets($this->source($import));
        session()->flash('status', __('imports.connection.forgotten'));
    }

    public function runPreview(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        if (! $import->hasConnection()) {
            throw ValidationException::withMessages(['import' => __('imports.errors.connection_missing')]);
        }
        if (! $manager->claim($import, [SourceImport::DRAFT, SourceImport::PREVIEWED], SourceImport::PREVIEWING)) {
            throw ValidationException::withMessages(['import' => __('imports.errors.wrong_step')]);
        }

        ProcessSourceImport::dispatch($import->id, 'preview');
    }

    public function saveMapping(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        $validated = $this->validate([
            'existingCustomers' => ['required', Rule::in(['skip', 'link'])],
            'invoicePrefix' => ['nullable', 'string', 'max:16', 'regex:/\A[A-Za-z0-9_\/-]*\z/'],
            'takeOverRenewals' => ['boolean'],
            'productLinks' => ['array', 'max:500'],
            'productLinks.*' => ['nullable', 'integer', Rule::exists('products', 'id')],
        ], [], [
            'existingCustomers' => __('imports.mapping.existing_customers'),
            'invoicePrefix' => __('imports.mapping.invoice_prefix'),
            'productLinks.*' => __('imports.mapping.target_product'),
        ]);

        $sourceProducts = array_column($import->preview['products'] ?? [], 'id');
        $links = [];
        foreach ($validated['productLinks'] ?? [] as $sourceId => $productId) {
            if (in_array((string) $sourceId, array_map('strval', $sourceProducts), true) && filled($productId)) {
                $links[(string) $sourceId] = (int) $productId;
            }
        }

        try {
            $manager->saveOptions($import, [
                'existing_customers' => $validated['existingCustomers'],
                'invoice_prefix' => (string) ($validated['invoicePrefix'] ?? ''),
                'take_over_renewals' => (bool) $validated['takeOverRenewals'],
                'product_links' => $links,
            ]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['import' => $exception->getMessage()]);
        }

        $this->runPreview($manager);
    }

    public function startImport(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        if (! $this->requireRecentPassword('startImport')) {
            return;
        }

        $import = $this->import();
        if (! $import->hasConnection() || ! $manager->claim($import, [SourceImport::PREVIEWED], SourceImport::RUNNING)) {
            throw ValidationException::withMessages(['import' => __('imports.errors.wrong_step')]);
        }

        ProcessSourceImport::dispatch($import->id, 'execute');
    }

    public function rollBack(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        if (! $this->requireRecentPassword('rollBack')) {
            return;
        }

        $import = $this->import();
        if (! $import->runs()->where('mode', 'execute')->exists()
            || ! $manager->claim($import, [SourceImport::COMPLETED, SourceImport::FAILED], SourceImport::ROLLING_BACK)) {
            throw ValidationException::withMessages(['import' => __('imports.errors.wrong_step')]);
        }

        ProcessSourceImport::dispatch($import->id, 'rollback');
    }

    public function startDelta(SourceImportManager $manager): void
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        $user = Auth::user();

        try {
            $next = $manager->start((string) $import->source, $user instanceof User ? $user : null);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['import' => $exception->getMessage()]);
        }
        $manager->saveOptions($next, [...($import->options ?? []), 'take_over_renewals' => (bool) $import->option('take_over_renewals', false)]);

        $this->redirectRoute('admin.imports.show', ['import' => $next->id], navigate: true);
    }

    public function render(AdminRegistrar $admin, ImportSources $sources): View
    {
        $this->authorize('imports.manage');
        $import = $this->import();
        $source = $sources->get((string) $import->source);
        $preview = $import->preview ?? null;

        return view('livewire.admin.imports.show', [
            'import' => $import,
            'source' => $source,
            'fields' => $source?->connectionFields() ?? [],
            'storedSecrets' => $this->storedSecretKeys($import, $source),
            'check' => $import->progress['check'] ?? null,
            'preview' => is_array($preview) && isset($preview['totals']) ? $preview : null,
            'result' => $import->result,
            'progress' => $import->status === SourceImport::RUNNING ? $import->progress : null,
            'hasExecuted' => $import->runs()->where('mode', 'execute')->exists(),
            'agovenaProducts' => $preview !== null && ($preview['products'] ?? []) !== []
                ? Product::query()->orderBy('name')->limit(self::MAPPABLE_PRODUCTS)->pluck('name', 'id')->all()
                : [],
        ])->layout('layouts.admin', [
            'title' => __('imports.show_title', ['source' => $source?->label() ?? $import->source]),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    private function import(): SourceImport
    {
        return SourceImport::query()->findOrFail($this->importId);
    }

    private function source(SourceImport $import): ImportSource
    {
        return app(ImportSources::class)->get((string) $import->source)
            ?? throw ValidationException::withMessages(['import' => __('imports.errors.source_unavailable')]);
    }

    private function fillOptions(SourceImport $import): void
    {
        $this->existingCustomers = $import->option('existing_customers', 'skip') === 'link' ? 'link' : 'skip';
        $this->invoicePrefix = (string) $import->option('invoice_prefix', '');
        $this->takeOverRenewals = (bool) $import->option('take_over_renewals', false);
        $links = $import->option('product_links', []);
        $this->productLinks = is_array($links)
            ? array_map('strval', array_filter($links, static fn (mixed $id): bool => is_int($id) || ctype_digit((string) $id)))
            : [];
    }

    private function fillConnection(SourceImport $import, ImportSource $source): void
    {
        $stored = $import->hasConnection() ? ($import->connection_details ?? []) : [];
        foreach ($source->connectionFields() as $field) {
            $this->connection[$field->key] = $field->isSecret() ? '' : (string) ($stored[$field->key] ?? $field->default);
        }
    }

    private function clearSecrets(ImportSource $source): void
    {
        foreach ($source->connectionFields() as $field) {
            if ($field->isSecret()) {
                $this->connection[$field->key] = '';
            }
        }
    }

    /** @return list<string> */
    private function storedSecretKeys(SourceImport $import, ?ImportSource $source): array
    {
        if ($source === null || ! $import->hasConnection()) {
            return [];
        }
        $stored = $import->connection_details ?? [];

        return array_values(array_map(
            static fn (ImportConnectionField $field): string => $field->key,
            array_filter($source->connectionFields(), static fn (ImportConnectionField $field): bool => $field->isSecret() && ($stored[$field->key] ?? '') !== ''),
        ));
    }
}
