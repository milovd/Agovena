<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Scaffolding\ScaffoldingGenerator;
use Illuminate\Console\Command;
use Throwable;

final class MakeExtensionCommand extends Command
{
    protected $signature = 'agovena:make-extension {id}
        {--category=other : payment_gateway, provisioning, shipping, domain, tax, notifications, authentication, storage, analytics, or other}
        {--path= : Extensions root to write into instead of the optional-packages checkout}
        {--force : Overwrite an existing scaffold}';

    protected $description = 'Create an Agovena extension scaffold with the contract methods for its category';

    public function handle(ScaffoldingGenerator $generator): int
    {
        $id = $this->argument('id');
        $category = $this->option('category');
        $path = $this->option('path');

        try {
            $root = $generator->extension(
                is_string($id) ? $id : '',
                (bool) $this->option('force'),
                is_string($category) ? $category : '',
                is_string($path) && $path !== '' ? $path : null,
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Extension scaffold created at {$root}");
        $this->line('Fill in the TODO methods in src/, then install and enable it in Admin > Extensions.');

        return self::SUCCESS;
    }
}
