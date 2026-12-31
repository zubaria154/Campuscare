<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Http\Requests\ListIssuesRequest;
use App\Http\Resources\IssueListResource;
use App\Models\Issue;
use App\Support\IssueQueue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListIssuesController
{
    public function __invoke(ListIssuesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $issues = match ($user->role) {
            'student' => $user->reports()->getQuery(),
            'staff' => $user->assignments()->getQuery(),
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
        IssueQueue::filter($issues, $filters);
        $active = isset($filters['status_group']);
        if ($active || isset($filters['unassigned'])) {
            $issues->whereNotIn('status', IssueStatus::FINISHED);
        }
        if (isset($filters['unassigned'])) {
            $issues->whereNull('assigned_to');
        }

        $viewer = fn (Builder $followers) => $followers->whereKey($user->id);
        $issues->with(['category:id,name', 'department:id,name'])
            ->withExists(['followers as following' => $viewer]);
        if (isset($filters['following'])) {
            $issues->whereHas('followers', $viewer);
        }
        if (isset($filters['date'])) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], 'UTC');
            $issues->where('created_at', '>=', $start)->where('created_at', '<', $start->addDay());
        }

        $keyword = $filters['q'] ?? $filters['search'] ?? null;
        // The queue shows CC-123 and the Vue client shows #123. Both refer to the same issue.
        if ($keyword !== null && preg_match('/^(?:CC-|#)([0-9]+)$/iD', $keyword, $match)) {
            $issues->where('issues.id', $match[1]);
            $keyword = null;
        }

        // Group every OR inside the visibility scope. Only these fixed columns enter the SQL.
        $terms = [
            'keyword' => [$keyword, ['title', 'description']],
            'location' => [$filters['location'] ?? null, ['location_building', 'location_floor', 'location_room']],
        ];
        foreach ($terms as $field => [$value, $columns]) {
            if ($value === null) {
                continue;
            }
            $id = $field === 'keyword' && ctype_digit($value) ? $value : null;
            $pattern = '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $issues->where(function (Builder $group) use ($columns, $pattern, $id) {
                if ($id !== null) {
                    $group->where('issues.id', $id);
                }
                foreach ($columns as $column) {
                    $group->orWhereRaw("$column LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        // The active list opens in dashboard order. Explicit sorts keep their original tie-breaks.
        $sort = $filters['sort'] ?? null;
        if ($active && $sort === null) {
            IssueQueue::byPriority($issues);
        } elseif ($sort === 'priority') {
            IssueQueue::byPriority($issues, 'desc');
        } else {
            $direction = $sort === 'oldest' ? 'asc' : 'desc';
            $issues->orderBy('created_at', $direction)->orderBy('id', $direction);
        }
        $page = $issues->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1))
            ->appends($filters);

        return IssueListResource::collection($page);
    }
}
