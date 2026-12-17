<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Imports\ImportAdapterRegistry;
use App\Agovena\Imports\ImportExecutor;
use App\Agovena\Imports\ImportRollback;
use App\Livewire\Admin\Products\Edit;
use App\Models\ImportRun;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * A concurrent request can delete a row between the write and the reload that
 * follows it. Reloading with fresh() then yields null. These flows must fail
 * with a ModelNotFoundException for the vanished model instead of a TypeError.
 */
it('fails with ModelNotFoundException when an import run vanishes before the executor reloads it', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'agovena-import-vanish-');
    file_put_contents($path, "external_id,email,name\nV-1,vanish@example.test,Vanish\n");

    app('events')->listen('eloquent.updated: '.ImportRun::class, function (ImportRun $run): void {
        if ($run->status === 'completed') {
            DB::table('import_runs')->where('id', $run->id)->delete();
        }
    });

    try {
        expect(fn () => app(ImportExecutor::class)->run(
            $path,
            app(ImportAdapterRegistry::class)->for('csv', 'customer'),
            'csv',
        ))->toThrow(ModelNotFoundException::class);
    } finally {
        unlink($path);
    }
});

it('fails with ModelNotFoundException when an import run vanishes before the rollback reloads it', function (): void {
    $run = ImportRun::query()->create([
        'source' => 'csv',
        'entity' => 'customer',
        'mode' => 'execute',
        'status' => 'completed',
        'read' => 0,
        'valid' => 0,
        'started_at' => now()->subMinute(),
        'completed_at' => now(),
    ]);

    app('events')->listen('eloquent.updated: '.ImportRun::class, function (ImportRun $run): void {
        if ($run->status === 'rolled_back') {
            DB::table('import_runs')->where('id', $run->id)->delete();
        }
    });

    expect(fn () => app(ImportRollback::class)->handle($run))
        ->toThrow(ModelNotFoundException::class);
});

it('answers 404 when a product vanishes before its prices are synced', function (): void {
    $staff = $this->createStaff();
    $product = Product::factory()->active()->create(['price_amount' => 1000]);

    // UpdateProduct reloads the product itself, so drop the row right after that
    // first reload to hit the fresh() call that follows in the component.
    $armed = false;
    app('events')->listen('eloquent.updated: '.Product::class, function () use (&$armed): void {
        $armed = true;
    });
    app('events')->listen('eloquent.retrieved: '.Product::class, function (Product $retrieved) use (&$armed): void {
        if ($armed) {
            $armed = false;
            DB::table('products')->where('id', $retrieved->id)->delete();
        }
    });

    $this->actingAs($staff);

    Livewire::test(Edit::class, ['product' => $product])
        ->set('price', '12,50')
        ->call('save')
        ->assertNotFound();
});

it('fails with ModelNotFoundException when the target user vanishes before the changed roles are reloaded', function (): void {
    config(['permission.events_enabled' => true]);
    $actor = $this->createStaff();
    $target = User::factory()->create();
    $role = Role::findOrCreate('staff_limited', User::GUARD);
    $role->syncPermissions([Permission::findOrCreate('products.view', User::GUARD)]);

    app('events')->listen(RoleAttachedEvent::class, function (RoleAttachedEvent $event) use ($target): void {
        DB::table('users')->where('id', $target->id)->delete();
    });

    expect(fn () => app(AdminRoleAssignmentPolicy::class)->syncRoles(
        $actor,
        $target,
        ['staff_limited'],
        'selectedRoles',
    ))->toThrow(ModelNotFoundException::class);
});
