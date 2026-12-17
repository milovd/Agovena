<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Sources;

/**
 * One record an import source hands to Core: an Agovena entity in its canonical shape.
 *
 * `id` is the identifier within the source and entity ("12", or "12-5" for product 12 with
 * plan 5); Core stores it as "<source>:<id>". Fields that refer to an earlier entity hold that
 * record's source id. Amounts are integers in minor units, currencies ISO 4217 codes, dates
 * strings Carbon can parse. `data` per entity, required fields before the semicolon:
 *
 * - category: name; description, parent (category id)
 * - product: name, price, currency; description, category, sku, prices (list of currency and
 *   amount), billing ("one_time" or "recurring"), interval (day, week, month, year),
 *   interval_count, options (list of key, label, type, required, price, choices: value,
 *   label, price)
 * - customer: email, name; password_hash, email_verified_at, created_at, address (company,
 *   line1, line2, city, region, postal_code, country, phone), properties (key to value),
 *   addresses (more address book entries: label, name and the address fields)
 * - discount_code: code, type ("percent" or "fixed"), value; currency, starts_at, ends_at,
 *   max_uses, max_uses_per_customer, active
 * - order: number, customer, currency, status ("paid", "pending", "cancelled"), items
 *   (product, label, quantity, unit_amount, options: list of label and value); created_at
 * - invoice: number, customer, currency, status ("issued", "paid", "void"), issued_at, items
 *   (label, quantity, unit_amount; product), order (an order id) or order_number (Core then
 *   creates a historical order for it); due_at, paid_at, prices_include_tax, tax_rate_name,
 *   tax_rate_bps, tax_amount (the tax the source charged, instead of computing it from the
 *   rate), credit_amount (account balance the source applied, deducted from the total),
 *   expected_total (the source's total: a record whose total differs fails instead of being
 *   imported with another amount), billing (name, company, line1, line2, city, region,
 *   postal_code, country, phone), transactions (amount, status "succeeded" or another;
 *   reference, gateway, refunded_amount, paid_at)
 * - credit_balance: customer, amount, currency
 * - subscription: number, customer, product, status, interval, interval_count, price,
 *   currency; quantity, order, current_period_start, current_period_end, cancelled_at,
 *   ended_at, next_billing_at
 * - service: number, customer, status; product, order, subscription, external_ref, meta,
 *   created_at, activated_at, suspended_at, terminated_at
 * - domain: number, customer, domain, status (pending, active, transfer_pending, expired,
 *   cancelled); order, product, registered_at, expires_at, auto_renew, meta
 * - ticket: number, customer, subject; status, priority, department, created_at, order,
 *   service or domain, messages (author "customer" or "staff", body; created_at)
 *
 * `warnings` are codes Core reports (see imports.warnings) or a package translation key.
 * A record with a `skipReason` is counted and reported but not written.
 */
final readonly class SourceRecord
{
    /** Entities in import order: a record only refers to records of earlier entities. */
    public const ENTITIES = [
        'category',
        'product',
        'customer',
        'discount_code',
        'order',
        'invoice',
        'credit_balance',
        'subscription',
        'service',
        'domain',
        'ticket',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $entity,
        public string $id,
        public string $label,
        public array $data,
        public array $warnings = [],
        public ?string $skipReason = null,
    ) {
        if (! in_array($entity, self::ENTITIES, true)) {
            throw new \InvalidArgumentException('Unknown import entity.');
        }
        if (preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $id) !== 1) {
            throw new \InvalidArgumentException('Import record identifiers are short identifiers.');
        }
    }
}
