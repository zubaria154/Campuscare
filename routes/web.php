<?php

use App\Http\Controllers\AccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', function (Request $request) {
        $input = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'remember' => 'sometimes|boolean']);
        $credentials = ['email' => strtolower($input['email']), 'password' => $input['password'], 'status' => 'active'];
        if (!Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            return response()->json(['message' => 'Sign-in failed.'], 401);
        }
        $request->session()->regenerate();
        $request->session()->put('signed_role', Auth::guard('web')->user()->role);
        $request->session()->put('session_version', (int) Auth::guard('web')->user()->session_version);
        return response()->noContent();
    })->middleware('throttle:5,1');

    Route::post('/logout', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    })->middleware('auth:web');
});
