<?php

declare(strict_types=1);

namespace App\Livewire\Admin\System;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Api\ApiIpAllowlist;
use App\Agovena\Api\ApiPermissionMatrix;
use App\Agovena\Api\ApiTokenAbilities;
use App\Agovena\Api\ApiTokenExpiry;
use App\Agovena\Audit\AuditLogger;
use App\Livewire\Concerns\ManagesPersonalApiTokens;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

final class ApiTokens extends Component
{
    use AuthorizesRequests;
    use ManagesPersonalApiTokens;
    use RequiresRecentPassword {
        confirmRecentPassword as protected confirmRecentPasswordAfterAuthorization;
    }

    public string $search = '';

    public function create(): void
    {
        $this->authorize('api.tokens');
        $this->resetTokenEditor();
        $this->showTokenForm = true;
    }

    public function edit(int $tokenId, ApiIpAllowlist $allowlist): void
    {
        $this->authorize('api.tokens');
        $token = $this->tokenOwner()->tokens()->whereKey($tokenId)->firstOrFail();

        $this->editingTokenId = $token->id;
        $this->tokenName = $token->name;
        $this->token_name = $token->name;
        $this->selectedAbilities = ApiTokenAbilities::normalize(
            is_array($token->abilities) && $token->abilities !== []
                ? $token->abilities
                : [ApiTokenAbilities::ALL],
        );
        $this->tokenExpiresAt = $token->expires_at?->timezone(config('app.timezone'))->format('Y-m-d') ?? '';
        // A token without expiry, from before expiry was required, gets the default term once it is saved.
        if ($this->tokenExpiresAt === '' && app(ApiTokenExpiry::class)->required()) {
            $this->tokenExpiresAt = app(ApiTokenExpiry::class)->defaultDate()->format('Y-m-d');
        }
        $this->tokenIpAllowlist = '';
        try {
            $this->tokenIpAllowlist = implode(PHP_EOL, $allowlist->normalizeStored($token->ip_allowlist ?? []));
        } catch (\InvalidArgumentException) {
            $this->addError('tokenIpAllowlist', __('admin.api_tokens.ip_allowlist_invalid'));
        }
        $this->applySensitiveExpiryDefault();
        $this->showTokenForm = true;
        $this->resetValidation('tokenName');
        $this->resetValidation('selectedAbilities');
    }

    public function cancelTokenForm(): void
    {
        $this->authorize('api.tokens');
        $this->resetTokenEditor();
    }

    /** The page header button opens the form, or closes it again (also while a token is being edited). */
    public function toggleTokenForm(): void
    {
        $this->authorize('api.tokens');

        if ($this->showTokenForm) {
            $this->resetTokenEditor();

            return;
        }

        $this->create();
    }

    public function revokeToken(int $tokenId, AuditLogger $audit): void
    {
        $this->authorize('api.tokens');

        if (! $this->requireRecentPassword('completeTokenRevocation', ['tokenId' => $tokenId])) {
            return;
        }

        $this->revokePersonalAccessToken($tokenId, $audit);
    }

    public function completeTokenRevocation(int $tokenId, AuditLogger $audit): void
    {
        $this->authorize('api.tokens');
        if (! $this->requireRecentPassword('completeTokenRevocation', ['tokenId' => $tokenId])) {
            return;
        }

        $this->revokePersonalAccessToken($tokenId, $audit);
    }

    /** Toggle a resource's Read or Write checkbox. Write includes read; clearing read clears write. */
    public function toggleResource(string $resource, string $column): void
    {
        $this->authorize('api.tokens');
        if ($this->hasFullAccess() || ! in_array($column, [ApiPermissionMatrix::READ, ApiPermissionMatrix::WRITE], true)) {
            return;
        }

        $row = ApiPermissionMatrix::findRow(ApiPermissionMatrix::build($this->tokenOwner()), $resource);
        $target = $row === null ? null : ApiPermissionMatrix::toggled($row, $this->selectedLookup(), $column);
        if ($row !== null && $target !== null) {
            $this->applyLevel($row, $target);
        }
    }

    /** Toggle a section's Read or Write header checkbox; rows the user cannot grant stay as they are. */
    public function toggleCategory(string $category, string $column): void
    {
        $this->authorize('api.tokens');
        if ($this->hasFullAccess() || ! in_array($column, [ApiPermissionMatrix::READ, ApiPermissionMatrix::WRITE], true)) {
            return;
        }

        foreach (ApiPermissionMatrix::build($this->tokenOwner()) as $group) {
            if ($group['key'] !== $category) {
                continue;
            }
            $targets = ApiPermissionMatrix::columnToggled($group['rows'], $this->selectedLookup(), $column);
            foreach ($group['rows'] as $row) {
                if (isset($targets[$row['key']])) {
                    $this->applyLevel($row, $targets[$row['key']]);
                }
            }
        }
    }

    /**
     * Apply the wanted level per resource, as sent by the picker after a batch of clicks.
     * Unknown resources, unknown levels and levels the user cannot grant are ignored.
     *
     * @param  array<array-key, mixed>  $levels
     */
    public function setResourceLevels(array $levels): void
    {
        $this->authorize('api.tokens');
        if ($this->hasFullAccess()) {
            return;
        }

        $matrix = ApiPermissionMatrix::build($this->tokenOwner());
        foreach (array_slice($levels, 0, 200, true) as $resource => $level) {
            if (! is_string($resource) || ! is_string($level) || ! in_array($level, ApiPermissionMatrix::LEVELS, true)) {
                continue;
            }
            $row = ApiPermissionMatrix::findRow($matrix, $resource);
            if ($row !== null) {
                $this->applyLevel($row, $level);
            }
        }
    }

