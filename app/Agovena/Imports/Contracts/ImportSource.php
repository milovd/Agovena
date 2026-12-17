<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Contracts;

use App\Agovena\Imports\Sources\ImportConnectionCheck;
use App\Agovena\Imports\Sources\ImportConnectionField;

/**
 * Another commerce or billing platform an Extension imports from, such as a hosting billing
 * panel. The Extension knows the source: which connection details it needs, how to reach it
 * read-only and how its data maps to Agovena's import records. Core owns everything else: the
 * encrypted connection, the dry-run, conflicts, the mapping, the queued import, the rollback
 * and the audit trail.
 *
 * A source must never write to the platform it reads from.
 */
interface ImportSource
{
    /**
     * The namespace of the source's identifiers, for example "paymenter": lowercase letters,
     * digits and underscores, at most 32 characters. Imports from the same source share it,
     * which is what makes a repeated import skip records it already imported.
     */
    public function id(): string;

    /** Translated name shown in Admin. */
    public function label(): string;

    /** Translated one-line description shown in Admin. */
    public function description(): string;

    /**
     * The connection details the merchant enters. Values are stored encrypted until the
     * import ran and are never logged.
     *
     * @return list<ImportConnectionField>
     */
    public function connectionFields(): array;

    /**
     * Connect read-only and report what was found. Must not throw for an unreachable source
     * and must not put connection details in the message.
     *
     * @param  array<string, string>  $connection
     */
    public function testConnection(#[\SensitiveParameter] array $connection): ImportConnectionCheck;

    /**
     * Open a read-only session on the source. Throw a RuntimeException with a message that is
     * safe to show (no host, user or password) when the source cannot be opened.
     *
     * @param  array<string, string>  $connection
     */
    public function open(#[\SensitiveParameter] array $connection): ImportSourceReader;

    /**
     * Translated statements of what this source cannot import, shown before the merchant
     * starts and in the report.
     *
     * @return list<string>
     */
    public function limitations(): array;
}
