<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class IssueAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const SUMMARY = '/api/v1/analytics/summary';
    private const CATEGORIES = '/api/v1/analytics/by-category';

    public function test_statistics_are_restricted_to_active_administrators(): void
    {
        foreach ([self::SUMMARY, self::CATEGORIES] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        foreach ([
            User::factory()->create(),
            User::factory()->staff()->create(),
            User::factory()->admin()->create(['status' => 'disabled']),
        ] as $user) {
            Sanctum::actingAs($user);
            $this->getJson(self::SUMMARY)->assertForbidden();
            $this->getJson(self::CATEGORIES)->assertForbidden();
        }
    }

    public function test_resolution_times_and_sla_use_distinct_samples_and_the_original_target(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $start = now()->subDay()->startOfHour();
        $repairs = Issue::factory()->resolved()->state([
            'created_at' => $start,
            'department_id' => Department::factory()->create(['slas_hours' => 48])->id,
            'target_hours' => 4,
        ]);

        // Exactly four hours meets the target. One second later misses it, even on a closed report.
        $repairs->create(['resolved_at' => $start->copy()->addHours(4)]);
        $repairs->create(['status' => 'closed', 'resolved_at' => $start->copy()->addHours(4)->addSecond()]);
        $repairs->create(['resolved_at' => $start->copy()->addHours(2)]);
        $repairs->create(['target_hours' => null, 'resolved_at' => $start->copy()->addMinutes(195)]);
        $repairs->create(['resolved_at' => null]);
        $repairs->create(['resolved_at' => $start->copy()->subSecond()]);
        $repairs->create(['resolved_at' => $start->copy()->addHour()])->delete();
        Issue::factory()->create(['status' => 'in_progress']);
        Issue::factory()->create();

        $this->getJson(self::SUMMARY)->assertOk()->assertJson([
            'total_issues' => 8, 'open' => 2, 'in_progress' => 1, 'resolved' => 6,
            'measured' => 4, 'avg_resolution_hours' => 3.31,
            'eligible' => 3, 'met' => 2, 'sla' => 66.7,
        ]);
    }

    public function test_no_measurements_return_null_instead_of_a_misleading_zero_rate(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson(self::SUMMARY)->assertOk()->assertJson([
            'total_issues' => 0, 'measured' => 0, 'avg_resolution_hours' => null,
            'eligible' => 0, 'met' => 0, 'sla' => null,
        ]);
        $this->getJson(self::CATEGORIES)->assertOk()->assertExactJson([]);

        Issue::factory()->resolved()->create(['created_at' => now()->subHours(2), 'target_hours' => null]);
        $this->getJson(self::SUMMARY)->assertOk()->assertJson(['measured' => 1, 'eligible' => 0, 'sla' => null]);
    }

    public function test_both_reports_use_the_same_creation_window_and_exclude_deleted_issues(): void
    {
        $this->freezeTime();
        Sanctum::actingAs(User::factory()->admin()->create());
        $start = today('UTC')->subDays(6);
        $wifi = Issue::factory()->for(Category::factory()->create(['name' => 'Wi-Fi']));
        $wifi->create(['created_at' => $start]);
        $wifi->create();
        $wifi->create(['created_at' => $start->copy()->subSecond()]);
        $wifi->create()->delete();
        Issue::factory()->for(Category::factory()->create(['name' => 'Lighting']))->create();

        $this->getJson(self::SUMMARY.'?days=0')->assertOk()->assertJsonPath('total_issues', 4);
        $this->getJson(self::SUMMARY.'?days=7')->assertOk()->assertJsonPath('total_issues', 3);
        $rows = $this->getJson(self::CATEGORIES.'?days=7')->assertOk()->assertJsonCount(2)->json();
        $this->assertEqualsCanonicalizing([
            ['category' => 'Wi-Fi', 'count' => 2],
            ['category' => 'Lighting', 'count' => 1],
        ], $rows);

        foreach ([self::SUMMARY, self::CATEGORIES] as $url) {
            $this->getJson($url.'?days=8')->assertUnprocessable()->assertJsonValidationErrors('days');
        }
    }
}
