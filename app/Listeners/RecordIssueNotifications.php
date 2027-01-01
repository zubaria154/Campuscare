<?php

namespace App\Listeners;

use App\Events\IssueChanged;
use App\Jobs\PublishInboxUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class RecordIssueNotifications
{
    public function handle(IssueChanged $event): void
    {
        // Include the actor so their other devices also refresh.
        $issue = $event->issue;
        $ids = User::where('status', 'active')->where(function ($query) use ($issue, $event) {
            $query->where('role', 'admin')
                ->orWhere(fn ($q) => $q->where('role', 'staff')->whereKey($issue->assigned_to));
            if (! $event->internal) {
                $query->orWhere(fn ($q) => $q->where('role', 'student')->whereKey($issue->reporter_id));
            }
        })->pluck('id');

        $data = json_encode(['issue_id' => $issue->id, 'status' => $issue->status], JSON_THROW_ON_ERROR);
        $now = now();
        DB::table('notifications')->insert($ids->map(fn ($id) => [
            'id' => (string) Str::uuid(),
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $id,
            'type' => $event->kind,
            'data' => $data,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());

        if (config('broadcasting.default') === 'pusher') {
            DB::afterCommit(function () use ($ids) {
                foreach ($ids->chunk(100) as $batch) {
                    try {
                        dispatch((new PublishInboxUpdate($batch->values()->all()))->onQueue('notifications'));
                    } catch (Throwable $error) {
                        // A queue outage cannot undo the committed report or its photo.
                        report($error);
                    }
                }
            });
        }
    }
}
