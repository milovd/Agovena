<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Settings;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\SettingsField;
use App\Agovena\Admin\SettingsGroup;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Mail\ApplyMailSettings;
use App\Agovena\Media\ImageVariants;
use App\Agovena\Media\PublicMedia;
use App\Agovena\Settings\SettingsFieldRules;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Currency;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

final class Hub extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    #[Url(as: 'tab')]
    public string $tab = '';

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, mixed> */
    public array $uploads = [];

    /**
     * Which password fields already hold a stored secret. Secrets themselves are never
     * hydrated into $values, so they never reach the browser.
     *
     * @var array<string, bool>
     */
    #[Locked]
    public array $configuredSecrets = [];

    /** @var array<string, bool> Password fields the user asked to clear on save. */
    public array $clearSecrets = [];

    public bool $useLogoAsFavicon = true;

    public function mount(AdminRegistrar $admin): void
    {
        $this->authorize('settings.view');

        $groups = $this->accessibleGroups($admin);
        if ($groups->isEmpty()) {
            return;
        }

        if ($this->tab === '' || $groups->firstWhere('id', $this->tab) === null) {
            $this->tab = (string) $groups->first()->id;
        }

        $this->loadActiveGroup($admin);
    }

    public function updatedTab(): void
    {
        $admin = app(AdminRegistrar::class);
        $groups = $this->accessibleGroups($admin);
        if ($groups->firstWhere('id', $this->tab) === null) {
            $this->tab = $groups->isEmpty() ? '' : (string) $groups->first()->id;
        }

        $this->resetValidation();
        $this->uploads = [];
        $this->loadActiveGroup($admin);
    }

    public function save(AdminRegistrar $admin, SettingsRepository $settings): void
    {
        $this->authorize('settings.update');

        $definition = $admin->settingsGroupById($this->tab);
        abort_if($definition === null, 404);
        abort_if($definition->href !== null, 404);

        $fields = $admin->settingsFieldsFor($this->tab);
        $rules = [];
        foreach ($fields as $field) {
            $rules['values.'.$field->key] = $this->rulesFor($field);
            if ($field->type === 'image') {
                $rules['uploads.'.$field->key] = ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,gif', 'max:2048'];
            }
        }

        $this->validate($rules);

        $before = [];
        $after = [];
        $encrypted = [];
        foreach ($fields as $field) {
            if ($field->type === 'image') {
                $upload = $this->uploads[$field->key] ?? null;
                if ($upload !== null) {
                    $path = $upload->store('branding', 'public');
                    $previous = $settings->get($field->group, $field->key);
                    $settings->set($field->group, $field->key, $path);
                    if ($previous !== $path) {
                        $before[$field->key] = $previous;
                        $after[$field->key] = $path;
                    }
                    if (is_string($path)) {
                        app(ImageVariants::class)->queue($path);
                    }
                    if (is_string($previous) && $previous !== '' && $previous !== $path) {
                        PublicMedia::delete($previous);
                    }
                    $this->values[$field->key] = $path;
                    unset($this->uploads[$field->key]);

                    if ($field->key === 'logo_path' && $this->useLogoAsFavicon) {
                        $this->applyLogoPathAsFavicon($settings, $path);
                    }
                }

                continue;
            }

            if ($field->type === 'password') {
                if ($this->saveSecret($settings, $field)) {
                    $encrypted[] = $field->key;
                }

                continue;
            }

            $value = app(SettingsFieldRules::class)->cast($field, $this->values[$field->key] ?? $field->default);
            $previous = $settings->get($field->group, $field->key, $field->default);
            $settings->set($field->group, $field->key, $value);
            if ($previous !== $value) {
                $before[$field->key] = $previous;
                $after[$field->key] = $value;
            }
        }

        if ($this->tab === 'branding' && $this->useLogoAsFavicon && filled($this->values['logo_path'] ?? null) && empty($this->uploads['logo_path'])) {
            $this->applyLogoPathAsFavicon($settings, (string) $this->values['logo_path']);
        }

        if ($this->tab === 'mail') {
            app(ApplyMailSettings::class)();
        }

        if ($before !== [] || $encrypted !== []) {
            // Same entry as the management API writes; secrets are named, never stored.
            app(AuditLogger::class)->log('settings.updated', null, [
                'group' => $definition->id,
                'source' => 'admin',
                'encrypted' => $encrypted,
            ], $before, $after);
        }

        session()->flash('status', __('admin.settings.saved', ['group' => __($definition->label)]));
    }

    /**
     * Empty input keeps the stored secret; only the explicit clear option removes it.
     */
    private function saveSecret(SettingsRepository $settings, SettingsField $field): bool
    {
        $value = $this->values[$field->key] ?? '';
        $value = is_string($value) ? trim($value) : '';
        $changed = false;

        if ($this->clearSecrets[$field->key] ?? false) {
            $changed = $this->configuredSecrets[$field->key] ?? false;
            $settings->setSecret($field->group, $field->key, null);
        } elseif ($value !== '') {
            $changed = true;
            $settings->setSecret($field->group, $field->key, $value);
        }

        $this->values[$field->key] = '';
        $this->clearSecrets[$field->key] = false;
        $this->configuredSecrets[$field->key] = $settings->getSecret($field->group, $field->key) !== null;

        return $changed;
    }

    public function useCurrentLogoAsFavicon(SettingsRepository $settings): void
    {
        $this->authorize('settings.update');
        $logo = $settings->get('branding', 'logo_path');
        abort_if(! is_string($logo) || $logo === '', 422);
        $this->applyLogoPathAsFavicon($settings, $logo);
        $this->useLogoAsFavicon = true;
        session()->flash('status', __('admin.settings.favicon_updated'));
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('settings.view');
        $groups = $this->accessibleGroups($admin);
        $active = $groups->firstWhere('id', $this->tab);

        $currencyOptions = Currency::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['code', 'name', 'prefix', 'suffix']);

        $tabs = $groups
            ->filter(fn (SettingsGroup $group): bool => $group->href === null)
            ->mapWithKeys(fn (SettingsGroup $group): array => [$group->id => __($group->label)])
            ->all();

        $externalGroups = $groups
            ->filter(fn (SettingsGroup $group): bool => $group->href !== null)
            ->values();

        return view('livewire.admin.settings.hub', [
            'groups' => $groups,
            'tabs' => $tabs,
            'externalGroups' => $externalGroups,
            'groupDefinition' => $active,
            'fields' => $active !== null && $active->href === null
                ? $admin->settingsFieldsFor($this->tab)
                : [],
            'canUpdate' => auth()->user()?->can('settings.update') ?? false,
            'currencyOptions' => $currencyOptions,
        ])->layout('layouts.admin', [
            'title' => __('admin.nav.store_settings'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * @return Collection<int, SettingsGroup>
     */
    private function accessibleGroups(AdminRegistrar $admin): Collection
    {
        $staff = auth()->user();

        return collect($admin->settingsGroups())
            ->filter(function (SettingsGroup $group) use ($staff): bool {
                return $group->permission === null
                    || ($staff !== null && $staff->can($group->permission));
            })
            ->values();
    }

    private function loadActiveGroup(AdminRegistrar $admin): void
    {
        if ($this->tab === '') {
            $this->values = [];

            return;
        }

        $definition = $admin->settingsGroupById($this->tab);
        if ($definition === null || $definition->href !== null) {
            $this->values = [];

            return;
        }

        $repo = app(SettingsRepository::class);
        $this->values = [];
        $this->configuredSecrets = [];
        $this->clearSecrets = [];
        foreach ($admin->settingsFieldsFor($this->tab) as $field) {
            if ($field->type === 'password') {
                $this->values[$field->key] = '';
                $this->configuredSecrets[$field->key] = $repo->getSecret($field->group, $field->key) !== null;

                continue;
            }

            $stored = $repo->get($field->group, $field->key, $field->default);
            $this->values[$field->key] = $this->normalizeForForm($field, $stored);
        }

        if ($this->tab === 'branding') {
            $favicon = $this->values['favicon_path'] ?? null;
            $logo = $this->values['logo_path'] ?? null;
            $this->useLogoAsFavicon = blank($favicon) || $favicon === $logo;
        }
    }

    /** @return list<mixed> */
    private function rulesFor(SettingsField $field): array
    {
        return app(SettingsFieldRules::class)->rules($field);
    }

    private function normalizeForForm(SettingsField $field, mixed $stored): mixed
    {
        if ($field->type === 'boolean') {
            if ($stored === null) {
                return (bool) $field->default;
            }

            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        if (in_array($field->type, ['integer', 'percentage'], true)) {
            if ($stored === null) {
                return (int) $field->default;
            }

            return (int) $stored;
        }

        if ($stored === null) {
            return $field->default;
        }

        return $stored;
    }

    private function applyLogoPathAsFavicon(SettingsRepository $settings, string $logoPath): void
    {
        $settings->set('branding', 'favicon_path', $logoPath);
        $this->values['favicon_path'] = $logoPath;
    }
}
