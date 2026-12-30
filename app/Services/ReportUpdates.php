<?php

namespace App\Services;

use App\Jobs\PublishUpdate;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

class ReportUpdates
{
    public static function record(Issue $issue, int $actor, string $type, bool $internal = false): void
    {
        $accounts = User::where('status', 'active')->where(function ($q) use ($issue, $internal) {
            $q->where('role', 'admin');
            if ($issue->assigned_to) {
                $q->orWhere(fn ($s) => $s->where('role', 'staff')->whereKey($issue->assigned_to));
            }
            if (!$internal) {
                $q->orWhere(fn ($s) => $s->where('role', 'student')->whereKey($issue->reporter_id));
            }
        })->where('id', '<>', $actor)->get(['id', 'role']);
        $following = $issue->followers()->pluck('users.id')->all();
        foreach ($accounts as $account) {
            $essential = ($type === 'submitted' && $account->role === 'admin')
                || ($type === 'assigned' && $account->role === 'staff')
                || ($account->id === $issue->reporter_id && !in_array($type, ['comment', 'moderated'], true));
            if (!$essential && !in_array($account->id, $following, true)) {
                continue;
            }
            self::notice($account->id, $issue->id, $type);
        }
        self::signal($accounts->modelKeys());
    }

    private static function notice(int $user, int $issue, string $type): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'report', 'notifiable_type' => User::class,
            'notifiable_id' => $user, 'data' => json_encode(['issue_id' => $issue, 'event' => $type]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function signal(array $ids): void
    {
        if (!$ids || app()->environment('testing')) {
            return;
        }
        // A failed transport must not turn a committed report into a failed submission.
        DB::afterCommit(function () use ($ids) {
            try {
                Queue::push(new PublishUpdate($ids));
            } catch (Throwable $error) {
                report($error);
            }
        });
    }
}
