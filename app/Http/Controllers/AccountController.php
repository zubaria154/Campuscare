<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AccountController
{
    private const PROFILE = ['id', 'name', 'email', 'role', 'phone', 'department_id'];

    public function register(AccountRequest $request)
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->role = 'student';
        $user->status = 'pending';
        $user->save();

        return response()->json(['status' => 'pending'], 201);
    }

    public function show(Request $request)
    {
        return $request->user()->only(self::PROFILE);
    }

    public function update(AccountRequest $request)
    {
        $user = $request->user();
        $user->forceFill($request->safe()->only(['name', 'email', 'phone', 'department_id']));
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        return $user->only(self::PROFILE);
    }

    public function students(Request $request)
    {
        Gate::authorize('review-students');
        $args = $request->validate(['status' => 'required|in:pending,active,disabled', 'page' => 'sometimes|integer|min:1|max:100000']);
        return User::where('role', 'student')->where('status', $args['status'])
            ->orderByDesc('id')->paginate(10, ['id', 'name', 'email', 'status']);
    }

    public function review(Request $request, int $id)
    {
        Gate::authorize('review-students');
        $action = $request->validate(['action' => 'required|string|in:approve,disable,restore'])['action'];
        [$from, $to] = match ($action) {
            'approve' => ['pending', 'active'],
            'disable' => ['active', 'disabled'],
            'restore' => ['disabled', 'active'],
        };
        return DB::transaction(function () use ($request, $id, $action, $from, $to) {
            $student = User::where('role', 'student')->lockForUpdate()->findOrFail($id);
            if ($student->status !== $from) {
                throw ValidationException::withMessages(['action' => 'Account status changed. Refresh the list.']);
            }
            $student->status = $to;
            if ($to === 'disabled') {
                $student->session_version++;
                $student->setRememberToken(null);
                $student->tokens()->delete();
            }
            $student->save();
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'student.'.$action,
                'details' => json_encode(['student_id' => $id, 'from' => $from, 'to' => $to]),
            ]);
            return response()->noContent();
        });
    }
}
