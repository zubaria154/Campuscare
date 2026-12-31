<?php

namespace Tests\Feature;

use App\Models\Category;

class IssueTest extends ApiTestCase
{
    private const NEW_STATUS = 'submitted';

    private function createIssue($student): int
    {
        $response = $this->actingWithToken($student)->postJson('/api/v1/issues', [
            'title' => 'Broken projector',
            'description' => 'The projector does not turn on.',
            'category_id' => Category::factory()->create()->id,
            'location_building' => 'Library',
            'location_floor' => 'Ground',
            'location_room' => 'Study area',
            'priority' => 'medium',
        ])->assertCreated()
            ->assertJsonPath('status', self::NEW_STATUS)
            ->assertJsonPath('location_building', 'Library')
            ->assertJsonPath('location_floor', 'Ground')
            ->assertJsonPath('location_room', 'Study area');

        return $response->json('id');
    }

    private function requireCrud(): void
    {
        $this->requireRoute('POST', 'api/v1/auth/login');
        $this->requireRoute('POST', 'api/v1/issues');
    }

    public function test_owner_can_create_read_and_edit_but_cannot_delete(): void
    {
        $this->requireCrud();
        $this->requireRoute('GET', 'api/v1/issues/{}');
        $this->requireRoute('DELETE', 'api/v1/issues/{}');
        $this->requireRoute('PATCH', 'api/v1/issues/{}');
        $id = $this->createIssue($this->makeUser());

        $this->getJson("/api/v1/issues/{$id}")->assertOk()->assertJsonPath('title', 'Broken projector');
        $this->patchJson("/api/v1/issues/{$id}", ['title' => 'Projector failure'])
            ->assertOk()->assertJsonPath('title', 'Projector failure');
        $this->patchJson("/api/v1/issues/{$id}", ['status' => 'resolved'])->assertUnprocessable();
        $this->deleteJson("/api/v1/issues/{$id}")->assertForbidden();
        $this->assertNotSoftDeleted('issues', ['id' => $id]);
        $this->getJson("/api/v1/issues/{$id}")->assertOk()->assertJsonPath('status', self::NEW_STATUS);
    }

    public function test_only_admin_can_soft_delete_and_the_action_is_audited(): void
    {
        $this->requireCrud();
        $this->requireRoute('GET', 'api/v1/issues/{}');
        $this->requireRoute('DELETE', 'api/v1/issues/{}');
        $id = $this->createIssue($this->makeUser());
        $this->actingWithToken($this->makeUser('staff'))
            ->deleteJson("/api/v1/issues/{$id}")->assertForbidden();

        $admin = $this->makeUser('admin');
        $this->actingWithToken($admin)->deleteJson("/api/v1/issues/{$id}")->assertNoContent();
        $this->assertSoftDeleted('issues', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'issue.deleted',
            'user_id' => $admin->id,
            'details->issue_id' => $id,
        ]);
        $this->getJson("/api/v1/issues/{$id}")->assertNotFound();
    }

    public function test_another_student_cannot_read_change_or_delete(): void
    {
        $this->requireCrud();
        $this->requireRoute('PATCH', 'api/v1/issues/{}');
        $this->requireRoute('DELETE', 'api/v1/issues/{}');
        $id = $this->createIssue($this->makeUser());

        $this->actingWithToken($this->makeUser());
        $this->getJson("/api/v1/issues/{$id}")->assertForbidden();
        $this->patchJson("/api/v1/issues/{$id}", ['priority' => 'high'])->assertForbidden();
        $this->deleteJson("/api/v1/issues/{$id}")->assertForbidden();
    }

    public function test_admin_can_update_an_issue(): void
    {
        $this->requireCrud();
        $this->requireRoute('PATCH', 'api/v1/issues/{}');
        $id = $this->createIssue($this->makeUser());

        $this->actingWithToken($this->makeUser('admin'))
            ->patchJson("/api/v1/issues/{$id}", ['priority' => 'high'])
            ->assertOk()->assertJsonPath('priority', 'high');
    }

    public function test_staff_cannot_create_an_issue(): void
    {
        $this->requireCrud();

        $this->actingWithToken($this->makeUser('staff'))->postJson('/api/v1/issues', [])->assertForbidden();
    }
}
