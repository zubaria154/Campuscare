<?php

namespace Database\Factories;

use App\Models\Issue;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AttachmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'disk' => 'local',
            'path' => 'fixtures/'.Str::uuid().'.png',
            'original_name' => 'connection-error.png',
            'mime_type' => 'image/png',
            'size_bytes' => 2048,
        ];
    }
}
