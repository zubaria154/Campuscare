<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DirectoryController
{
    public function index()
    {
        return [
            'categories' => Category::orderBy('name')->get(['id', 'name', 'default_priority', 'is_active']),
            'departments' => Department::orderBy('name')->get(['id', 'name', 'slas_hours']),
            'staff' => User::where('role', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'department_id']),
        ];
    }

    public function save(Request $request, string $kind, ?int $id = null)
    {
        $category = $kind === 'categories';
        $model = $category ? new Category() : new Department();
        $rules = ['name' => ['required', 'string', 'max:100', Rule::unique($kind)->ignore($id)]];
        $rules += $category ? ['default_priority' => 'required|in:low,medium,high', 'is_active' => 'required|boolean']
            : ['slas_hours' => 'required|integer|between:1,8760'];
        $data = $request->validate($rules);
        return DB::transaction(function () use ($request, $kind, $id, $model, $data) {
            $row = $id === null ? $model : $model->lockForUpdate()->findOrFail($id);
            $row->forceFill($data)->save();
            $this->audit($request, $kind, $row->id, $id === null ? 'created' : 'updated');
            return response()->json(['id' => $row->id], $id === null ? 201 : 200);
        });
    }

    public function remove(Request $request, string $kind, int $id)
    {
        return DB::transaction(function () use ($request, $kind, $id) {
            $category = $kind === 'categories';
            $row = ($category ? Category::query() : Department::query())->lockForUpdate()->findOrFail($id);
            $used = DB::table('issues')->where($category ? 'category_id' : 'department_id', $id)->exists()
                || (!$category && $row->members()->exists());
            abort_if($used, 409, 'This entry is in use and cannot be removed.');
            $row->delete();
            $this->audit($request, $kind, $id, 'removed');
            return response()->noContent();
        });
    }

    private function audit(Request $request, string $kind, int $id, string $action): void
    {
        DB::table('audit_logs')->insert(['user_id' => $request->user()->id, 'action' => $kind.'.'.$action,
            'details' => json_encode(['id' => $id])]);
    }
}
