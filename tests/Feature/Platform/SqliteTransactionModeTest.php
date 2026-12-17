<?php

declare(strict_types=1);

use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;

/*
 * Several PHP workers share one SQLite file. A transaction that reads first and writes later
 * must hold the write lock from its start (IMMEDIATE): otherwise a worker that wrote in between
 * makes its first write fail at once with "database is locked", whatever the busy timeout says.
 * Laravel only applies `transaction_mode` on PHP 8.4 and later; these tests also guard PHP 8.3,
 * the lowest version Agovena supports and the one the browser job runs on.
 */

beforeEach(function (): void {
    $file = tempnam(sys_get_temp_dir(), 'agv-sqlite-mode-');
    expect($file)->toBeString();
    $this->sqliteFile = (string) $file;

    $setup = new PDO('sqlite:'.$this->sqliteFile);
    $setup->exec('CREATE TABLE probe_roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
    unset($setup);
});

afterEach(function (): void {
    DB::purge('sqlite_mode_probe');
    @unlink($this->sqliteFile);
    @unlink($this->sqliteFile.'-journal');
});

/** @param  array<string, mixed>  $overrides */
function sqliteModeProbe(string $file, array $overrides = []): SQLiteConnection
{
    config(['database.connections.sqlite_mode_probe' => array_merge(
        config('database.connections.sqlite'),
        ['url' => null, 'database' => $file],
        $overrides,
    )]);
    DB::purge('sqlite_mode_probe');

    $connection = DB::connection('sqlite_mode_probe');
    expect($connection)->toBeInstanceOf(SQLiteConnection::class);

    return $connection;
}

/** Another PHP worker on the same file that gives up at once instead of waiting. */
function sqliteCompetingWorker(string $file): PDO
{
    $pdo = new PDO('sqlite:'.$file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout = 0');

    return $pdo;
}

it('ships the sqlite connection with immediate transactions', function (): void {
    expect(config('database.connections.sqlite.transaction_mode'))->toBe('IMMEDIATE');
});

it('holds the write lock from the start of a transaction that reads before it writes', function (): void {
    $connection = sqliteModeProbe($this->sqliteFile);
    $worker = sqliteCompetingWorker($this->sqliteFile);

    $connection->transaction(function () use ($connection, $worker): void {
        // Like ManageRoles::create(): the checks read first, the insert comes later.
        expect($connection->table('probe_roles')->count())->toBe(0);

        // A deferred transaction would let this worker write now and make the insert below fail.
        expect(fn () => $worker->exec('BEGIN IMMEDIATE'))->toThrow(PDOException::class, 'database is locked');

        $connection->table('probe_roles')->insert(['name' => 'e2e-role']);
    });

    expect($connection->table('probe_roles')->count())->toBe(1)
        ->and($connection->transactionLevel())->toBe(0)
        ->and($connection->getPdo()->inTransaction())->toBeFalse();

    // The commit released the lock.
    $worker->exec('BEGIN IMMEDIATE');
    $worker->exec('ROLLBACK');
});

it('rolls back an immediate transaction, releases the lock and starts the next one cleanly', function (): void {
    $connection = sqliteModeProbe($this->sqliteFile);
    $worker = sqliteCompetingWorker($this->sqliteFile);

    expect(fn () => $connection->transaction(function () use ($connection): void {
        $connection->table('probe_roles')->insert(['name' => 'discarded']);

        throw new RuntimeException('stop');
    }))->toThrow(RuntimeException::class, 'stop');

    expect($connection->table('probe_roles')->count())->toBe(0)
        ->and($connection->transactionLevel())->toBe(0)
        ->and($connection->getPdo()->inTransaction())->toBeFalse();

    $worker->exec('BEGIN IMMEDIATE');
    $worker->exec('ROLLBACK');

    $connection->transaction(function () use ($connection): void {
        $connection->transaction(fn () => $connection->table('probe_roles')->insert(['name' => 'nested']));
        $connection->table('probe_roles')->insert(['name' => 'outer']);
    });

    expect($connection->table('probe_roles')->count())->toBe(2);
});

it('reports a busy database when the write lock stays taken, without leaving the connection stuck', function (): void {
    $connection = sqliteModeProbe($this->sqliteFile, ['busy_timeout' => 50]);
    $worker = sqliteCompetingWorker($this->sqliteFile);
    $worker->exec('BEGIN IMMEDIATE');

    expect(fn () => $connection->transaction(fn () => $connection->table('probe_roles')->insert(['name' => 'late'])))
        ->toThrow(PDOException::class, 'database is locked');

    expect($connection->transactionLevel())->toBe(0)
        ->and($connection->getPdo()->inTransaction())->toBeFalse();

    $worker->exec('ROLLBACK');

    $connection->transaction(fn () => $connection->table('probe_roles')->insert(['name' => 'after']));

    expect($connection->table('probe_roles')->count())->toBe(1);
});

it('keeps deferred transactions available through the configured mode', function (): void {
    $connection = sqliteModeProbe($this->sqliteFile, ['transaction_mode' => 'DEFERRED']);
    $worker = sqliteCompetingWorker($this->sqliteFile);

    $connection->transaction(function () use ($connection, $worker): void {
        $connection->table('probe_roles')->count();

        $worker->exec('BEGIN IMMEDIATE');
        $worker->exec('ROLLBACK');
    });

    expect($connection->getPdo()->inTransaction())->toBeFalse();
});

it('rejects an unknown transaction mode instead of sending it to the database', function (): void {
    $connection = sqliteModeProbe($this->sqliteFile, ['transaction_mode' => 'IMMEDIATE; DROP TABLE probe_roles']);

    expect(fn () => $connection->transaction(fn () => null))
        ->toThrow(InvalidArgumentException::class, 'transaction_mode');

    expect($connection->transactionLevel())->toBe(0);
});
