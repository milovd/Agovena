<?php

declare(strict_types=1);

use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * Every public method on an Admin Livewire component is an endpoint: the browser can call it
 * through /livewire/update with any arguments, and render() authorization only runs after the
 * method has done its work. So each method has to authorize itself, or be listed below with the
 * reason it is safe without (it only changes component state or reads what render() shows under
 * its own authorization).
 */

/** @return array<string, string> */
function adminActionAuthorizationAllowlist(): array
{
    $uiState = 'Changes component state only; persistence happens in an action that authorizes.';
    $filter = 'Filter, sort or pagination hook; render() authorizes before data is shown.';
    $cancel = 'Closes or resets a form or dialog; reloads only data render() already shows.';
    $read = 'Loads a record into the form for an action that authorizes on save; render() authorizes too.';

    return [
        // Every entry was reviewed by hand in SEC1 (December 2026). New entries need the same review.
        'App\Agovena\Availability\Http\Livewire\Admin\StocksIndex::updatingSearch' => $filter,
        'App\Agovena\Physical\Http\Livewire\Admin\ReturnsIndex::updatedStatus' => $filter,
        'App\Livewire\Admin\Appearance\Customize::addHeroPromise' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::addSectionItem' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::addUspItem' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::closeSection' => $cancel,
        'App\Livewire\Admin\Appearance\Customize::moveListItem' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::moveSectionTo' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::moveUspItemTo' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::removeHeroPromise' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::removeSection' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::removeSectionItem' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::removeUspItem' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::reveal' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::selectSection' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::setDevice' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::setPreviewArea' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::switchLocale' => $uiState,
        'App\Livewire\Admin\Appearance\Customize::updatedTab' => $uiState,
        'App\Livewire\Admin\Audit\Index::exportFilters' => $filter,
        'App\Livewire\Admin\Audit\Index::resetFilters' => $filter,
        'App\Livewire\Admin\Audit\Index::updated' => $filter,
        'App\Livewire\Admin\Categories\Index::cancel' => $cancel,
        'App\Livewire\Admin\Categories\Index::cancelDelete' => $cancel,
        'App\Livewire\Admin\Categories\Index::clearImage' => $uiState,
        'App\Livewire\Admin\Categories\Index::updatedPaginators' => $filter,
        'App\Livewire\Admin\Categories\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\Categories\Index::updatingSearch' => $filter,
        'App\Livewire\Admin\Content\MenuEditor::baseLocale' => $uiState,
        'App\Livewire\Admin\Content\MenuEditor::cancelForm' => $cancel,
        'App\Livewire\Admin\Content\MenuEditor::focusPreview' => $uiState,
        'App\Livewire\Admin\Content\MenuEditor::isBaseLocale' => $uiState,
        'App\Livewire\Admin\Content\MenuEditor::refreshLabel' => $uiState,
        'App\Livewire\Admin\Content\MenuEditor::switchLocale' => $uiState,
        'App\Livewire\Admin\Content\PagesIndex::updatedPaginators' => $filter,
        'App\Livewire\Admin\Content\PagesIndex::updatedPublicationFilter' => $filter,
        'App\Livewire\Admin\Content\PagesIndex::updatedSearch' => $filter,
        'App\Livewire\Admin\CreditNotes\Create::cancelConfirm' => $cancel,
        'App\Livewire\Admin\Currencies\Index::cancel' => $cancel,
        'App\Livewire\Admin\Customers\Index::cancelUser' => $cancel,
        'App\Livewire\Admin\Customers\Index::clearFilters' => $filter,
        'App\Livewire\Admin\Customers\Index::updatedPaginators' => $filter,
        'App\Livewire\Admin\Customers\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\Customers\Index::updatedStatus' => $filter,
        'App\Livewire\Admin\Customers\Properties::addOption' => $uiState,
        'App\Livewire\Admin\Customers\Properties::cancel' => $cancel,
        'App\Livewire\Admin\Customers\Properties::create' => $read,
        'App\Livewire\Admin\Customers\Properties::edit' => $read,
        'App\Livewire\Admin\Customers\Properties::removeOption' => $uiState,
        'App\Livewire\Admin\DebitNotes\Create::addLine' => $uiState,
        'App\Livewire\Admin\DebitNotes\Create::cancelConfirm' => $cancel,
        'App\Livewire\Admin\DebitNotes\Create::removeLine' => $uiState,
        'App\Livewire\Admin\Discounts\Index::cancel' => $cancel,
        'App\Livewire\Admin\Discounts\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\Discounts\Index::updatedStatus' => $filter,
        'App\Livewire\Admin\Extensions\Index::closeSettings' => $cancel,
        'App\Livewire\Admin\Invoices\Index::cancelDelete' => $cancel,
        'App\Livewire\Admin\Invoices\Index::updatingSearch' => $filter,
        'App\Livewire\Admin\Invoices\Index::updatingStatus' => $filter,
        'App\Livewire\Admin\Invoices\Show::cancelDelete' => $cancel,
        'App\Livewire\Admin\Invoices\Show::cancelRefund' => $cancel,
        'App\Livewire\Admin\Invoices\Show::cancelVoid' => $cancel,
        'App\Livewire\Admin\Invoices\Show::resetForm' => $cancel,
        'App\Livewire\Admin\Notifications\Index::cancelRemove' => $cancel,
        'App\Livewire\Admin\Notifications\Index::clearFilters' => $filter,
        'App\Livewire\Admin\Notifications\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\Notifications\Index::updatedSource' => $filter,
        'App\Livewire\Admin\Notifications\Templates::selectTab' => $uiState,
        'App\Livewire\Admin\Notifications\Templates::updatedSelected' => $uiState,
        'App\Livewire\Admin\Orders\Index::cancelDelete' => $cancel,
        'App\Livewire\Admin\Orders\Index::updatedPaginators' => $filter,
        'App\Livewire\Admin\Orders\Index::updatedStatus' => $filter,
        'App\Livewire\Admin\Orders\Index::updatingSearch' => $filter,
        'App\Livewire\Admin\Orders\Index::updatingStatus' => $filter,
        'App\Livewire\Admin\Orders\Show::abortCancelUnpaid' => $cancel,
        'App\Livewire\Admin\Orders\Show::cancelDelete' => $cancel,
        'App\Livewire\Admin\Orders\Show::cancelRecordPayment' => $cancel,
        'App\Livewire\Admin\Orders\Show::closePicker' => $cancel,
        'App\Livewire\Admin\Orders\Show::resetForm' => $cancel,
        'App\Livewire\Admin\Products\Create::addSpecRow' => $uiState,
        'App\Livewire\Admin\Products\Create::removeSpecRow' => $uiState,
        'App\Livewire\Admin\Products\Create::updatedConfigureProvisioning' => $uiState,
        'App\Livewire\Admin\Products\Create::updatedProvisioningServerId' => $uiState,
        'App\Livewire\Admin\Products\Edit::addSpecRow' => $uiState,
        'App\Livewire\Admin\Products\Edit::applyPreset' => $uiState,
        'App\Livewire\Admin\Products\Edit::cancelDelete' => $cancel,
        'App\Livewire\Admin\Products\Edit::removeSpecRow' => $uiState,
        'App\Livewire\Admin\Products\Edit::updatedCurrency' => $uiState,
        'App\Livewire\Admin\Products\Edit::updatedHostedServiceSubscription' => $uiState,
        'App\Livewire\Admin\Products\Edit::updatedProviderKey' => $uiState,
        'App\Livewire\Admin\Products\Edit::updatedProvisioningServerId' => $uiState,
        'App\Livewire\Admin\Products\Index::cancelDelete' => $cancel,
        'App\Livewire\Admin\Products\Index::updatedCategory' => $filter,
        'App\Livewire\Admin\Products\Index::updatedPaginators' => $filter,
        'App\Livewire\Admin\Products\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\Products\Index::updatedSort' => $filter,
        'App\Livewire\Admin\Products\Index::updatedStatus' => $filter,
        'App\Livewire\Admin\Products\OptionsEditor::cancel' => $cancel,
        'App\Livewire\Admin\Referrals\Index::cancelCode' => $cancel,
        'App\Livewire\Admin\Referrals\Index::updatedCustomerSearch' => $filter,
        'App\Livewire\Admin\Roles\Index::cancel' => $cancel,
        'App\Livewire\Admin\Roles\Index::updatedPaginators' => $filter,
        'App\Livewire\Admin\Roles\Index::updatedSearch' => $filter,
        'App\Livewire\Admin\System\ApiTokens::updatedSelectedAbilities' => $uiState,
        'App\Livewire\Admin\Taxes\Index::cancel' => $cancel,
        'App\Livewire\Admin\Tickets\Index::updatedStatus' => $filter,
        'App\Livewire\Admin\Tickets\Show::removeAttachment' => $uiState,
        'App\Livewire\Admin\Webhooks\Index::updatedDeliveryEndpoint' => $filter,
        'App\Livewire\Admin\Webhooks\Index::updatedDeliverySearch' => $filter,
        'App\Livewire\Admin\Webhooks\Index::updatedDeliveryStatus' => $filter,
        'App\Livewire\Admin\Webhooks\Index::updatedEndpointSearch' => $filter,
        'App\\Livewire\\Admin\\Extensions\\Index::cancelRefMove' => $cancel,
        'App\\Livewire\\Admin\\Extensions\\Index::updatedPackageZip' => $uiState,
        'App\\Livewire\\Admin\\Modules\\Index::cancelRefMove' => $cancel,
        'App\\Livewire\\Admin\\Modules\\Index::updatedPackageZip' => $uiState,
    ];
}

