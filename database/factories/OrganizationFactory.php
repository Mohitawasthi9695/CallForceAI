<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'email' => fake()->unique()->companyEmail(),
            'phone' => '+91'.fake()->numerify('9#########'),
            'is_active' => fake()->boolean(80),
            'sms_enabled' => fake()->boolean(),
            'call_transfer_enabled' => fake()->boolean(),
            'caller_memory_enabled' => fake()->boolean(),
            'created_at' => fake()->dateTimeBetween('-2 years', '-1 year'),
        ];
    }
}