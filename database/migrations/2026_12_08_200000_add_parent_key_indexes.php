<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes on parent keys that pages and exports look child rows up by.
 *
 * MariaDB and MySQL already create an index for every foreign key, so an index is only added
 * where no existing index starts with the column (SQLite, PostgreSQL). Measured on a store with
 * 10,000 orders: the order export counted lines with a full order_items scan per order.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: list<string>, 2: string}> table, columns, index name */
    private const INDEXES = [
        ['order_items', ['order_id'], 'order_items_order_id_index'],
        ['order_items', ['product_id'], 'order_items_product_id_index'],
        ['invoice_items', ['invoice_id'], 'invoice_items_invoice_id_index'],
        ['credit_note_items', ['credit_note_id'], 'credit_note_items_credit_note_id_index'],
        ['debit_note_items', ['debit_note_id'], 'debit_note_items_debit_note_id_index'],
        ['product_images', ['product_id', 'sort'], 'product_images_product_id_sort_index'],
        ['products', ['category_id', 'status'], 'products_category_id_status_index'],
        ['tickets', ['customer_id'], 'tickets_customer_id_index'],
        ['ticket_messages', ['ticket_id'], 'ticket_messages_ticket_id_index'],
        ['subscriptions', ['order_id'], 'subscriptions_order_id_index'],
        ['subscriptions', ['order_item_id'], 'subscriptions_order_item_id_index'],
        ['subscriptions', ['product_id'], 'subscriptions_product_id_index'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $columns, $name]) {
            if (! Schema::hasTable($table) || $this->hasIndexStartingWith($table, $columns[0])) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
                $blueprint->index($columns, $name);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, , $name]) {
            if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($name): void {
                $blueprint->dropIndex($name);
            });
        }
    }

    private function hasIndexStartingWith(string $table, string $column): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'][0] ?? null) === $column) {
                return true;
            }
        }

        return false;
    }
};
