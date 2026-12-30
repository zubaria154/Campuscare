<?php

namespace Database\Seeders;

use App\Models\{Category, Department, Issue, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \LogicException('Sample data is only for local development and tests.');
        }
        DB::transaction(function () {
            $team = Department::firstOrCreate(['name' => 'Electrical Services'])->refresh();
            foreach (['student','staff','admin'] as $role) {
                $users[$role] = User::firstOrCreate(['email' => $role.'@example.invalid'], [
                    'name' => 'Demo '.ucfirst($role), 'role' => $role, 'status' => 'active',
                    'password' => Str::random(48), 'department_id' => $role === 'staff' ? $team->id : null,
                ]);
            }
            $category = Category::where('name', 'Electrical')->firstOrFail();
            $states = ['submitted','acknowledged','assigned','in_progress','resolved','closed'];
            foreach ($states as $index => $state) {
                $issue = Issue::firstOrCreate([
                    'reporter_id' => $users['student']->id, 'title' => 'Sample cooling request '.($index + 1),
                ], [
                    'category_id' => $category->id, 'priority' => ['low','medium','high'][$index % 3],
                    'description' => 'Air conditioner blows warm air.', 'location_building' => 'Block A',
                    'location_floor' => '3','location_room' => (string)(301 + $index),'status' => $state,
                    'target_hours' => $index >= 2 ? $team->slas_hours : null, 'department_id' => $index >= 2 ? $team->id : null,'assigned_to' => $index >= 2 ? $users['staff']->id : null,
                    'resolved_at' => $index >= 4 ? now() : null,
                ]);
                if (!$issue->wasRecentlyCreated) {
                    continue;
                }
                for ($i = 0; $i <= $index; $i++) {
                    $actor = ['student','admin','admin','staff','staff','admin'][$i];
                    $issue->history()->create(['changed_by' => $users[$actor]->id,'old_status' => $states[$i - 1] ?? null,'new_status' => $states[$i]]);
                }
                if ($index === 3) {
                    $root = $issue->comments()->create(['body' => 'When can the team visit?', 'user_id' => $users['student']->id]);
                    $root->replies()->create(['issue_id' => $issue->id,'body' => 'This afternoon.', 'user_id' => $users['staff']->id]);
                    $issue->comments()->create(['body' => 'Bring a spare filter.', 'user_id' => $users['staff']->id,'is_internal' => true]);
                    $issue->followers()->attach($users['student']->id);
                }
                if ($index === 5) {
                    $issue->feedback()->create(['rating' => 5,'user_id' => $users['student']->id]);
                }
            }
        });
    }
}
