<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use Carbon\Carbon;

class DashboardDateRangeResolver
{
    /**
     * Resolve current and previous equivalent date ranges from request parameters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     preset: string,
     *     from: Carbon,
     *     to: Carbon,
     *     prev_from: Carbon,
     *     prev_to: Carbon,
     *     days: int
     * }
     */
    public function resolve(array $filters, ?Carbon $now = null): array
    {
        $today = ($now ?? Carbon::now())->copy()->startOfDay();
        $preset = (string) ($filters['preset'] ?? 'this_month');

        if ($preset === 'custom' && ! empty($filters['date_from']) && ! empty($filters['date_to'])) {
            $from = Carbon::createFromFormat('Y-m-d', (string) $filters['date_from'])->startOfDay();
            $to = Carbon::createFromFormat('Y-m-d', (string) $filters['date_to'])->endOfDay();
        } else {
            [$from, $to, $preset] = match ($preset) {
                'today' => [$today->copy()->startOfDay(), $today->copy()->endOfDay(), 'today'],
                'yesterday' => [
                    $today->copy()->subDay()->startOfDay(),
                    $today->copy()->subDay()->endOfDay(),
                    'yesterday',
                ],
                'this_week' => [
                    $today->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay(),
                    $today->copy()->endOfDay(),
                    'this_week',
                ],
                'previous_month' => [
                    $today->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                    $today->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                    'previous_month',
                ],
                default => [
                    $today->copy()->startOfMonth()->startOfDay(),
                    $today->copy()->endOfDay(),
                    'this_month',
                ],
            };
        }

        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

        if ($preset === 'previous_month') {
            $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay();
            $prevTo = $prevFrom->copy()->endOfMonth()->endOfDay();
        } else {
            $prevTo = $from->copy()->subDay()->endOfDay();
            $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();
        }

        return [
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'prev_from' => $prevFrom,
            'prev_to' => $prevTo,
            'days' => $days,
        ];
    }
}
