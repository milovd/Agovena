<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Scaffolding\ScaffoldingGenerator;
use Illuminate\Console\Command;
use Throwable;

final class MakeThemeCommand extends Command
{
    protected $signature = 'agovena:make-theme {id}
        {--path= : Themes root to write into instead of themes/}
        {--force : Overwrite an existing scaffold}';

    protected $description = 'Create an Agovena theme as a working copy of the Default Theme';

    public function handle(ScaffoldingGenerator $generator): int
    {
        $id = $this->argument('id');
        $path = $this->option('path');

        try {
            $root = $generator->theme(
                is_string($id) ? $id : '',
                (bool) $this->option('force'),
                is_string($path) && $path !== '' ? $path : null,
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Theme scaffold created at {$root}");
        $this->line('Run "npm run build" so Vite picks up the new theme.css and admin.css, then activate it in Admin > Appearance > Themes.');

        return self::SUCCESS;
    }
}
