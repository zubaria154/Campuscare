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
            'uploaded_by' => fn (array $attributes) => Issue::findOrFail($attributes['issue_id'])->reporter_id,
            'filepath' => 'reports/'.Str::uuid().'.png',
            'filename' => fn (array $attributes) => basename($attributes['filepath']),
            'file_type' => 'image/png',
            'file_size' => 2048,
        ];
    }
}
