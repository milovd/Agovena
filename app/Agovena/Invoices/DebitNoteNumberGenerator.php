<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Agovena\Settings\SettingsRepository;
use App\Models\DebitNote;
use Illuminate\Support\Facades\DB;

/**
 * Debit notes keep their own yearly sequence, separate from invoices and credit notes.
 */
final class DebitNoteNumberGenerator
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    public function next(): string
    {
        return DB::transaction(function (): string {
            $prefix = strtoupper(preg_replace(
                '/[^A-Za-z0-9]/',
                '',
                (string) $this->settings->get('store', 'debit_note_number_prefix', 'DN'),
            ) ?: 'DN');

            $year = now()->format('Y');
            $sequenceKey = "debit_note_sequence_{$year}";
            $next = (int) $this->settings->get('store', $sequenceKey, 0) + 1;
            $number = sprintf('%s-%s-%05d', $prefix, $year, $next);

            while (DebitNote::query()->where('number', $number)->exists()) {
                $next++;
                $number = sprintf('%s-%s-%05d', $prefix, $year, $next);
            }

            $this->settings->set('store', $sequenceKey, $next);

            return $number;
        });
    }
}
