<?php

namespace Database\Factories;

use App\Models\Issue;
use Illuminate\Database\Eloquent\Factories\Factory;

class AuditLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event' => 'issue.submitted',
            'auditable_type' => (new Issue)->getMorphClass(),
            'auditable_id' => Issue::factory(),
        ];
    }
}
