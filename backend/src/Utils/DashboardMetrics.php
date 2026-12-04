<?php

declare(strict_types=1);

namespace App\Utils;

final class DashboardMetrics
{
    /** A positive count with a zero comparison baseline has no defined percentage change. */
    public static function percentChange(int $current, int $previous): ?int
    {
        if ($previous === 0) {
            return $current === 0 ? 0 : null;
        }
        return (int) round(($current - $previous) / $previous * 100);
    }

    /** Active and converted trends compare creation-month cohorts using their current status, not historical snapshots. */
    public static function fromCounts(array $counts): array
    {
        $count = static fn (string $key): int => (int) ($counts[$key] ?? 0);
        return [
            'total_leads_month' => $count('total_leads_month'),
            'percent_change_total' => self::percentChange(
                $count('total_leads_month'),
                $count('total_leads_last_month')
            ),
            'active_opportunities' => $count('active_opportunities'),
            'percent_change_active' => self::percentChange($count('active_this_month'), $count('active_last_month')),
            'converted_leads' => $count('converted_leads'),
            'percent_change_converted' => self::percentChange(
                $count('converted_this_month'),
                $count('converted_last_month')
            ),
        ];
    }
}
