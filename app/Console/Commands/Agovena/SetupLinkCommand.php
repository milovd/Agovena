<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Installation\InstallationState;
use App\Agovena\Installation\SetupToken;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Creates the one-time setup link for the web installer. While the link exists, /install only
 * opens in the browser that opened the link first; finishing the installation removes it. A new
 * link replaces the previous one, also when that one was already opened.
 */
#[Signature('agovena:setup-link
    {--hours=24 : How long the link can be opened, in hours (1 to 168)}
    {--url-only : Print only the link, for scripts}
')]
#[Description('Create a one-time setup link that opens the web installer')]
final class SetupLinkCommand extends Command
{
    public function handle(InstallationState $state, SetupToken $token): int
    {
        if ($state->installed()) {
            $this->error('Agovena is already installed, so there is nothing to set up. Sign in to Admin instead: '.rtrim((string) config('app.url'), '/').'/admin');

            return self::FAILURE;
        }

        $hoursOption = $this->option('hours');
        $hours = is_numeric($hoursOption) ? (int) $hoursOption : 0;
        if ($hours < 1 || $hours > SetupToken::MAX_HOURS || (string) $hours !== (string) $hoursOption) {
            $this->error('--hours must be a whole number from 1 to '.SetupToken::MAX_HOURS.'.');

            return self::FAILURE;
        }

        $plain = $token->create($hours);
        $this->giveFileToStorageOwner($token->path());

        $url = route('install', ['token' => $plain]);

        if ((bool) $this->option('url-only')) {
            $this->line($url);

            return self::SUCCESS;
        }

        $this->line('Open this link in your browser to set up the store:');
        $this->newLine();
        $this->line('  '.$url);
        $this->newLine();
        $this->line(sprintf(
            'It works for %d %s and in one browser. Running this command again replaces the link.',
            $hours,
            $hours === 1 ? 'hour' : 'hours',
        ));

        if (! str_starts_with($url, 'https://')) {
            $this->warn('The link uses http://. Turn on HTTPS before you use it on a public server, so nobody on the network can read it.');
        }

        return self::SUCCESS;
    }

    /**
     * When root runs the command, the application user (PHP-FPM) must still be able to read the
     * file: hand it to the owner of the storage directory.
     */
    private function giveFileToStorageOwner(string $path): void
    {
        if (! function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            return;
        }

        $owner = @fileowner(storage_path('app'));
        $group = @filegroup(storage_path('app'));
        if ($owner === false || $group === false || $owner === 0) {
            return;
        }

        @chown($path, $owner);
        @chgrp($path, $group);
        @chown(dirname($path), $owner);
    }
}
