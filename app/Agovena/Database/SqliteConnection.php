<?php

declare(strict_types=1);

namespace App\Agovena\Database;

use Illuminate\Database\SQLiteConnection as BaseSqliteConnection;
use InvalidArgumentException;
use Throwable;

/**
 * Starts SQLite transactions in the configured `transaction_mode` on every supported PHP version.
 *
 * Several PHP workers share one database file. A DEFERRED transaction that reads first and writes
 * later fails at once with "database is locked" when another worker wrote in between, whatever the
 * busy timeout is. IMMEDIATE takes the write lock when the transaction begins, so workers wait for
 * each other instead. Laravel only honours `transaction_mode` on PHP 8.4 and later, because older
 * PDO versions track the transaction state themselves and only see a BEGIN sent through
 * PDO::beginTransaction(). On PHP 8.3 this class lets PDO open its (lock free) deferred transaction
 * and swaps it for one in the configured mode before any statement runs.
 */
final class SqliteConnection extends BaseSqliteConnection
{
    private const MODES = ['DEFERRED', 'IMMEDIATE', 'EXCLUSIVE'];

    protected function executeBeginTransactionStatement(): void
    {
        $mode = $this->transactionMode();
        $pdo = $this->getPdo();

        if (version_compare(PHP_VERSION, '8.4.0', '>=')) {
            $pdo->exec("BEGIN {$mode} TRANSACTION");

            return;
        }

        $pdo->beginTransaction();
        if ($mode === 'DEFERRED') {
            return;
        }

        // A deferred BEGIN holds no lock and nothing ran in it yet, so ending it loses nothing.
        $pdo->exec('ROLLBACK');

        try {
            $pdo->exec("BEGIN {$mode} TRANSACTION");
        } catch (Throwable $exception) {
            // PDO still believes a transaction is open. Open one again so PDO can end its own, then
            // report the original failure (usually a busy database) to the caller.
            $pdo->exec('BEGIN');
            $pdo->rollBack();

            throw $exception;
        }
    }

    /**
     * @return 'DEFERRED'|'IMMEDIATE'|'EXCLUSIVE'
     */
    private function transactionMode(): string
    {
        $configured = $this->getConfig('transaction_mode');
        $mode = strtoupper(trim(is_string($configured) ? $configured : 'DEFERRED'));

        foreach (self::MODES as $allowed) {
            if ($mode === $allowed) {
                return $allowed;
            }
        }

        throw new InvalidArgumentException('The SQLite transaction_mode must be DEFERRED, IMMEDIATE or EXCLUSIVE.');
    }
}
