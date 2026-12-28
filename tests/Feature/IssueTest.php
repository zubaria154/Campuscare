<?php

namespace Tests\Feature;

use App\Models\Category;

class IssueTest extends ApiTestCase
{
    /** The API contract says "open". The database branch uses "submitted". Confirm with the team. */
    private const NEW_STATUS = 'open';

    private function createIssue($student): int
    {
        $response = $this->actingWithToken($student)->postJson('/api/v1/issues', [
            'title' => 'Broken projector',
            'description' => 'The projector does not turn on.',
            'category_id' => Category::factory()->create()->id,
            'location' => 'Library, Ground, Study area',
            'priority' => 'medium',
        ])->assertCreated()->assertJsonPath('status', self::NEW_STATUS);

        return $response->json('id');
    }

    private function requireCrud(): void
    {
        $this->requireRoute('POST', 'api/v1/auth/login');
        $this->requireRoute('POST', 'api/v1/issues');
    }

    public function test_owner_can_create_read_and_delete_an_open_issue(): void
    {
        $this->requireCrud();
        $this->requireRoute('GET', 'api/v1/issues/{}');
        $this->requireRoute('DELETE', 'api/v1/issues/{}');
        $id = $this->createIssue($this->makeUser());

        $this->getJson("/api/v1/issues/{$id}")->assertOk()->assertJsonPath('title', 'Broken projector');
        $this->deleteJson("/api/v1/issues/{$id}")->assertNoContent();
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
