<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IssueAnalyticsController
{
    private function issues(Request $request): Builder
    {
        abort_unless($request->user()->role === 'admin', 403);
        $input = $request->validate(['days' => 'sometimes|required|integer|in:0,7,30,90']);
        $days = (int) ($input['days'] ?? 0);
        $issues = Issue::query();
        if ($days > 0) {
            $end = today('UTC')->addDay();
            $issues->where('issues.created_at', '>=', $end->copy()->subDays($days))
                ->where('issues.created_at', '<', $end);
        }

        return $issues;
    }

    public function summary(Request $request): array
    {
        $issues = $this->issues($request);
        $seconds = DB::getDriverName() === 'sqlite'
            ? "strftime('%s', resolved_at) - strftime('%s', created_at)"
            : 'TIMESTAMPDIFF(SECOND, created_at, resolved_at)';

        // Invalid timings still count as reports. Only measured repairs with a saved target enter the SLA.
        $timings = $issues->select('status', 'target_hours')
            ->selectRaw("CASE WHEN status IN ('resolved', 'closed') AND resolved_at >= created_at
                THEN $seconds END AS duration");
        $stats = DB::query()->fromSub($timings, 'timings')->selectRaw("
            COUNT(*) AS total,
            COUNT(CASE WHEN status IN ('resolved', 'closed') THEN 1 END) AS resolved,
            COUNT(CASE WHEN status = 'in_progress' THEN 1 END) AS in_progress,
            COUNT(duration) AS measured,
            AVG(duration) AS mean_seconds,
            COUNT(CASE WHEN duration IS NOT NULL THEN target_hours END) AS eligible,
            COUNT(CASE WHEN duration <= target_hours * 3600 THEN 1 END) AS met
        ")->first();

        return [
            'total_issues' => (int) $stats->total,
            'open' => $stats->total - $stats->resolved,
            'in_progress' => (int) $stats->in_progress,
            'resolved' => (int) $stats->resolved,
            'measured' => (int) $stats->measured,
            'avg_resolution_hours' => $stats->measured ? round($stats->mean_seconds / 3600, 2) : null,
            'eligible' => (int) $stats->eligible,
            'met' => (int) $stats->met,
            'sla' => $stats->eligible ? round(100 * $stats->met / $stats->eligible, 1) : null,
        ];
    }

    public function byCategory(Request $request): array
    {
        return $this->issues($request)->join('categories', 'categories.id', '=', 'issues.category_id')
            ->selectRaw('categories.name AS category, COUNT(*) AS count')
            ->groupBy('categories.name')
            ->orderByDesc('count')->orderBy('categories.name')
            ->toBase()->get()->all();
    }
}
