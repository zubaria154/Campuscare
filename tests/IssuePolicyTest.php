<?php

namespace Tests;

use App\Models\Issue;
use App\Models\User;
use App\Policies\IssuePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IssuePolicyTest extends TestCase
{
    public static function permissions(): array
    {
        return [
            'owner' => ['student', 1, 'active', true, true, true, false],
            'other student' => ['student', 3, 'active', true, false, false, false],
            'assigned staff' => ['staff', 2, 'active', false, true, false, false],
            'unassigned staff' => ['staff', 3, 'active', false, false, false, false],
            'administrator' => ['admin', 4, 'active', false, true, false, true],
            'inactive administrator' => ['admin', 4, 'inactive', false, false, false, false],
            'pending owner' => ['student', 1, 'pending', false, false, false, false],
            'unknown role' => ['unknown', 1, 'active', false, false, false, false],
        ];
    }

    #[DataProvider('permissions')]
    public function test_permissions($role, $id, $status, $create, $view, $update, $delete): void
    {
        $user = (new User())->setRawAttributes(compact('role', 'id', 'status'));
        $issue = (new Issue())->setRawAttributes(['reporter_id' => 1, 'assigned_to' => 2, 'status' => 'assigned']);
        $policy = new IssuePolicy();
        self::assertSame($create, $policy->create($user));
        self::assertSame($view, $policy->view($user, $issue));
        self::assertSame($update, $policy->update($user, $issue));
        self::assertSame($delete, $policy->delete($user, $issue));
        $issue->status = 'closed';
        self::assertFalse($policy->update($user, $issue));
    }
}
