<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/**
 * Child rows that pages and exports read through their parent (order lines, invoice lines,
 * ticket messages, product images) need an index on the parent key. MariaDB creates one for
 * every foreign key; SQLite and PostgreSQL do not, so without these the order export and the
 * order, invoice and account pages scan the whole child table per parent.
 */
dataset('parent keys', [
    ['order_items', 'order_id'],
    ['order_items', 'product_id'],
    ['invoice_items', 'invoice_id'],
    ['credit_note_items', 'credit_note_id'],
    ['debit_note_items', 'debit_note_id'],
    ['product_images', 'product_id'],
    ['products', 'category_id'],
    ['tickets', 'customer_id'],
    ['ticket_messages', 'ticket_id'],
    ['subscriptions', 'order_id'],
    ['subscriptions', 'order_item_id'],
    ['subscriptions', 'product_id'],
]);

test('a parent key that pages look rows up by has an index that starts with it', function (string $table, string $column): void {
    $leading = collect(Schema::getIndexes($table))
        ->map(fn (array $index): string => (string) ($index['columns'][0] ?? ''))
        ->all();

    expect($leading)->toContain($column);
})->with('parent keys');
