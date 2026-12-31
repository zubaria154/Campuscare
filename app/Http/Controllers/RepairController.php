<?php

namespace App\Http\Controllers;

use App\Http\Resources\IssueResource;
use App\Models\Comment;
use App\Models\Issue;
use App\Services\ReportUpdates;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RepairController
{
    private const NEXT = [
        'submitted' => 'acknowledged',
        'acknowledged' => 'assigned',
        'assigned' => 'in_progress',
        'in_progress' => 'resolved',
        'resolved' => 'closed',
    ];

    public function transition(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        abort_if($request->user()->role === 'student', 403);
        $data = $request->validate([
            'status' => 'required|string|in:acknowledged,assigned,in_progress,resolved,closed',
            'department_id' => 'required_if:status,assigned|prohibited_unless:status,assigned|integer',
            'assigned_to' => 'required_if:status,assigned|prohibited_unless:status,assigned|integer',
            'note' => 'nullable|string|max:1000',
            'changed_by' => 'missing',
            'target_hours' => 'missing',
            'resolved_at' => 'missing',
        ]);
        return DB::transaction(function () use ($request, $issue, $data) {
            $row = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('view', $row);
            $target = $data['status'];
            $actor = $request->user();
            if ($actor->role !== 'admin') {
                abort_unless($actor->role === 'staff' && $actor->department_id === $row->department_id
                    && in_array($target, ['in_progress', 'resolved'], true), 403);
            }
            abort_unless((self::NEXT[$row->status] ?? null) === $target, 409, 'Status changed or step unavailable. Refresh this report.');
            if ($target === 'assigned') {
                $staff = User::where('role', 'staff')->where('status', 'active')
                    ->where('department_id', $data['department_id'])->lockForUpdate()->find($data['assigned_to']);
                if (!$staff) {
                    throw ValidationException::withMessages(['assigned_to' => 'Choose active staff in this department.']);
                }
                $row->department_id = $staff->department_id;
                $row->target_hours = DB::table('departments')->where('id', $staff->department_id)->value('slas_hours');
                $row->assigned_to = $staff->id;
                $row->followers()->syncWithoutDetaching([$staff->id]);
            }
            $previous = $row->status;
            $row->status = $target;
            if ($target === 'resolved') {
                $row->resolved_at = now();
            }
            $row->save();
            $row->history()->forceCreate(['changed_by' => $actor->id, 'old_status' => $previous,
                'new_status' => $target, 'note' => $data['note'] ?? null]);
            DB::table('audit_logs')->insert(['user_id' => $actor->id, 'action' => 'issue.'.$target,
                'details' => json_encode($row->only(['id', 'department_id', 'assigned_to', 'status']))]);
            ReportUpdates::record($row, $actor->id, $target);
            return new IssueResource($row->load(['assignee', 'department', 'history' => fn ($q) => $q->orderBy('id')]));
        });
    }

    public function comments(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);
        $query = $issue->comments()->with([
            'author:id,name,role',
            'parent' => function ($q) use ($issue, $request) {
                $q->where('issue_id', $issue->id)->select(['id','body','user_id','is_internal'])->with('author:id,name,role');
                if ($request->user()->role === 'student') {
                    $q->where('is_internal', false);
                }
            },
        ]);
        if ($request->user()->role === 'student') {
            $query->where('is_internal', false);
        }
        $page = $query->orderByDesc('id')->paginate(20, ['id', 'parent_id', 'user_id', 'body', 'is_internal', 'created_at']);
        // A legacy reply can refer to another issue or audience. Hide the link as well as the text.
        return $page->through(function (Comment $comment) {
            $parent = $comment->parent;
            if (!$parent || (bool) $parent->is_internal !== (bool) $comment->is_internal) {
                $comment->parent_id = null;
                $comment->setRelation('parent', null);
            } else {
                $parent->makeHidden('is_internal');
            }
            return $comment;
        });
    }

    public function postComment(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $data = $request->validate([
            'body' => 'required|string|max:3000',
            'is_internal' => 'sometimes|boolean',
            'parent_id' => 'nullable|integer|min:1',
            'user_id' => 'missing',
            'issue_id' => 'missing',
        ]);
        $internal = $request->boolean('is_internal');
        abort_if($internal && $request->user()->role === 'student', 403, 'Only staff and administrators can write internal notes.');
        return DB::transaction(function () use ($issue, $request, $data, $internal) {
            $row = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('view', $row);
            $parent = $data['parent_id'] ?? null;
            if ($parent !== null) {
                $row->comments()->where('is_internal', $internal)->lockForUpdate()->findOrFail($parent);
            }
            $comment = $row->comments()->forceCreate([
                'parent_id' => $parent,
                'user_id' => $request->user()->id, 'body' => $data['body'], 'is_internal' => $internal,
            ]);
            ReportUpdates::record($row, $request->user()->id, $internal ? 'internal' : 'comment', $internal);
            return response()->json(['id' => $comment->id], 201);
        });
    }

    public function moderate(Request $request, Issue $issue, int $comment)
    {
        Gate::authorize('manage-repairs');
        return DB::transaction(function () use ($issue, $comment, $request) {
            $item = $issue->comments()->lockForUpdate()->findOrFail($comment);
            DB::table('audit_logs')->insert(['user_id' => $request->user()->id, 'action' => 'comment.removed',
                'details' => json_encode(['issue_id' => $issue->id, 'comment_id' => $comment])]);
            ReportUpdates::record($issue, $request->user()->id, 'moderated', (bool) $item->is_internal);
            $item->delete();
            return response()->noContent();
        });
    }
}
