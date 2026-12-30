<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReportUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OperationsController
{
    private const KEY = 'campus.default_sla';

    public function settings()
    {
        return ['hours' => Cache::remember(self::KEY, 300, fn () =>
            (int) (DB::table('settings')->where('key', self::KEY)->value('value') ?? 48))];
    }

    public function configure(Request $request)
    {
        $hours = (int) $request->validate(['hours' => 'required|integer|between:1,8760'])['hours'];
        DB::transaction(function () use ($request, $hours) {
            DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => (string) $hours, 'updated_at' => now()]);
            $this->audit($request, 'settings.default_sla', ['hours' => $hours]);
        });
        Cache::forget(self::KEY);
        return $this->settings();
    }

    public function activity(Request $request)
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);
        return DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->orderByDesc('audit_logs.id')->paginate(20, ['audit_logs.id','users.name','audit_logs.action',
                'audit_logs.created_at','audit_logs.details']);
    }

    public function accounts(Request $request)
    {
        $data = $request->validate(['page' => 'sometimes|integer|min:1|max:1000000','q' => 'nullable|string|max:100']);
        $query = User::where('status', 'active')->where('id', '<>', $request->user()->id);
        if (!empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
        }
        return $query->orderBy('name')->orderBy('id')->paginate(15, ['id','name','email','role','department_id']);
    }

    public function change(Request $request, int $id)
    {
        abort_if($request->user()->id === $id, 403);
        $data = $request->validate([
            'role' => 'required|in:admin,student,staff',
            'department_id' => 'required_if:role,staff|nullable|integer|exists:departments,id',
            'current_password' => 'required|string|current_password:sanctum',
        ]);
        return DB::transaction(function () use ($request, $data, $id) {
            $user = User::where('status', 'active')->lockForUpdate()->findOrFail($id);
            $department = $data['role'] === 'staff' ? (int) $data['department_id'] : null;
            abort_if(
                $user->role === 'staff' && $user->assignments()->where('status', '<>', 'closed')->exists(),
                409,
                'Close outstanding assignments before changing this technician.'
            );
            abort_if(
                $user->role === 'student' && $user->reports()->where('status', '<>', 'closed')->exists(),
                409,
                'Close outstanding reports before changing this student.'
            );
            $this->audit($request, 'account.role', ['account' => $id,'from' => $user->role,'to' => $data['role'],'department' => $department]);
            $user->role = $data['role'];
            $user->department_id = $department;
            $user->session_version++;
            $user->setRememberToken(null);
            $user->tokens()->delete();
            $user->save();
            ReportUpdates::signal([$id]);
            return response()->noContent();
        });
    }

    private function audit(Request $request, string $action, array $details): void
    {
        DB::table('audit_logs')->insert(['user_id' => $request->user()->id,'action' => $action,'details' => json_encode($details)]);
    }
}
