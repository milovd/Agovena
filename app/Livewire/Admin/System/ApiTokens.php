<?php

declare(strict_types=1);

namespace App\Livewire\Admin\System;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Api\ApiIpAllowlist;
use App\Agovena\Api\ApiPermissionMatrix;
use App\Agovena\Api\ApiTokenAbilities;
use App\Agovena\Audit\AuditLogger;
use App\Livewire\Concerns\ManagesPersonalApiTokens;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\User;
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
        $this->tokenIpAllowlist = '';
        try {
            $this->tokenIpAllowlist = implode(PHP_EOL, $allowlist->normalizeStored($token->ip_allowlist ?? []));
        } catch (\InvalidArgumentException) {
            $this->addError('tokenIpAllowlist', __('admin.api_tokens.ip_allowlist_invalid'));
        }
        $this->showTokenForm = true;
        $this->resetValidation('tokenName');
        $this->resetValidation('selectedAbilities');
    }

    public function cancelTokenForm(): void
    {
        $this->authorize('api.tokens');
        $this->resetTokenEditor();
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

    /** Select every grantable permission in the matrix. */
    public function selectAllGrantable(): void
    {
        $this->authorize('api.tokens');
        $this->replaceSelection(ApiPermissionMatrix::grantableKeys($this->tokenOwner()));
    }

    public function clearAbilities(): void
    {
        $this->authorize('api.tokens');
        $this->replaceSelection([]);
    }

    /** Check every grantable permission in a column, or uncheck them all when they are already selected. */
    public function toggleColumn(string $column): void
    {
        $this->authorize('api.tokens');
        $this->toggleKeys(ApiPermissionMatrix::grantableColumnKeys($this->tokenOwner(), $column));
    }

    /** Check every grantable permission of a resource row, or uncheck them all when they are already selected. */
    public function toggleRow(string $rowKey): void
    {
        $this->authorize('api.tokens');
        $this->toggleKeys(ApiPermissionMatrix::grantableRowKeys($this->tokenOwner(), $rowKey));
    }

    public function confirmRecentPassword(): void
    {
        $this->authorize('api.tokens');
        $this->confirmRecentPasswordAfterAuthorization();
    }

    public function render(AdminRegistrar $admin)
    {
        $this->authorize('api.tokens');

        $allTokens = $this->tokens();
        $matrix = $this->showTokenForm ? ApiPermissionMatrix::build($this->tokenOwner()) : [];
        $fullAccess = in_array(ApiTokenAbilities::ALL, $this->selectedAbilities, true);
        $tokens = trim($this->search) === ''
            ? $allTokens
            : $allTokens->filter(fn ($token): bool => Str::contains(mb_strtolower($token->name), mb_strtolower(trim($this->search))));

        return view('livewire.admin.system.api-tokens', [
            'tokens' => $tokens,
            'hasTokens' => $allTokens->isNotEmpty(),
            'matrix' => $matrix,
            'fullAccess' => $fullAccess,
            'selectedLookup' => $fullAccess ? [] : array_fill_keys($this->selectedAbilities, true),
            'columnState' => $this->columnState($matrix, $fullAccess),
        ])->layout('layouts.admin', [
            'title' => __('admin.api_tokens.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * Whether every grantable checkbox in each column (and in each row) is selected, for the
     * "select all" controls. Keys: the column name, or "row:<row key>".
     *
     * @param  list<array{key: string, label: string, customer: bool, rows: list<array{key: string, label: string, cells: array<string, array{key: string, label: string, grantable: bool}|null>, other: list<array{key: string, label: string, grantable: bool}>, keys: list<string>, grantable: list<string>}>}>  $matrix
     * @return array<string, bool>
     */
    private function columnState(array $matrix, bool $fullAccess): array
    {
        $selected = array_fill_keys($this->selectedAbilities, true);
        $allSelected = static fn (array $keys): bool => $keys !== [] && array_diff($keys, array_keys($selected)) === [];

        $columns = array_fill_keys([...ApiPermissionMatrix::COLUMNS, ApiPermissionMatrix::OTHER], []);
        $state = [];
        foreach ($matrix as $category) {
            foreach ($category['rows'] as $row) {
                $state['row:'.$row['key']] = $fullAccess || $allSelected($row['grantable']);
                foreach (ApiPermissionMatrix::COLUMNS as $column) {
                    $cell = $row['cells'][$column];
                    if ($cell !== null && $cell['grantable']) {
                        $columns[$column][] = $cell['key'];
                    }
                }
                foreach ($row['other'] as $cell) {
                    if ($cell['grantable']) {
                        $columns[ApiPermissionMatrix::OTHER][] = $cell['key'];
                    }
                }
            }
        }
        foreach ($columns as $column => $keys) {
            $state[$column] = $fullAccess || $allSelected($keys);
        }

        return $state;
    }

    /** @param  list<string>  $keys */
    private function toggleKeys(array $keys): void
    {
        if ($keys === [] || in_array(ApiTokenAbilities::ALL, $this->selectedAbilities, true)) {
            return;
        }

        $selected = array_diff($keys, $this->selectedAbilities) === []
            ? array_diff($this->selectedAbilities, $keys)
            : array_merge($this->selectedAbilities, $keys);
        $this->replaceSelection($selected);
    }

    /** @param  array<int, mixed>  $keys */
    private function replaceSelection(array $keys): void
    {
        $this->selectedAbilities = array_values(array_unique(array_filter(
            $keys,
            static fn (mixed $key): bool => is_string($key) && $key !== ApiTokenAbilities::ALL,
        )));
        $this->resetValidation('selectedAbilities');
    }

    protected function tokenOwner(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
