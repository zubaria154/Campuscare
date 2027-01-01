<?php

namespace App\Http\Controllers;

use App\Events\IssueChanged;
use App\Http\Resources\IssueCommentResource;
use App\Models\Issue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IssueCommentController
{
    public function index(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);

        $comments = $issue->comments()->with(['author:id,name,role', 'parent:id,issue_id,is_internal']);
        if ($request->user()->role === 'student') {
            $comments->where('is_internal', false);
        }

        return IssueCommentResource::collection($comments->oldest()->orderBy('id')->paginate(20));
    }

    public function store(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $data = $request->validate([
            'body' => 'required|string|max:3000',
            'is_internal' => 'sometimes|boolean',
            'parent_id' => 'nullable|integer|min:1',
            'user_id' => 'missing',
            'issue_id' => 'missing',
        ]);
        $actor = $request->user();
        $internal = $request->boolean('is_internal');
        abort_if($internal && $actor->role === 'student', 403);

        return DB::transaction(function () use ($issue, $data, $actor, $internal) {
            $current = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('view', $current);

            $parent = null;
            if (isset($data['parent_id'])) {
                $parent = $current->comments()->where('is_internal', $internal)
                    ->lockForUpdate()->findOrFail($data['parent_id']);
            }

            $comment = $current->comments()->forceCreate([
                'user_id' => $actor->id,
                'body' => $data['body'],
                'is_internal' => $internal,
                'parent_id' => $parent?->id,
            ]);
            event(new IssueChanged($current, 'issue.comment', $internal));
            $comment->setRelation('author', $actor)->setRelation('parent', $parent);

            return response()->json(new IssueCommentResource($comment), 201);
        });
    }
}
