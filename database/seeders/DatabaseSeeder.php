<?php

namespace Database\Seeders;

use App\Enums\IssueStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Sample data is only for local development and tests.');
        }

        DB::transaction(function () {
            // Never grant access to a pre-existing account or attach demo records to it.
            $emails = [];
            foreach (UserRole::cases() as $role) {
                $emails[$role->value] = $role->value.'@example.invalid';
            }
            if (User::whereIn('email', $emails)->exists()) {
                return;
            }

            $category = Category::where('name', 'Electrical')->firstOrFail();
            $team = Department::firstOrCreate(['name' => 'Electrical Services'])->refresh();
            foreach ($emails as $role => $email) {
                $users[$role] = User::create([
                    'name' => 'Demo '.ucfirst($role),
                    'email' => $email,
                    'role' => $role,
                    'status' => 'active',
                    'password' => Str::random(48),
                    'department_id' => $role === 'staff' ? $team->id : null,
                ]);
            }

            $actors = ['student', 'admin', 'admin', 'staff', 'staff', 'admin'];
            $states = array_column(IssueStatus::cases(), 'value');
            foreach ($states as $index => $state) {
                $assigned = $index >= 2;
                $issue = Issue::create([
                    'reporter_id' => $users['student']->id,
                    'title' => 'Sample cooling request '.($index + 1),
                    'description' => 'Air conditioner blows warm air.',
                    'category_id' => $category->id,
                    'priority' => ['low', 'medium', 'high'][$index % 3],
                    'location_building' => 'Block A',
                    'location_floor' => '3',
                    'location_room' => (string) (301 + $index),
                    'status' => $state,
                    'target_hours' => $assigned ? $team->slas_hours : null,
                    'department_id' => $assigned ? $team->id : null,
                    'assigned_to' => $assigned ? $users['staff']->id : null,
                    'resolved_at' => $index >= 4 ? now() : null,
                ]);
                for ($step = 0; $step <= $index; $step++) {
                    $issue->history()->create([
                        'changed_by' => $users[$actors[$step]]->id,
                        'old_status' => $states[$step - 1] ?? null,
                        'new_status' => $states[$step],
                    ]);
                }
                if ($state === IssueStatus::InProgress->value) {
                    $root = $issue->comments()->create([
                        'body' => 'When can the team visit?', 'user_id' => $users['student']->id,
                    ]);
                    $root->replies()->create([
                        'issue_id' => $issue->id, 'body' => 'This afternoon.', 'user_id' => $users['staff']->id,
                    ]);
                    $issue->comments()->create([
                        'body' => 'Bring a spare filter.', 'user_id' => $users['staff']->id, 'is_internal' => true,
                    ]);
                    $issue->followers()->attach($users['student']->id);
                }
                if ($state === IssueStatus::Closed->value) {
                    $issue->feedback()->create(['rating' => 5, 'user_id' => $users['student']->id]);
                }
            }
        });
    }
}
