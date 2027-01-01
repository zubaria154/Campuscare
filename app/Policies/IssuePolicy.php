<?php

namespace App\Policies;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;

class IssuePolicy
{
    public function create(User $user): bool
    {
        return $user->role === 'student';
    }

    public function view(User $user, Issue $issue): bool
    {
        return match ($user->role) {
            'admin' => true,
            'staff' => $issue->assigned_to === $user->id,
            'student' => $issue->reporter_id === $user->id,
            default => false,
        };
    }

    public function rate(User $user, Issue $issue): bool
    {
        return $user->role === 'student' && $this->view($user, $issue);
    }

    public function update(User $user, Issue $issue): bool
    {
        return $user->role === 'admin' || ($user->role === 'student'
            && $this->view($user, $issue) && $issue->assigned_to === null
            && in_array($issue->status, ['submitted', 'acknowledged'], true));
    }

    public function transition(User $user, Issue $issue, IssueStatus $next): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        return $user->role === 'staff' && $this->view($user, $issue)
            && $issue->department_id !== null && $user->department_id === $issue->department_id
            && in_array($next, [IssueStatus::InProgress, IssueStatus::Resolved], true);
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $user->role === 'admin';
    }
}
