<?php

namespace App\Http\Controllers;

use App\Events\IssueChanged;
use App\Enums\IssueStatus;
use App\Http\Requests\IssueRequest;
use App\Http\Resources\IssueResource;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Issue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class IssueController
{
    public function store(IssueRequest $request)
    {
        $file = $request->file('photo');
        $path = $file?->store('reports', 'local');
        abort_if($path === false, 500, 'Could not store photo.');
        try {
            $issue = DB::transaction(function () use ($request, $file, $path) {
                $issue = new Issue($request->safe()->except('photo'));
                $issue->reporter_id = $request->user()->id;
                $issue->status = IssueStatus::Submitted->value;
                $issue->priority ??= Category::findOrFail($issue->category_id)->default_priority;
                $issue->save();
                $issue->followers()->attach($issue->reporter_id);
                DB::table('issue_history')->insert([
                    'issue_id' => $issue->id, 'changed_by' => $issue->reporter_id, 'new_status' => $issue->status,
                ]);
                if ($file) {
                    DB::table('attachments')->insert([
                        'issue_id' => $issue->id, 'uploaded_by' => $issue->reporter_id,
                        'filename' => basename($path), 'filepath' => $path,
                        'file_type' => $file->getMimeType(), 'file_size' => $file->getSize(),
                    ]);
                }
                event(new IssueChanged($issue, 'issue.submitted'));
                return $issue;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        return response()->json(new IssueResource($issue->load('attachments')), 201);
    }

    public function show(Issue $issue)
    {
        Gate::authorize('view', $issue);
        return response()->json(new IssueResource($issue->load([
            'feedback' => fn ($query) => $query->where('user_id', $issue->reporter_id),
            'attachments', 'history' => fn ($query) => $query->orderBy('id'),
        ])));
    }

    public function update(IssueRequest $request, Issue $issue)
    {
        abort_if(!$request->validated(), 422, 'Provide at least one editable field.');
        return DB::transaction(function () use ($request, $issue) {
            $current = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('update', $current);
            $current->fill($request->validated());
            // Capture field names before saving so timestamps and report contents stay out of the log.
            $fields = array_keys($current->getDirty());
            if ($fields !== []) {
                throw_unless($current->save(), RuntimeException::class, 'Issue edit was cancelled.');
                $log = AuditLog::forceCreate([
                    'user_id' => $request->user()->id,
                    'action' => 'issue.updated',
                    'details' => ['issue_id' => $current->id, 'status' => $current->status, 'fields' => $fields],
                ]);
                throw_unless($log->exists, RuntimeException::class, 'Issue audit was cancelled.');
            }

            return response()->json(new IssueResource($current));
        });
    }

    public function destroy(Request $request, Issue $issue)
    {
        Gate::authorize('delete', $issue);
        DB::transaction(function () use ($request, $issue) {
            Issue::lockForUpdate()->findOrFail($issue->id)->delete();
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id, 'action' => 'issue.deleted',
                'details' => json_encode(['issue_id' => $issue->id]),
            ]);
        });
        return response()->noContent();
    }

    public function photo(Attachment $attachment)
    {
        Gate::authorize('view', $attachment->issue()->firstOrFail());
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->filepath), 404);
        return $disk->download($attachment->filepath, $attachment->filename, ['Cache-Control' => 'private, no-store']);
    }
}
