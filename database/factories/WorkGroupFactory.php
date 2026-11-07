<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\WorkGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkGroup>
 */
class WorkGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->unique()->words(2, true),
            'color' => fake()->hexColor(),
            'description' => null,
        ];
    }
}
