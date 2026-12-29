<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IssueController;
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
            Route::get('categories', fn () => Category::where('is_active', true)->get(['id', 'name', 'default_priority']));
            Route::apiResource('issues', IssueController::class);
            Route::get('attachments/{attachment}', [IssueController::class, 'photo'])
                ->middleware('signed:relative')->name('photo');
        });
    });
});
