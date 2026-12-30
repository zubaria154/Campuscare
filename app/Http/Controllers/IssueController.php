<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Services\ReportUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

class IssueController
{
    public function store(ReportRequest $request)
    {
        $file = $request->file('photo');
        $path = $file?->store('reports', 'local');
        abort_if($path === false, 503, 'Unable to store the photo.');
        try {
            $issue = DB::transaction(function () use ($request, $file, $path) {
                $issue = new Issue($request->safe()->except(['photo']));
                $issue->reporter_id = $request->user()->id;
                $issue->status = 'submitted';
                $issue->save();
                DB::table('issue_history')->insert([
                    'issue_id' => $issue->id, 'changed_by' => $issue->reporter_id, 'new_status' => 'submitted',
                ]);
                if ($file) {
                    $issue->attachments()->forceCreate([
                        'filename' => basename($path), 'filepath' => $path,
                        'file_type' => $file->getMimeType(), 'file_size' => $file->getSize(),
                        'uploaded_by' => $issue->reporter_id,
                    ]);
                }
                $issue->followers()->attach($issue->reporter_id);
                ReportUpdates::record($issue, $issue->reporter_id, 'submitted');
                return $issue;
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        return (new IssueResource($issue))->response()->setStatusCode(201);
    }

    public function update(ReportRequest $request, Issue $issue)
    {
        return DB::transaction(function () use ($request, $issue) {
            $locked = Issue::lockForUpdate()->findOrFail($issue->id);
            Gate::authorize('update', $locked);
            $locked->fill($request->validated());
            if ($locked->isDirty()) {
                $this->audit($request, 'issue.updated', $locked, array_keys($locked->getDirty()));
                $locked->save();
                ReportUpdates::record($locked, $request->user()->id, 'edited');
            }
            return new IssueResource($locked);
        });
    }

    public function destroy(Request $request, Issue $issue)
    {
        Gate::authorize('delete', $issue);
        return DB::transaction(function () use ($request, $issue) {
            $locked = Issue::lockForUpdate()->findOrFail($issue->id);
            $this->audit($request, 'issue.deleted', $locked);
            ReportUpdates::record($locked, $request->user()->id, 'deleted');
            $locked->delete();
            return response()->noContent();
        });
    }

    private function audit(Request $request, string $action, Issue $issue, array $fields = []): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id, 'action' => $action,
            'details' => json_encode(['issue_id' => $issue->id, 'status' => $issue->status, 'fields' => $fields]),
        ]);
    }

    public function photo(Issue $issue, int $attachment)
    {
        Gate::authorize('view', $issue);
        $file = $issue->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk('local')->exists($file->filepath), 404);
        return Storage::disk('local')->response($file->filepath, $file->filename, [
            'Content-Type' => $file->file_type,
            'Cache-Control' => 'private, no-store',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
