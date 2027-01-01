<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssignmentDirectoryController
{
    public function __invoke(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'department_id' => ['sometimes', 'bail', 'integer', 'min:1', 'exists:departments,id'],
        ]);

        // Keep both selectors usable when a department has no eligible staff.
        $staff = User::where('role', 'staff')->where('status', 'active')->whereNotNull('department_id');
        if (isset($filters['department_id'])) {
            $staff->where('department_id', $filters['department_id']);
        }

        return response()->json([
            'departments' => Department::orderBy('name')->get(['id', 'name', 'slas_hours']),
            'staff' => $staff->orderBy('name')->orderBy('id')->get(['id', 'name', 'department_id']),
            'categories' => Category::orderBy('name')->withCasts(['is_active' => 'boolean'])
                ->get(['id', 'name', 'default_priority', 'is_active']),
        ])->header('Cache-Control', 'private, no-store');
    }
}
