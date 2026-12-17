<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;

/**
 * A SQLite copy of another platform's database for importer tests, built from a JSON fixture
 * in tests/fixtures/imports ({"schema": table to columns, "rows": table to rows}), optionally
 * changed or grown by the test.
 */
final class SourceDatabaseFixture
{
    /** @var array<string, array{schema: array<string, list<array{name: string, type: string, nullable: bool}>>, rows: array<string, list<array<string, mixed>>>}> */
    private static array $fixtures = [];

    /** @return array{schema: array<string, list<array{name: string, type: string, nullable: bool}>>, rows: array<string, list<array<string, mixed>>>} */
    public static function data(string $file): array
    {
        if (! isset(self::$fixtures[$file])) {
            /** @var array{schema: array<string, list<array{name: string, type: string, nullable: bool}>>, rows: array<string, list<array<string, mixed>>>} $fixture */
            $fixture = json_decode((string) file_get_contents(base_path('tests/fixtures/imports/'.$file)), true, flags: JSON_THROW_ON_ERROR);
            self::$fixtures[$file] = $fixture;
        }

        return self::$fixtures[$file];
    }

    /**
     * A database file with the fixture, after $change edited the rows.
     *
     * @param  (callable(array<string, list<array<string, mixed>>>): array<string, list<array<string, mixed>>>)|null  $change
     */
    public static function create(string $file, string $path, ?callable $change = null): string
    {
        $data = self::data($file);
        $rows = $change !== null ? $change($data['rows']) : $data['rows'];

        if (is_file($path)) {
            unlink($path);
        }
        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = OFF');
        $pdo->exec('PRAGMA synchronous = OFF');
        $pdo->beginTransaction();
        foreach ($data['schema'] as $table => $columns) {
            $definitions = array_map(static fn (array $column): string => '"'.$column['name'].'" '.strtoupper($column['type']).($column['nullable'] ? '' : ($column['name'] === 'id' ? ' PRIMARY KEY' : '')), $columns);
            $pdo->exec('CREATE TABLE "'.$table.'" ('.implode(', ', $definitions).')');
            $names = array_column($columns, 'name');
            $insert = $pdo->prepare('INSERT INTO "'.$table.'" ("'.implode('", "', $names).'") VALUES ('.implode(', ', array_fill(0, count($names), '?')).')');
            foreach ($rows[$table] ?? [] as $row) {
                $insert->execute(array_map(static fn (string $name): mixed => $row[$name] ?? null, $names));
            }
        }
        $pdo->commit();

        return $path;
    }

    /**
     * The next free id of a table in a set of rows.
     *
     * @param  array<string, list<array<string, mixed>>>  $rows
     */
    public static function nextId(array $rows, string $table): int
    {
        return (int) max([0, ...array_column($rows[$table] ?? [], 'id')]) + 1;
    }
}
