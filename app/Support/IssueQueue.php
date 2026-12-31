<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class IssueQueue
{
    public const FILTER_RULES = [
        'days' => 'sometimes|required|integer|in:0,7,30,90',
        'department_id' => 'bail|sometimes|required|integer|min:1|exists:departments,id',
        'building' => 'sometimes|required|string|max:255',
    ];

    // Apply the same dashboard selection to an already role-scoped query.
    public static function filter(Builder $issues, array $filters): void
    {
        if (isset($filters['department_id'])) {
            $issues->where('issues.department_id', $filters['department_id']);
        }
        if (isset($filters['building'])) {
            $issues->where('issues.location_building', $filters['building']);
        }
        $days = (int) ($filters['days'] ?? 0);
        if ($days > 0) {
            $end = today('UTC')->addDay();
            $issues->where('issues.created_at', '>=', $end->copy()->subDays($days))
                ->where('issues.created_at', '<', $end);
        }
    }

    public static function byPriority(Builder $issues, string $tieDirection = 'asc'): Builder
    {
        return $issues->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('created_at', $tieDirection)->orderBy('id', $tieDirection);
    }
}
