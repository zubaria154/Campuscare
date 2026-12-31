<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController
{
    public function register(AccountRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $user = new User($request->safe()->only(['name', 'email', 'password']));
            $user->department_id = $request->validated('department_id');
            $user->status = 'pending';
            $user->role = 'student';
            $user->save();

            // A registration token can only check approval status and sign out.
            $token = $user->createToken('pending', ['profile'], now()->addMinutes(30));
            return $this->credentials($user, $token, 201);
        });
    }

    public function login(AccountRequest $request)
    {
        $user = User::where('email', $request->validated('email'))->first();
        if (!$user || !Hash::check($request->validated('password'), $user->password)) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }
        abort_unless($user->status === 'active', 403, 'Account is not active.');
        $expiry = $request->boolean('remember') ? now()->addDays(30) : now()->addHours(2);
        $token = $user->createToken('portal', ['profile', 'portal', 'role:'.$user->role,
            'version:'.$user->session_version], $expiry);
        return $this->credentials($user, $token, 200);
    }

    private function credentials($user, $token, int $status)
    {
        return response()->json([
            'user' => new AccountResource($user),
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
        ], $status)->header('Cache-Control', 'no-store');
    }

    public function me(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('portal') || ($user->status === 'pending'
            && $user->tokenCan('profile') && !$user->tokenCan('portal')), 403);
        return response()->json(new AccountResource($request->user()))->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out']);
    }

    public function approve(User $user, Request $request)
    {
        return DB::transaction(function () use ($user, $request) {
            $student = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($student->role === 'student' && $student->status === 'pending', 409);
            $student->status = 'active';
            $student->save();
            $student->tokens()->delete();
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id, 'action' => 'student.approved',
                'details' => json_encode(['user_id' => $student->id]),
            ]);
            return response()->json(new AccountResource($student));
        });
    }
}
