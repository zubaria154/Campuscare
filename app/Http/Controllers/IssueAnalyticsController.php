<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class IssueAnalyticsController
{
    public function summary(Request $request): array
    {
        $metrics = $this->metrics($this->issues($request));

        // Preserve the group API names alongside the dashboard's reporting conventions.
        return [
            'total_issues' => $metrics['total'],
            'open' => $metrics['open'],
            'in_progress' => $metrics['statuses']['in_progress'],
            'resolved' => $metrics['resolved'],
            'measured' => $metrics['measured'],
            'avg_resolution_hours' => $metrics['mean_hours'],
            'eligible' => $metrics['eligible'],
            'met' => $metrics['met'],
            'sla' => $metrics['sla'],
        ];
    }

    public function byCategory(Request $request): array
    {
        return $this->categories($this->issues($request))
            ->map(fn ($row) => ['category' => $row->label, 'count' => (int) $row->qty])->all();
    }

    public function dashboard(Request $request): array
    {
        $issues = $this->issues($request, allowStaff: true);
        $metrics = $this->metrics(clone $issues);
        $ratings = DB::table('feedback')->whereIn('issue_id', (clone $issues)->select('id'))
            ->selectRaw('COUNT(*) AS qty, AVG(rating) AS average')->first();

        $metrics['rating_count'] = (int) $ratings->qty;
        $metrics['rating'] = $ratings->qty ? round((float) $ratings->average, 2) : null;
        $metrics['queue'] = (clone $issues)->whereNotIn('status', ['resolved', 'closed'])
            ->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->oldest()->orderBy('id')->limit(8)->toBase()
            ->get(['id', 'title', 'priority', 'status', 'location_building', 'location_room']);

        if ($request->user()->role === 'admin') {
            $metrics['categories'] = $this->categories(clone $issues);
            $metrics['buildings'] = $issues->selectRaw('location_building AS label, COUNT(*) AS qty')
                ->groupBy('location_building')->orderByDesc('qty')->orderBy('location_building')
                ->toBase()->get();
        }

        return $metrics;
    }

    private function issues(Request $request, bool $allowStaff = false): Builder
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' || ($allowStaff && $user->role === 'staff'), 403);
        $filters = $request->validate([
            'days' => 'sometimes|required|integer|in:0,7,30,90',
            'department_id' => 'bail|sometimes|required|integer|min:1|exists:departments,id',
            'building' => 'sometimes|required|string|max:255',
        ]);

        // Scope before every count, review aggregate and queue query, including subqueries.
        $issues = Issue::query();
        if ($user->role === 'staff') {
            $issues->where('issues.assigned_to', $user->id);
        }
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

        return $issues;
    }

    private function categories(Builder $issues): Collection
    {
        return $issues->join('categories', 'categories.id', '=', 'issues.category_id')
            ->selectRaw('issues.category_id AS id, categories.name AS label, COUNT(*) AS qty')
            ->groupBy('issues.category_id', 'categories.name')
            ->orderByDesc('qty')->orderBy('categories.name')->toBase()->get();
    }

    private function metrics(Builder $issues): array
    {
        $seconds = DB::getDriverName() === 'sqlite'
            ? "strftime('%s', resolved_at) - strftime('%s', created_at)"
            : 'TIMESTAMPDIFF(SECOND, created_at, resolved_at)';

        // A missing duration excludes a repair from timing metrics, never from its status count.
        $timings = $issues->select('status', 'target_hours')
            ->selectRaw("CASE WHEN status IN ('resolved', 'closed') AND resolved_at >= created_at
                THEN $seconds END AS duration");
        $rows = DB::query()->fromSub($timings, 'timings')->groupBy('status')->selectRaw("
            status, COUNT(*) AS qty, COUNT(duration) AS measured, SUM(duration) AS seconds_total,
            COUNT(CASE WHEN duration IS NOT NULL THEN target_hours END) AS eligible,
            COUNT(CASE WHEN duration <= target_hours * 3600 THEN 1 END) AS met
        ")->get();

        $statuses = array_fill_keys(array_column(IssueStatus::cases(), 'value'), 0);
        foreach ($rows as $row) {
            $statuses[$row->status] = (int) $row->qty;
        }
        $total = array_sum($statuses);
        $resolved = $statuses['resolved'] + $statuses['closed'];
        $measured = $rows->sum('measured');
        $eligible = $rows->sum('eligible');
        $met = $rows->sum('met');

        return [
            'total' => $total,
            'open' => $total - $resolved,
            'resolved' => $resolved,
            'statuses' => $statuses,
            'measured' => $measured,
            'mean_hours' => $measured ? round($rows->sum('seconds_total') / $measured / 3600, 2) : null,
            'eligible' => $eligible,
            'met' => $met,
            'sla' => $eligible ? round(100 * $met / $eligible, 1) : null,
        ];
    }
}