/** @return list<string> */
function adminActionLifecycleMethods(): array
{
    return [
        'mount', 'render', 'boot', 'booted', 'hydrate', 'dehydrate', 'rendering', 'rendered',
        'exception', 'placeholder', 'rules', 'messages', 'validationAttributes', 'getListeners',
    ];
}

/** @return list<class-string<Component>> */
function adminLivewireComponentClasses(): array
{
    $root = dirname(__DIR__, 3);
    $classes = [];
    $dirs = [$root.'/app/Livewire/Admin', ...glob($root.'/app/Agovena/*/Http/Livewire/Admin') ?: []];
    foreach ($dirs as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() !== 'php' || str_contains($path, '/Livewire/Admin/Auth/')) {
                continue;
            }
            $relative = substr($path, strlen($root.'/app/'), -4);
            $class = 'App\\'.str_replace('/', '\\', $relative);
            if (class_exists($class) && is_subclass_of($class, Component::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }
    }
    sort($classes);

    return $classes;
}

/** Method body without comments. */
function adminActionBody(ReflectionMethod $method): string
{
    $lines = file((string) $method->getFileName()) ?: [];
    $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

    return (string) preg_replace('~//[^\n]*|/\*.*?\*/~s', '', $body);
}

function adminActionAuthorizes(string $body): bool
{
    // authorize() and Gate::authorize() stop the request; a can() check guards the work it wraps.
    return preg_match('/\$this\s*->\s*authorize\w*\s*\(|\bGate\s*::\s*(?:authorize|allows|denies)\s*\(|->\s*can\s*\(/', $body) === 1;
}

