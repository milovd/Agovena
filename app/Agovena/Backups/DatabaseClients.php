<?php

declare(strict_types=1);

namespace App\Agovena\Backups;

use App\Agovena\Installation\RequirementCheck;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The command line clients that MariaDB and MySQL backups and restores run (mysqldump and mysql by
 * default, AGOVENA_MYSQLDUMP_BINARY and AGOVENA_MYSQL_BINARY to override). SQLite needs none.
 */
final class DatabaseClients
{
    public static function available(string $binary): bool
    {
        if ($binary === '') {
            return false;
        }

        if (str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_file($binary) && is_executable($binary);
        }

        return (new ExecutableFinder)->find($binary) !== null;
    }

    /** A warning for `agovena:doctor`, or null when the connection does not need the clients. */
    public function check(?string $connection = null): ?RequirementCheck
    {
        $connection ??= (string) config('database.default');
        $driver = (string) config('database.connections.'.$connection.'.driver', '');
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return null;
        }

        $clients = [
            (string) config('agovena.backups.mysql_dump_binary', 'mysqldump'),
            (string) config('agovena.backups.mysql_restore_binary', 'mysql'),
        ];
        $found = array_map(self::available(...), $clients);

        return new RequirementCheck(
            id: 'backup_clients',
            label: 'installer.checks.backup_clients',
            passed: ! in_array(false, $found, true),
            required: false,
            detail: implode(', ', array_map(
                static fn (string $client, bool $ok): string => $client.': '.($ok ? 'found' : 'missing'),
                $clients,
                $found,
            )),
        );
    }
}
