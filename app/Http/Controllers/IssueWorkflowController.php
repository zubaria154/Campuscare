<?php

namespace App\Http\Controllers;

use App\Events\IssueChanged;
use App\Enums\IssueStatus;
use App\Http\Resources\IssueHistoryResource;
use App\Http\Resources\IssueResource;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IssueWorkflowController
{
    public function history(Issue $issue)
    {
        Gate::authorize('view', $issue);

        return IssueHistoryResource::collection($issue->history()->orderBy('id')->get());
    }

    public function transition(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $assignment = ['required_if:status,assigned', 'missing_unless:status,assigned', 'integer', 'min:1'];
        $data = $request->validate([
            'status' => ['required', 'string', Rule::enum(IssueStatus::class)],
            'assigned_to' => $assignment,
            'department_id' => $assignment,
            'note' => 'nullable|string|max:1000',
            'changed_by' => 'missing',
            'target_hours' => 'missing',
            'resolved_at' => 'missing',
        ]);

        return DB::transaction(function () use ($request, $issue, $data) {
            // Check access and the current step again after waiting for concurrent updates.
            $current = Issue::lockForUpdate()->findOrFail($issue->id);
            $next = IssueStatus::from($data['status']);
            Gate::authorize('transition', [$current, $next]);
            $previous = IssueStatus::from($current->status);
            abort_if($previous->next() !== $next, 409, 'This step is unavailable. Refresh the issue.');

            if ($next === IssueStatus::Assigned) {
                $this->assign($current, $data['department_id'], $data['assigned_to']);
            }
            if ($next === IssueStatus::Resolved) {
                $current->resolved_at = now();
            }
            $current->status = $next->value;
            $current->save();

            $current->history()->forceCreate([
                'changed_by' => $request->user()->id,
                'old_status' => $previous->value,
                'new_status' => $next->value,
                'note' => $data['note'] ?? null,
            ]);
            AuditLog::forceCreate([
                'user_id' => $request->user()->id,
                'action' => 'issue.'.$next->value,
                'details' => ['issue_id' => $current->id] + $current->only([
                    'department_id', 'assigned_to', 'status', 'target_hours',
                ]),
            ]);

            event(new IssueChanged($current, 'issue.status'));
            return response()->json(new IssueResource($current->load([
                'history' => fn ($query) => $query->orderBy('id'),
            ])));
        });
    }

    private function assign(Issue $issue, int $departmentId, int $staffId): void
    {
        $department = Department::lockForUpdate()->find($departmentId);
        if (! $department) {
            throw ValidationException::withMessages(['department_id' => 'Choose an existing department.']);
        }

        $staff = User::where('department_id', $department->id)
            ->where('role', 'staff')->where('status', 'active')->lockForUpdate()->find($staffId);
        if (! $staff) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose active staff in this department.']);
        }

        $issue->department_id = $department->id;
        $issue->target_hours = $department->slas_hours;
        $issue->assigned_to = $staff->id;
        $issue->followers()->syncWithoutDetaching([$staff->id]);
    }
}
