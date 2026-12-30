<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Services\ReportUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardController
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'staff'], true), 403);
        $input = $request->validate(['days' => 'sometimes|integer|in:0,7,30,90']);
        $days = (int) ($input['days'] ?? 0);
        $base = Issue::query();
        if ($user->role === 'staff') {
            $base->where('assigned_to', $user->id);
        }
        if ($days) {
            $base->where('issues.created_at', '>=', today()->subDays($days - 1));
        }
        $counts = (clone $base)->selectRaw('status, COUNT(*) as qty')->groupBy('status')->pluck('qty', 'status');
        $resolved = ($counts['resolved'] ?? 0) + ($counts['closed'] ?? 0);
        $seconds = DB::getDriverName() === 'sqlite'
            ? "(strftime('%s',resolved_at) - strftime('%s',created_at))"
            : 'TIMESTAMPDIFF(SECOND, created_at, resolved_at)';
        $time = (clone $base)->whereIn('status', ['resolved', 'closed'])->whereColumn('resolved_at', '>=', 'created_at')
            ->selectRaw("COUNT(*) as measured, AVG($seconds) as duration, COUNT(target_hours) as eligible,
                SUM(CASE WHEN $seconds <= target_hours * 3600 THEN 1 ELSE 0 END) as met")->first();
        $reviews = DB::table('feedback')->whereIn('issue_id', (clone $base)->select('id'))
            ->selectRaw('COUNT(*) as qty, AVG(rating) as average')->first();
        $queue = (clone $base)->whereNotIn('status', ['resolved','closed'])
            ->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('created_at')->orderBy('id')->limit(8)
            ->get(['id','title','priority','status','location_building','location_room']);
        $result = [
            'total' => $counts->sum(), 'open' => $counts->sum() - $resolved, 'resolved' => $resolved,
            'statuses' => $counts, 'queue' => $queue,
            'measured' => (int) $time->measured,
            'mean_hours' => $time->measured ? round($time->duration / 3600, 2) : null,
            'eligible' => (int) $time->eligible, 'met' => (int) $time->met,
            'sla' => $time->eligible ? round(100 * $time->met / $time->eligible, 1) : null,
            'rating_count' => (int) $reviews->qty, 'rating' => $reviews->qty ? round($reviews->average, 2) : null,
        ];
        if ($user->role === 'admin') {
            $result['categories'] = (clone $base)->join('categories', 'categories.id', '=', 'issues.category_id')
                ->selectRaw('categories.name as label, issues.category_id as id, COUNT(*) as qty')
                ->groupBy('categories.name', 'issues.category_id')->orderByDesc('qty')->get();
            $result['buildings'] = (clone $base)->selectRaw('location_building as label, COUNT(*) as qty')
                ->groupBy('location_building')->orderByDesc('qty')->get();
        }
        return $result;
    }

    public function rate(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $user = $request->user();
        abort_unless($user->role === 'student' && $issue->reporter_id === $user->id, 403);
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:1000']);
        return DB::transaction(function () use ($issue, $data, $user) {
            $row = Issue::lockForUpdate()->findOrFail($issue->id);
            abort_unless(in_array($row->status, ['resolved','closed'], true), 409, 'This repair is still open.');
            abort_if($row->feedback()->where('user_id', $user->id)->exists(), 409, 'This report has already been rated.');
            $review = $row->feedback()->forceCreate(['user_id' => $user->id] + $data);
            ReportUpdates::record($row, $user->id, 'feedback');
            return response()->json(['data' => $review->only(['rating','comment'])], 201);
        });
    }
}
