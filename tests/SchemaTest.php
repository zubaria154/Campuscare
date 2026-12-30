<?php

namespace Tests;

use App\Models\{Issue,User};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_and_repeatable_samples(): void
    {
        foreach (explode(' ', 'users departments categories issues comments attachments bookmarks notifications feedback settings audit_logs issue_history') as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('issues', 6);
        $this->assertDatabaseCount('issue_history', 21);
        $this->assertDatabaseCount('categories', 7);
        $this->assertDatabaseCount('feedback', 1);
        $issue = Issue::where('status', 'in_progress')->firstOrFail();
        $this->assertSame('staff', $issue->assignee->role);
        $this->assertTrue($issue->department->is($issue->assignee->department));
        $this->assertSame(48, $issue->department->slas_hours);
        $this->assertCount(1, $issue->reporter->followedIssues);
        $this->assertSame(1, $issue->comments()->whereNull('parent_id')->first()->replies()->count());
    }

    public function test_rating_limits_and_uniqueness(): void
    {
        $this->seed();
        $issue = Issue::where('status', 'closed')->firstOrFail();
        $user = User::factory()->create();
        foreach ([0,6,1] as $value) {
            try {
                DB::table('feedback')->insert(['issue_id' => $issue->id,'rating' => $value,'user_id' => $value === 1 ? $issue->reporter_id : $user->id]);
                $this->fail('Invalid feedback accepted');
            } catch (QueryException $e) {
                $this->assertDatabaseCount('feedback', 1);
            }
        }
    }

    public function test_removing_a_follower_preserves_audit_and_issue(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $issue = Issue::firstOrFail();
        $user->followedIssues()->attach($issue->id);
        DB::table('audit_logs')->insert(['action' => 'follow','user_id' => $user->id]);
        $user->delete();
        $this->assertDatabaseMissing('bookmarks', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => null,'action' => 'follow']);
        $this->assertDatabaseHas('issues', ['id' => $issue->id]);
    }
}