/** @return array{checked: int, missing: list<string>} */
function adminActionsWithoutAuthorization(): array
{
    $lifecycle = adminActionLifecycleMethods();
    $checked = 0;
    $missing = [];

    foreach (adminLivewireComponentClasses() as $class) {
        $reflection = new ReflectionClass($class);
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $file = str_replace('\\', '/', (string) $method->getFileName());
            if ($method->isStatic() || $method->isConstructor() || str_contains($file, '/vendor/')) {
                continue;
            }
            $name = $method->getName();
            if (in_array($name, $lifecycle, true) || preg_match('/^(?:boot|hydrate|dehydrate)\w+$/', $name) === 1) {
                continue;
            }
            // Computed properties are read by render(), never called as an action.
            if ($method->getAttributes(Computed::class) !== []) {
                continue;
            }
            // RequiresRecentPassword only replays the #[Locked] pending action, which authorizes itself.
            if (str_ends_with($file, '/Livewire/Concerns/RequiresRecentPassword.php')) {
                continue;
            }

            $checked++;
            $body = adminActionBody($method);
            if (adminActionAuthorizes($body)) {
                continue;
            }

            // A thin wrapper counts when a method of the same component it calls authorizes.
            preg_match_all('/\$this\s*->\s*(\w+)\s*\(/', $body, $calls);
            $delegates = array_filter(
                array_unique($calls[1]),
                static fn (string $callee): bool => $callee !== $name
                    && $reflection->hasMethod($callee)
                    && adminActionAuthorizes(adminActionBody($reflection->getMethod($callee))),
            );
            if ($delegates === []) {
                $missing[] = $class.'::'.$name;
            }
        }
    }
    sort($missing);

    return ['checked' => $checked, 'missing' => $missing];
}

it('requires every browser-callable Admin Livewire method to authorize or be allowlisted with a reason', function (): void {
    $result = adminActionsWithoutAuthorization();
    $allowlist = adminActionAuthorizationAllowlist();

    expect($result['checked'])->toBeGreaterThan(300)
        ->and(array_values(array_diff($result['missing'], array_keys($allowlist))))->toBe([]);
});

it('keeps the Admin action allowlist free of stale entries', function (): void {
    $result = adminActionsWithoutAuthorization();

    expect(array_values(array_diff(array_keys(adminActionAuthorizationAllowlist()), $result['missing'])))->toBe([]);
});
