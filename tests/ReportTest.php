<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Sanctum\Sanctum;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $name = 'one'): User
    {
        $u = new User(['name' => $name, 'email' => $name.'@example.org','password' => bin2hex(random_bytes(12))]);
        $u->status = 'active';
        $u->save();
        return $u->refresh();
    }

    private function report(): array
    {
        return ['title' => 'No cooling','description' => 'Warm air','category_id' => 2,'priority' => 'medium',
            'location_building' => 'Block A','location_floor' => '3','location_room' => '301'];
    }

    public function test_utc_date_range_includes_both_edges_of_leap_day(): void
    {
        Sanctum::actingAs($this->student());
        $url = '/api/v1/issues';
        foreach (['2024-02-28 23:59:59', '2024-02-29 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'] as $stamp) {
            $id = $this->postJson($url, ['title' => 'Room '.$stamp] + $this->report())->assertCreated()->json('data.id');
            \App\Models\Issue::whereKey($id)->update(['created_at' => $stamp]);
        }
        $this->getJson($url.'?date=2024-02-29&sort=oldest')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Room 2024-02-29 00:00:00')
            ->assertJsonPath('data.1.title', 'Room 2024-02-29 23:59:59');
    }

    public function test_guest_cannot_submit(): void
    {
        $this->postJson('/api/v1/issues', $this->report())->assertUnauthorized();
    }

    public function test_create_read_history_and_deny_unrelated_student(): void
    {
        $owner = $this->student();
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/issues', $this->report())->assertCreated()
            ->assertJsonPath('data.reporter_id', $owner->id)->assertJsonPath('data.status', 'submitted')->json('data.id');
        $this->assertDatabaseHas('issue_history', ['issue_id' => $id,'changed_by' => $owner->id,'new_status' => 'submitted']);
        $this->getJson('/api/v1/issues/'.$id)->assertOk()->assertJsonPath('data.location_room', '301');
        Sanctum::actingAs($this->student('two'));
        $this->getJson('/api/v1/issues/'.$id)->assertForbidden();
    }

    public function test_invalid_or_forged_input_is_rejected(): void
    {
        Sanctum::actingAs($this->student());
        foreach (['title' => '','priority' => 'urgent','category_id' => 999,'reporter_id' => 55,'status' => 'closed'] as $field => $value) {
            $this->postJson('/api/v1/issues', [$field => $value] + $this->report())->assertUnprocessable();
        }
        $this->assertDatabaseCount('issues', 0);
    }

    public function test_disabled_student_cannot_submit(): void
    {
        $student = $this->student();
        $student->status = 'disabled';
        $student->save();
        Sanctum::actingAs($student);
        $this->postJson('/api/v1/issues', $this->report())->assertForbidden();
    }

    public function test_session_login(): void
    {
        $student = $this->student();
        $password = bin2hex(random_bytes(16));
        $student->update(['password' => $password]);
        $this->postJson('/api/v1/login', ['email' => $student->email,'password' => $password])->assertNoContent();
        $this->assertAuthenticatedAs($student, 'web');
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_role_scoped_search_and_history(): void
    {
        $url = '/api/v1/issues';
        $this->getJson($url)->assertUnauthorized();
        $owner = $this->student();
        Sanctum::actingAs($owner);
        $id = $this->postJson($url, $this->report())->assertCreated()->json('data.id');
        $this->getJson("$url/$id")->assertJsonPath('data.history.0.new_status', 'submitted')
            ->assertJsonMissingPath('data.history.0.changed_by')->assertJsonMissingPath('data.history.0.note');
        $other = $this->student('other');
        Sanctum::actingAs($other);
        $this->postJson($url, $this->report())->assertCreated();
        $this->getJson("$url?q=Warm&location=301")->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reporter_id', $other->id);
        $staff = $this->student('staff');
        $staff->forceFill(['role' => 'staff'])->save();
        Sanctum::actingAs($staff);
        $this->getJson($url)->assertJsonCount(0, 'data');
        \App\Models\Issue::whereKey($id)->update(['assigned_to' => $staff->id]);
        $this->getJson("$url?q=Warm")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $staff->forceFill(['role' => 'admin'])->save();
        $this->getJson($url)->assertJsonPath('meta.total', 2);
        \App\Models\Issue::findOrFail($id)->delete();
        $this->getJson($url)->assertJsonPath('meta.total', 1);
        $staff->forceFill(['status' => 'disabled'])->save();
        $this->getJson($url)->assertForbidden();
    }

    public function test_report_filters_sort_and_pages(): void
    {
        $user = $this->student();
        Sanctum::actingAs($user);
        $url = '/api/v1/issues';
        for ($i = 0; $i < 11; $i++) {
            $user->reports()->forceCreate(['title' => "Fan $i", 'priority' => $i === 0 ? 'high' : 'medium',
                'status' => 'submitted'] + $this->report());
        }
        $this->getJson("$url?sort=priority")->assertJsonCount(10, 'data')->assertJsonPath('data.0.title', 'Fan 0');
        $this->getJson("$url?page=2")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Fan 0');
        $this->getJson("$url?category_id=2&status=submitted&priority=high&date=".now()->toDateString())
            ->assertJsonPath('meta.total', 1);
        $this->getJson("$url?q=%25")->assertJsonCount(0, 'data');
        $this->getJson("$url?status=closed")->assertJsonCount(0, 'data');
        $this->getJson("$url?page=0&sort=invalid&date=tomorrow")->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'sort', 'date']);
    }

    public function test_only_owner_can_edit_open_reports_without_changing_status(): void
    {
        $owner = $this->student();
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/issues', $this->report())->assertCreated()->json('data.id');
        $url = "/api/v1/issues/$id";
        $edit = ['title' => 'Cooling stopped'] + $this->report();
        $this->putJson($url, $edit + ['status' => 'closed'])->assertUnprocessable();
        $this->putJson($url, $edit)->assertOk()->assertJsonPath('data.title', 'Cooling stopped');
        $this->assertDatabaseHas('audit_logs', ['action' => 'issue.updated', 'user_id' => $owner->id]);
        $this->deleteJson($url)->assertForbidden();
        Sanctum::actingAs($this->student('other'));
        $this->putJson($url, $edit)->assertForbidden();
        Sanctum::actingAs($owner);
        foreach (['resolved', 'closed'] as $state) {
            \App\Models\Issue::whereKey($id)->update(['status' => $state]);
            $this->putJson($url, $edit)->assertForbidden();
        }
        $this->assertDatabaseCount('issue_history', 1);
    }

    public function test_photo_needs_valid_signature_and_access_and_is_hidden_after_deletion(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = $this->student();
        Sanctum::actingAs($owner);
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $photo = \Illuminate\Http\UploadedFile::fake()->createWithContent('room.png', $bytes);
        $id = $this->post('/api/v1/issues', $this->report() + ['photo' => $photo], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
        $url = "/api/v1/issues/$id";
        $link = $this->getJson($url)->assertOk()->assertJsonMissingPath('data.photos.0.filepath')->json('data.photos.0.url');
        $this->assertSame($bytes, $this->get($link)->assertOk()->streamedContent());
        $this->getJson($link.'&extra=1')->assertForbidden();
        Sanctum::actingAs($this->student('other'));
        $this->getJson($link)->assertForbidden();
        // Reassignment must take effect even while the original link is valid.
        $first = $this->student('first');
        $second = $this->student('second');
        $first->forceFill(['role' => 'staff'])->save();
        $second->forceFill(['role' => 'staff'])->save();
        \App\Models\Issue::whereKey($id)->update(['assigned_to' => $first->id]);
        Sanctum::actingAs($first);
        $this->get($link)->assertOk()
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        \App\Models\Issue::whereKey($id)->update(['assigned_to' => $second->id]);
        $this->getJson($link)->assertForbidden();
        Sanctum::actingAs($second);
        $this->assertSame($bytes, $this->get($link)->assertOk()->streamedContent());
        $this->travel(6)->minutes();
        Sanctum::actingAs($owner);
        $this->getJson($link)->assertForbidden();
        $fresh = $this->getJson($url)->json('data.photos.0.url');
        $admin = $this->student('admin');
        $admin->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($admin);
        $this->get($fresh)->assertOk();
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted('issues', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'issue.deleted', 'user_id' => $admin->id]);
        $this->getJson($fresh)->assertNotFound();
        $this->getJson($url)->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_invalid_photo_does_not_create_a_report(): void
    {
        Sanctum::actingAs($this->student());
        $fake = \Illuminate\Http\UploadedFile::fake();
        foreach ([$fake->createWithContent('room.png', 'Not an image'), $fake->create('big.jpg', 5121, 'image/jpeg')] as $photo) {
            $this->post('/api/v1/issues', $this->report() + ['photo' => $photo], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('photo');
        }
        $this->assertDatabaseCount('issues', 0);
        $this->assertDatabaseCount('attachments', 0);
    }
}
