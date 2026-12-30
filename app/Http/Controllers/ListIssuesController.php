<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListIssuesRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListIssuesController
{
    public function __invoke(ListIssuesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = match ($user->role) {
            'student' => $user->reports(),
            'staff' => $user->assignments(),
            'admin' => Issue::query(),
            default => abort(403),
        };
        $filters = $request->validated();
        foreach (['category_id', 'status', 'priority'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (isset($filters['date'])) {
            // Keep the indexed timestamp column bare and use an exclusive UTC upper bound.
            $start = new \DateTimeImmutable($filters['date'], new \DateTimeZone('UTC'));
            $query->where('created_at', '>=', $start)->where('created_at', '<', $start->modify('+1 day'));
        }
        foreach (['q' => ['title', 'description'], 'location' => ['location_building', 'location_floor', 'location_room']] as $key => $columns) {
            if (isset($filters[$key])) {
                $term = strtr($filters[$key], ['!' => '!!', '%' => '!%', '_' => '!_']);
                // Keep each OR group inside the role restriction. Column names are fixed above.
                $query->where(function ($group) use ($columns, $term) {
                    foreach ($columns as $column) {
                        $group->orWhereRaw("$column LIKE ? ESCAPE '!'", ["%$term%"]);
                    }
                });
            }
        }
        if (($filters['sort'] ?? '') === 'priority') {
            $query->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END");
        }
        $direction = ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc';
        $page = $query->orderBy('created_at', $direction)->orderBy('id', $direction)
            ->paginate(10, ['*'], 'page', (int) ($filters['page'] ?? 1))->appends($filters);

        return IssueResource::collection($page);
    }
}
