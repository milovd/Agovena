<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

/**
 * The change between two periods as the KPI cards show it. Colour is never the only signal: the
 * card pairs the kind with an arrow and the text carries its own sign.
 */
final class KpiTrend
{
    /**
     * @return array{kind: 'up'|'down'|'flat'|'new'|'none', text: string}
     */
    public static function between(int $current, int $previous): array
    {
        if ($current === 0 && $previous === 0) {
            return ['kind' => 'none', 'text' => ''];
        }

        if ($previous === 0) {
            return ['kind' => 'new', 'text' => (string) __('admin.dashboard.kpi.new')];
        }

        $percent = ($current - $previous) / abs($previous) * 100;
        if (abs($percent) < 0.05) {
            return ['kind' => 'flat', 'text' => '0.0%'];
        }

        // Past 100% a decimal only adds noise to a figure that has to fit in a small card.
        $text = number_format(abs($percent), abs($percent) > 100 ? 0 : 1).'%';

        return $percent > 0
            ? ['kind' => 'up', 'text' => '+'.$text]
            : ['kind' => 'down', 'text' => '-'.$text];
    }
}
