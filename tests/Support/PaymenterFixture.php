<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * A SQLite copy of a Paymenter database for importer tests: the schema and rows of a real
 * Paymenter 1.6.1 installation (tests/fixtures/imports/paymenter-1.6.1.json, exported from a
 * MariaDB installation seeded through Paymenter's own models), optionally changed or grown.
 */
final class PaymenterFixture
{
    private const FILE = 'paymenter-1.6.1.json';

    /** @return array{schema: array<string, list<array{name: string, type: string, nullable: bool}>>, rows: array<string, list<array<string, mixed>>>} */
    public static function data(): array
    {
        return SourceDatabaseFixture::data(self::FILE);
    }

    /**
     * A database file with the fixture, after $change edited the rows.
     *
     * @param  (callable(array<string, list<array<string, mixed>>>): array<string, list<array<string, mixed>>>)|null  $change
     */
    public static function create(string $path, ?callable $change = null): string
    {
        return SourceDatabaseFixture::create(self::FILE, $path, $change);
    }

    /**
     * The next free id of a table in a set of rows.
     *
     * @param  array<string, list<array<string, mixed>>>  $rows
     */
    public static function nextId(array $rows, string $table): int
    {
        return SourceDatabaseFixture::nextId($rows, $table);
    }
}
