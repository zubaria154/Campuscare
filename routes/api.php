<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IssueAnalyticsController;
use App\Http\Controllers\IssueCommentController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\IssueFeedbackController;
use App\Http\Controllers\IssueWorkflowController;
use App\Http\Controllers\ListIssuesController;
use App\Http\Controllers\NotificationController;
use App\Models\Category;
use App\Models\Department;
use Illuminate\Support\Facades\Route;

Route::get('v1/health', fn () => response()->json(['status' => 'ok']));

Route::prefix('v1')->middleware('throttle:portal-api')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:credentials')->name('auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:credentials');
    Route::get('departments', fn () => Department::orderBy('name')->get(['id', 'name']));

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::middleware('can:portal')->group(function () {
            Route::patch('users/{user}/approve', [AuthController::class, 'approve'])->middleware('can:approve-students');
            Route::get('notifications', [NotificationController::class, 'index']);
            Route::patch('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');
            Route::post('broadcasting/auth', [NotificationController::class, 'authorizeChannel']);
            Route::get('categories', fn () => Category::where('is_active', true)->get(['id', 'name', 'default_priority']));
            Route::get('dashboard', [IssueAnalyticsController::class, 'dashboard']);
            Route::get('analytics/summary', [IssueAnalyticsController::class, 'summary']);
            Route::get('analytics/by-category', [IssueAnalyticsController::class, 'byCategory']);
            Route::get('issues', ListIssuesController::class)->name('issues.index');
            Route::apiResource('issues', IssueController::class)->except('index');
            Route::prefix('issues/{issue}')->whereNumber('issue')->group(function () {
                Route::patch('status', [IssueWorkflowController::class, 'transition']);
                Route::get('history', [IssueWorkflowController::class, 'history']);
                Route::post('feedback', IssueFeedbackController::class);
                Route::get('comments', [IssueCommentController::class, 'index']);
                Route::post('comments', [IssueCommentController::class, 'store']);
            });
            Route::get('attachments/{attachment}', [IssueController::class, 'photo'])
                ->middleware('signed:relative')->name('photo');
        });
    });
});
