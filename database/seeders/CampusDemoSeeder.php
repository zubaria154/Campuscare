<?php

namespace Database\Seeders;

use App\Enums\IssueStatus;
use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Opt-in fixtures for the report list, maintenance queue and SLA dashboard. */
class CampusDemoSeeder extends Seeder
{
    private const TEAMS = [
        'network' => ['Campus IT (Demo)', 24],
        'facilities' => ['Facilities (Demo)', 48],
    ];

    private const ACCOUNTS = [
        'aina' => ['Aina Lim', 'student'],
        'kumar' => ['Kumar Tan', 'student'],
        'network' => ['Farah Lee', 'staff'],
        'facilities' => ['Ravi Wong', 'staff'],
        'admin' => ['Mei Hassan', 'admin'],
    ];

    // Hours since submission for each successive stage, beginning with submitted.
    private const REPORTS = [
        [
            'title' => 'Water fountain not working', 'description' => 'No water comes out near the cafeteria.',
            'category' => 'Plumbing', 'priority' => 'medium', 'location' => ['Student Centre', 'Ground', 'Cafeteria'],
            'reporter' => 'aina', 'age' => 1, 'hours' => [0],
        ],
        [
            'title' => 'Wi-Fi down in Library', 'description' => 'The campus network is missing on all study desks.',
            'category' => 'Wi-Fi / Network', 'priority' => 'high', 'location' => ['Main Library', '2', 'Study area'],
            'reporter' => 'kumar', 'age' => 3, 'hours' => [0, 1],
        ],
        [
            'title' => 'Leaking tap', 'description' => 'The laboratory sink drips even with the tap closed.',
            'category' => 'Plumbing', 'priority' => 'medium', 'location' => ['Science Hall', '1', 'Lab 104'],
            'reporter' => 'kumar', 'staff' => 'facilities', 'age' => 6, 'hours' => [0, 1, 2],
        ],
        [
            'title' => 'Network drops during lectures', 'description' => 'Video calls disconnect every few minutes.',
            'category' => 'Wi-Fi / Network', 'priority' => 'high', 'location' => ['Science Hall', '2', 'Lecture hall 2'],
            'reporter' => 'aina', 'staff' => 'network', 'age' => 9, 'hours' => [0, 1, 2, 3],
        ],
        [
            'title' => 'Reading light flickers', 'description' => 'The light over the corner desk needs replacing.',
            'category' => 'Electrical', 'priority' => 'low', 'location' => ['Main Library', '1', 'Reading room'],
            'reporter' => 'aina', 'staff' => 'facilities', 'age' => 36, 'hours' => [0, 1, 2, 4, 8],
        ],
        [
            'title' => 'Loose power socket', 'description' => 'A wall outlet has come away from its mounting.',
            'category' => 'Electrical', 'priority' => 'high', 'location' => ['Student Centre', '1', 'Meeting room'],
            'reporter' => 'kumar', 'staff' => 'facilities', 'age' => 288, 'hours' => [0, 1, 2, 4, 62, 65],
            'feedback' => [3, 'Fixed securely, but the replacement took two days.'],
        ],
        [
            'title' => 'No network at catalogue desk', 'description' => 'The terminal cannot reach the library catalogue.',
            'category' => 'Wi-Fi / Network', 'priority' => 'medium', 'location' => ['Main Library', 'Ground', 'Reception'],
            'reporter' => 'aina', 'staff' => 'network', 'age' => 432, 'hours' => [0, 1, 2, 3, 6, 8],
            'feedback' => [5, 'The catalogue was back online before the afternoon class.'],
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Campus demo data is restricted to local development and tests.');
        }

        DB::transaction(function () {
            $emails = [];
            foreach (self::ACCOUNTS as $key => $_) {
                $emails[$key] = $key.'@demo.campuscare.test';
            }

            // Never adopt an existing account, reset a password or add staff to a real department.
            if (User::whereIn('email', $emails)->exists()
                || Department::whereIn('name', array_column(self::TEAMS, 0))->exists()) {
                $this->command?->warn('Demo accounts or departments already exist. No records changed.');
                return;
            }

            $password = app()->environment('local') ? getenv('CAMPUSCARE_DEMO_PASSWORD') : false;
            if ($password !== false && (strlen($password) < 12 || strlen($password) > 72)) {
                throw new LogicException('CAMPUSCARE_DEMO_PASSWORD must be 12 to 72 bytes.');
            }

            $created = now('UTC')->subDays(30);
            foreach (self::TEAMS as $key => [$name, $hours]) {
                $teams[$key] = Department::create([
                    'name' => $name, 'slas_hours' => $hours, 'created_at' => $created, 'updated_at' => $created,
                ]);
            }
            foreach (self::ACCOUNTS as $key => [$name, $role]) {
                $users[$key] = User::create([
                    'name' => $name, 'email' => $emails[$key], 'role' => $role, 'status' => 'active',
                    'password' => $password === false ? Str::random(48) : $password,
                    'department_id' => $teams[$key]->id ?? null, 'created_at' => $created, 'updated_at' => $created,
                ]);
            }

            foreach (self::REPORTS as $report) {
                $this->report($report, $users);
            }
        });
    }