    public function clearAccess(): void
    {
        $this->authorize('api.tokens');
        $this->selectedAbilities = [];
        $this->resetValidation('selectedAbilities');
    }

    public function updatedSelectedAbilities(): void
    {
        $this->applySensitiveExpiryDefault();
    }

    public function confirmRecentPassword(): void
    {
        $this->authorize('api.tokens');
        $this->confirmRecentPasswordAfterAuthorization();
    }

    public function render(AdminRegistrar $admin, ApiTokenExpiry $expiry): View
    {
        $this->authorize('api.tokens');

        $allTokens = $this->tokens();
        $matrix = $this->showTokenForm ? ApiPermissionMatrix::build($this->tokenOwner()) : [];
        $fullAccess = $this->hasFullAccess();
        $selected = $this->selectedLookup();
        $tokens = trim($this->search) === ''
            ? $allTokens
            : $allTokens->filter(fn ($token): bool => Str::contains(mb_strtolower($token->name), mb_strtolower(trim($this->search))));

        return view('livewire.admin.system.api-tokens', [
            'tokens' => $tokens,
            'hasTokens' => $allTokens->isNotEmpty(),
            'matrix' => $matrix,
            'fullAccess' => $fullAccess,
            'levels' => $fullAccess ? [] : $this->levels($matrix),
            'checks' => $fullAccess ? [] : $this->checks($matrix, $selected),
            'columns' => $fullAccess ? [] : $this->columns($matrix, $selected),
            'sensitive' => AdminApiAbilities::includesSensitive($this->selectedAbilities),
            'sensitiveMaxDate' => now(config('app.timezone'))->addDays(min(AdminApiAbilities::SENSITIVE_MAX_DAYS, $expiry->maxDays() ?? AdminApiAbilities::SENSITIVE_MAX_DAYS))->format('Y-m-d'),
            'expiryMaxDate' => $expiry->maxDate()?->format('Y-m-d'),
            'expiryMaxDays' => $expiry->maxDays(),
            'expiryDefaultDays' => $expiry->defaultDays(),
        ])->layout('layouts.admin', [
            'title' => __('admin.api_tokens.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * Read and Write checkbox state of every row, keyed by row key.
     *
     * @param  list<array{key: string, label: string, customer: bool, rows: list<array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>, sensitive: bool}>}>  $matrix
     * @param  array<string, bool>  $selected
     * @return array<string, array{read: ?string, write: ?string}>
     */
    private function checks(array $matrix, array $selected): array
    {
        $checks = [];
        foreach ($matrix as $category) {
            foreach ($category['rows'] as $row) {
                $checks[$row['key']] = ApiPermissionMatrix::checkState($row, $selected);
            }
        }

        return $checks;
    }

    /**
     * Header checkbox state per section, keyed by section key.
     *
     * @param  list<array{key: string, label: string, customer: bool, rows: list<array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>, sensitive: bool}>}>  $matrix
     * @param  array<string, bool>  $selected
     * @return array<string, array{read: ?string, write: ?string}>
     */
    private function columns(array $matrix, array $selected): array
    {
        $columns = [];
        foreach ($matrix as $category) {
            $columns[$category['key']] = [
                'read' => ApiPermissionMatrix::columnState($category['rows'], $selected, ApiPermissionMatrix::READ),
                'write' => ApiPermissionMatrix::columnState($category['rows'], $selected, ApiPermissionMatrix::WRITE),
            ];
        }

        return $columns;
    }

    /** @return array<string, bool> */
    private function selectedLookup(): array
    {
        return array_fill_keys($this->selectedAbilities, true);
    }

    /**
     * The current level of every row, keyed by row key.
     *
     * @param  list<array{key: string, label: string, customer: bool, rows: list<array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>, sensitive: bool}>}>  $matrix
     * @return array<string, string>
     */
    private function levels(array $matrix): array
    {
        $selected = $this->selectedLookup();
        $levels = [];
        foreach ($matrix as $category) {
            foreach ($category['rows'] as $row) {
                $levels[$row['key']] = ApiPermissionMatrix::levelOf($row, $selected);
            }
        }

        return $levels;
    }

    /**
     * Replace a row's keys with the keys of the level, mapped and bounded server side.
     *
     * @param  array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>, sensitive: bool}  $row
     */
    private function applyLevel(array $row, string $level): void
    {
        $keys = ApiPermissionMatrix::keysFor($row, $level);
        if ($keys === null) {
            return;
        }

        $this->selectedAbilities = array_values(array_unique([
            ...array_diff($this->selectedAbilities, $row['write'], [ApiTokenAbilities::ALL]),
            ...$keys,
        ]));
        $this->resetValidation('selectedAbilities');
        $this->applySensitiveExpiryDefault();
    }

    private function hasFullAccess(): bool
    {
        return in_array(ApiTokenAbilities::ALL, $this->selectedAbilities, true);
    }

    protected function tokenOwner(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
