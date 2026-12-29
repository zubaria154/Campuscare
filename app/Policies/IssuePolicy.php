<?php

namespace App\Policies;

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

    public function update(User $user, Issue $issue): bool
    {
        return $user->role === 'admin' || ($user->role === 'student'
            && $this->view($user, $issue) && $issue->assigned_to === null
            && in_array($issue->status, ['submitted', 'acknowledged'], true));
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $user->role === 'admin';
    }
}
