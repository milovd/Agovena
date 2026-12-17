<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Agovena\Imports\Contracts\ImportSource;
use App\Agovena\Imports\Contracts\ImportSourceReader;
use App\Agovena\Imports\Sources\ImportConnectionCheck;
use App\Agovena\Imports\Sources\ImportConnectionField;
use App\Agovena\Imports\Sources\SourceRecord;

/**
 * An import source that hands out records from memory, for tests of Core's import pipeline
 * without an importer Extension.
 */
final class FakeImportSource implements ImportSource
{
    /** @var list<array<string, string>> connections the source was opened or tested with */
    public array $seen = [];

    /**
     * @param  array<string, list<SourceRecord>>  $records
     */
    public function __construct(
        public array $records = [],
        private readonly string $id = 'fake',
        public ?\Throwable $openFailure = null,
    ) {}

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return 'Fake platform';
    }

    public function description(): string
    {
        return 'Records from memory for tests.';
    }

    public function connectionFields(): array
    {
        return [
            new ImportConnectionField('host', 'Host'),
            new ImportConnectionField('password', 'Password', type: 'password'),
        ];
    }

    public function testConnection(#[\SensitiveParameter] array $connection): ImportConnectionCheck
    {
        $this->seen[] = $connection;
        if (($connection['host'] ?? '') === 'unreachable') {
            return ImportConnectionCheck::failed('Could not connect.');
        }

        return new ImportConnectionCheck(true, 'Connected to the fake platform.', '1.0', array_map('count', $this->records));
    }

    public function open(#[\SensitiveParameter] array $connection): ImportSourceReader
    {
        $this->seen[] = $connection;
        if ($this->openFailure !== null) {
            throw $this->openFailure;
        }
        $records = $this->records;

        return new class($records) implements ImportSourceReader
        {
            /** @param  array<string, list<SourceRecord>>  $records */
            public function __construct(private readonly array $records) {}

            public function entities(): array
            {
                return array_keys($this->records);
            }

            public function count(string $entity): int
            {
                return count($this->records[$entity] ?? []);
            }

            public function records(string $entity): iterable
            {
                yield from $this->records[$entity] ?? [];
            }

            public function close(): void {}
        };
    }

    public function limitations(): array
    {
        return ['The fake platform has no limits.'];
    }

    /** @return array<string, list<SourceRecord>> a small shop: a customer with a paid order and invoice */
    public static function shop(string $email = 'buyer@example.test'): array
    {
        return [
            'category' => [new SourceRecord('category', '1', 'Hosting', ['name' => 'Hosting'])],
            'product' => [new SourceRecord('product', '1', 'Starter', ['name' => 'Starter', 'price' => 1000, 'currency' => 'EUR', 'category' => '1', 'billing' => 'recurring', 'interval' => 'month', 'interval_count' => 1])],
            'customer' => [new SourceRecord('customer', '1', $email, ['email' => $email, 'name' => 'Buyer One', 'email_verified_at' => '2026-01-01 00:00:00'])],
            'order' => [new SourceRecord('order', '1', 'FAKE-1', ['number' => 'FAKE-1', 'customer' => '1', 'currency' => 'EUR', 'status' => 'paid', 'created_at' => '2026-01-01 00:00:00', 'items' => [['product' => '1', 'label' => 'Starter', 'quantity' => 1, 'unit_amount' => 1000]]])],
            'invoice' => [new SourceRecord('invoice', '1', 'F-2026-1', ['number' => 'F-2026-1', 'customer' => '1', 'currency' => 'EUR', 'status' => 'paid', 'issued_at' => '2026-01-01 00:00:00', 'order' => '1', 'prices_include_tax' => true, 'tax_rate_bps' => 2100, 'tax_rate_name' => 'VAT', 'items' => [['label' => 'Starter', 'quantity' => 1, 'unit_amount' => 1000]], 'transactions' => [['amount' => 1000, 'status' => 'succeeded', 'reference' => 'tx_1', 'gateway' => 'card', 'paid_at' => '2026-01-01 00:05:00']]])],
            'ticket' => [new SourceRecord('ticket', '1', 'FAKE-T-1', ['number' => 'FAKE-T-1', 'customer' => '1', 'subject' => 'Hello', 'messages' => [['author' => 'customer', 'body' => 'Hi there']]])],
        ];
    }
}
