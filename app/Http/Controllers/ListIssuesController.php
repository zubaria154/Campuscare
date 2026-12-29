<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListIssuesRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListIssuesController
{
    public function __invoke(ListIssuesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $issues = match ($user->role) {
            'student' => $user->reports(),
            'staff' => $user->assignments(),
            'admin' => Issue::query(),
            default => abort(403),
        };

        $filters = $request->validated();
        $category = $filters['category_id'] ?? $filters['category'] ?? null;
        if ($category !== null) {
            $issues->where('category_id', $category);
        }
        foreach (['status', 'priority'] as $field) {
            if (isset($filters[$field])) {
                $issues->where($field, $filters[$field]);
            }
        }
        if (isset($filters['following'])) {
            $issues->whereHas('followers', fn (Builder $followers) => $followers->whereKey($user->id));
        }
        if (isset($filters['date'])) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], 'UTC');
            $issues->where('created_at', '>=', $start)->where('created_at', '<', $start->addDay());
        }

        // Group every OR inside the visibility scope. Only these fixed columns enter the SQL.
        $terms = [
            [$filters['q'] ?? $filters['search'] ?? null, ['title', 'description']],
            [$filters['location'] ?? null, ['location_building', 'location_floor', 'location_room']],
        ];
        foreach ($terms as [$value, $columns]) {
            if ($value === null) {
                continue;
            }
            $pattern = '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $issues->where(function (Builder $group) use ($columns, $pattern) {
                foreach ($columns as $column) {
                    $group->orWhereRaw("$column LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        $sort = $filters['sort'] ?? 'newest';
        if ($sort === 'priority') {
            $issues->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END");
        }
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $page = $issues->orderBy('created_at', $direction)->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1))
            ->appends($filters);

        return IssueResource::collection($page);
    }
}
