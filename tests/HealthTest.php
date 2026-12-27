<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase;

class HealthTest extends TestCase
{
    public function test_api_boots(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_framework_boots(): void
    {
        $this->get('/up')->assertOk();
    }
}
