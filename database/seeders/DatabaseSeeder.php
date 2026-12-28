<?php

namespace Database\Seeders;

use App\Enums\IssueStatus;
use App\Enums\Priority;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Department;
use App\Models\Feedback;
use App\Models\Issue;
use App\Models\IssueHistory;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        DB::transaction(function () {
            // A repeat run must never replace existing accounts or change their roles.
            $emails = ['student@campuscare.test', 'staff@campuscare.test', 'admin@campuscare.test'];
            if (User::withTrashed()->whereIn('email', $emails)->exists()) {
                return;
            }

            $student = User::factory()->create(['name' => 'Demo Student', 'email' => $emails[0]]);
            $staff = User::factory()->staff()->create(['name' => 'Demo Technician', 'email' => $emails[1]]);
            $admin = User::factory()->admin()->create(['name' => 'Demo Admin', 'email' => $emails[2]]);

            $department = Department::firstOrCreate(
                ['name' => 'IT Services'],
                ['lead_id' => $staff->id, 'is_service_team' => true, 'resolution_sla_hours' => 24],
            );
            $staff->department()->associate($department)->save();

            $category = Category::firstOrCreate(['name' => 'Network'], [
                'default_priority' => Priority::Medium,
                'is_active' => true,
            ]);
            $location = Location::firstOrCreate(['building' => 'Library', 'floor' => 'Ground'], [
                'is_active' => true,
            ]);

            $submitted = now()->subHours(2);
            $issue = Issue::factory()->resolved()->create([
                'reporter_id' => $student,
                'assigned_to' => $staff,
                'department_id' => $department,
                'category_id' => $category,
                'location_id' => $location,
                'room_or_area' => 'Study area',
                'priority' => $category->default_priority,
                'created_at' => $submitted,
                'sla_due_at' => $submitted->copy()->addHours($department->resolution_sla_hours ?? 24),
            ]);

            Attachment::factory()->create([
                'issue_id' => $issue, 'uploaded_by' => $student, 'created_at' => $submitted,
            ]);
            Comment::factory()->create([
                'issue_id' => $issue, 'user_id' => $staff, 'created_at' => $submitted->copy()->addHour(),
            ]);
            $student->followedIssues()->attach($issue);
            Feedback::factory()->create(['issue_id' => $issue]);

            $previous = null;
            foreach ([
                [IssueStatus::Submitted, $student],
                [IssueStatus::Acknowledged, $admin],
                [IssueStatus::Assigned, $admin],
                [IssueStatus::InProgress, $staff],
                [IssueStatus::Resolved, $staff],
            ] as $step => [$status, $actor]) {
                IssueHistory::factory()->create([
                    'issue_id' => $issue,
                    'changed_by' => $actor,
                    'from_status' => $previous,
                    'to_status' => $status,
                    'to_assignee_id' => $status === IssueStatus::Assigned ? $staff : null,
                    'created_at' => $submitted->copy()->addMinutes(30 * $step),
                ]);
                $previous = $status;
            }

            AuditLog::factory()->create([
                'auditable_id' => $issue,
                'actor_id' => $admin,
                'event' => 'issue.assigned',
                'new_values' => ['assigned_to' => $staff->id],
                'created_at' => $submitted->copy()->addHour(),
            ]);
            $student->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'issue.resolved',
                'data' => ['issue_id' => $issue->id],
            ]);
        });
    }
}
