<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Enums\Priority;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class IssueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'category_id' => Category::factory(),
            'location_building' => 'Library',
            'location_floor' => 'Ground',
            'location_room' => 'Study area',
            'title' => 'Wi-Fi connection drops',
            'description' => 'Devices disconnect from the campus network every few minutes.',
            'priority' => Priority::Medium->value,
            'status' => IssueStatus::Submitted->value,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'status' => IssueStatus::Resolved->value,
            'resolved_at' => now(),
        ]);
    }
}
