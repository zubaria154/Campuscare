<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Events\IssueChanged;
use App\Http\Requests\IssueFeedbackRequest;
use App\Models\Feedback;
use App\Models\Issue;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IssueFeedbackController
{
    public function __invoke(IssueFeedbackRequest $request, Issue $issue): JsonResponse
    {
        return DB::transaction(function () use ($request, $issue) {
            // Serialize retries with workflow changes and recheck ownership under the lock.
            $current = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('rate', $current);
            abort_unless(in_array($current->status, IssueStatus::FINISHED, true), 409,
                'Feedback requires a resolved or closed issue.');
            abort_if($current->feedback()->where('user_id', $current->reporter_id)->exists(), 409,
                'You have already rated this issue.');

            $feedback = new Feedback;
            $feedback->user_id = $current->reporter_id;
            $feedback->rating = $request->validated('rating');
            $feedback->comment = $request->validated('comment');
            throw_unless($current->feedback()->save($feedback), 'Unable to save feedback.');

            // The optional notification module publishes a private refresh hint after commit.
            if (class_exists(IssueChanged::class)) {
                event(new IssueChanged($current, 'issue.feedback'));
            }

            return response()->json(['data' => $feedback->only(['rating', 'comment'])], 201);
        });
    }
}
