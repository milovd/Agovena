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

    /** Set one resource to none, read or write. Levels the user cannot grant are ignored. */
    public function setResourceLevel(string $resource, string $level): void
    {
        $this->authorize('api.tokens');
        if ($this->hasFullAccess()) {
            return;
        }

        $row = ApiPermissionMatrix::findRow(ApiPermissionMatrix::build($this->tokenOwner()), $resource);
        if ($row !== null) {
            $this->applyLevel($row, $level);
        }
    }

    /** "Read all", "Write all" or "Clear" for one category; rows that cannot take the level stay as they are. */
    public function setCategoryLevel(string $category, string $level): void
    {
        $this->authorize('api.tokens');
        if ($this->hasFullAccess() || ! in_array($level, ApiPermissionMatrix::LEVELS, true)) {
            return;
        }

        foreach (ApiPermissionMatrix::build($this->tokenOwner()) as $group) {
            if ($group['key'] !== $category) {
                continue;
            }
            foreach ($group['rows'] as $row) {
                $target = $level === ApiPermissionMatrix::WRITE ? ApiPermissionMatrix::highestGrantable($row) : $level;
                if ($level === ApiPermissionMatrix::NONE || $target !== ApiPermissionMatrix::NONE) {
                    $this->applyLevel($row, $target);
                }
            }
        }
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
        $fullAccess = $this->hasFullAccess();
        $tokens = trim($this->search) === ''
            ? $allTokens
            : $allTokens->filter(fn ($token): bool => Str::contains(mb_strtolower($token->name), mb_strtolower(trim($this->search))));

        return view('livewire.admin.system.api-tokens', [
            'tokens' => $tokens,
            'hasTokens' => $allTokens->isNotEmpty(),
            'matrix' => $matrix,
            'fullAccess' => $fullAccess,
            'levels' => $fullAccess ? [] : $this->levels($matrix),
        ])->layout('layouts.admin', [
            'title' => __('admin.api_tokens.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * The current level of every row, keyed by row key.
     *
     * @param  list<array{key: string, label: string, customer: bool, rows: list<array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>}>}>  $matrix
     * @return array<string, string>
     */
    private function levels(array $matrix): array
    {
        $selected = array_fill_keys($this->selectedAbilities, true);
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
     * @param  array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>}  $row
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
