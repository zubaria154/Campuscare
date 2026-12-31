<?php

use App\Models\Issue;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\RepairController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\IssueController;
use App\Http\Resources\IssueHistoryResource;
use App\Http\Resources\IssueResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    Route::middleware(['auth:sanctum', \App\Http\Middleware\ActiveAccount::class])->group(function () {
        Route::post('/live-ticket', [InboxController::class, 'ticket']);
        Route::get('/notifications', [InboxController::class, 'index']);
        Route::patch('/notifications/{id}', [InboxController::class, 'read'])->where('id', 'all|[a-f0-9-]{36}');
        Route::put('/issues/{issue}/follow', [InboxController::class, 'follow'])->whereNumber('issue');
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/analytics/summary', [DashboardController::class, 'summary']);
        Route::get('/analytics/by-category', [DashboardController::class, 'byCategory']);
        Route::post('/issues/{issue}/feedback', [DashboardController::class, 'rate'])->whereNumber('issue');
        Route::get('/me', [AccountController::class, 'show']);
        Route::patch('/me', [AccountController::class, 'update']);
        Route::get('/departments', fn () => DB::table('departments')->orderBy('name')->get(['id', 'name']));
        Route::get('/students', [AccountController::class, 'students']);
        Route::patch('/students/{id}', [AccountController::class, 'review'])->whereNumber('id');
        Route::get('/categories', fn () => DB::table('categories')->where('is_active', true)->get(['id','name','default_priority']));
        Route::middleware('can:manage-repairs')->group(function () {
            Route::get('/operations/settings', [OperationsController::class, 'settings']);
            Route::put('/operations/settings', [OperationsController::class, 'configure']);
            Route::get('/operations/audit', [OperationsController::class, 'activity']);
            Route::get('/operations/accounts', [OperationsController::class, 'accounts']);
            Route::patch('/operations/accounts/{id}', [OperationsController::class, 'change'])->whereNumber('id');
            Route::get('/directory', [DirectoryController::class, 'index']);
            Route::post('/{kind}', [DirectoryController::class, 'save'])->whereIn('kind', ['categories', 'departments']);
            Route::put('/{kind}/{id}', [DirectoryController::class, 'save'])->whereIn('kind', ['categories', 'departments'])->whereNumber('id');
            Route::delete('/{kind}/{id}', [DirectoryController::class, 'remove'])->whereIn('kind', ['categories', 'departments'])->whereNumber('id');
        });
        Route::patch('/issues/{issue}/status', [RepairController::class, 'transition'])->whereNumber('issue');
        Route::get('/issues/{issue}/history', function (Issue $issue) {
            Gate::authorize('view', $issue);
            return IssueHistoryResource::collection($issue->history()->orderBy('id')->get());
        })->whereNumber('issue');
        Route::get('/issues/{issue}/comments', [RepairController::class, 'comments'])->whereNumber('issue');
        Route::post('/issues/{issue}/comments', [RepairController::class, 'postComment'])->whereNumber('issue');
        Route::delete('/issues/{issue}/comments/{comment}', [RepairController::class, 'moderate'])->whereNumber(['issue', 'comment']);
        Route::get("/issues", \App\Http\Controllers\ListIssuesController::class);
        Route::post('/issues', [IssueController::class, 'store']);
        Route::patch('/issues/{issue}', [IssueController::class, 'update'])->whereNumber('issue');
        Route::put('/issues/{issue}', [IssueController::class, 'update'])->whereNumber('issue');
        Route::delete('/issues/{issue}', [IssueController::class, 'destroy'])->whereNumber('issue');
        Route::get('/issues/{issue}/photos/{attachment}', [IssueController::class, 'photo'])
            ->whereNumber(['issue', 'attachment'])->middleware('signed:relative')->name('issues.photo');
        Route::get('/issues/{issue}', function (Issue $issue) {
            Gate::authorize('view', $issue);
            $issue->setAttribute("following", $issue->followers()->whereKey(request()->user()->id)->exists());
            $issue->load(["feedback", "attachments", "assignee", "department", "history"  => fn ($query) => $query->select("id", "issue_id", "new_status", "created_at", "note")->orderBy("id")]);
            return new IssueResource($issue);
        })->whereNumber('issue');
    });
});
