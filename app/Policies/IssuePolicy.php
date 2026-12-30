<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\User;

class IssuePolicy
{
    public function create(User $user): bool
    {
        return $user->status === 'active' && $user->role === 'student';
    }

    public function view(User $user, Issue $issue): bool
    {
        return $user->status === 'active' && match ($user->role) {
            'admin' => true,
            'staff' => $user->id === $issue->assigned_to,
            'student' => $user->id === $issue->reporter_id,
            default => false,
        };
    }

    public function update(User $user, Issue $issue): bool
    {
        return $user->role === 'student' && $this->view($user, $issue)
            && in_array($issue->status, ['submitted', 'acknowledged', 'assigned', 'in_progress'], true);
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $user->role === 'admin' && $this->view($user, $issue);
    }
}