    private function report(array $report, array $users): void
    {
        $student = $users[$report['reporter']];
        $staff = isset($report['staff']) ? $users[$report['staff']] : null;
        $admin = $users['admin'];
        $category = Category::where('name', $report['category'])->where('is_active', true)->firstOrFail();
        $start = now('UTC')->toImmutable()->subHours($report['age']);
        $times = array_map(fn ($hours) => $start->addHours($hours), $report['hours']);
        $states = array_column(IssueStatus::cases(), 'value');
        $issue = Issue::create([
            'title' => $report['title'], 'description' => $report['description'], 'priority' => $report['priority'],
            'category_id' => $category->id, 'reporter_id' => $student->id, 'assigned_to' => $staff?->id,
            'department_id' => $staff?->department_id, 'target_hours' => $staff?->department->slas_hours,
            'location_building' => $report['location'][0], 'location_floor' => $report['location'][1],
            'location_room' => $report['location'][2], 'status' => $states[array_key_last($times)],
            'created_at' => $start, 'updated_at' => end($times), 'resolved_at' => $times[4] ?? null,
        ]);

        $actors = [$student, $admin, $admin, $staff, $staff, $admin];
        foreach ($times as $step => $at) {
            $issue->history()->create([
                'changed_by' => $actors[$step]->id, 'old_status' => $states[$step - 1] ?? null,
                'new_status' => $states[$step], 'created_at' => $at,
            ]);
        }
        $issue->followers()->attach($student->id, ['created_at' => $start]);
        if ($staff) {
            $issue->followers()->attach($staff->id, ['created_at' => $times[2]]);
        }
        if ($issue->status === IssueStatus::InProgress->value) {
            $this->thread($issue, $student, $staff, false, 'Can we still use the room?', 'Yes, please use the wired desks.');
            $this->thread($issue, $staff, $admin, true, 'Check the access point logs.', 'The network team has the spare unit.');
        }
        if (isset($report['feedback'])) {
            [$rating, $comment] = $report['feedback'];
            $issue->feedback()->create([
                'user_id' => $student->id, 'rating' => $rating, 'comment' => $comment, 'created_at' => $times[5],
            ]);
        }
    }

    private function thread(Issue $issue, User $author, User $responder, bool $internal, string $body, string $reply): void
    {
        $root = $issue->comments()->create(['user_id' => $author->id, 'is_internal' => $internal, 'body' => $body]);
        $issue->comments()->create([
            'parent_id' => $root->id, 'user_id' => $responder->id, 'is_internal' => $internal, 'body' => $reply,
        ]);
    }
}
