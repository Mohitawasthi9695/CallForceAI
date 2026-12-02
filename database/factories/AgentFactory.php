<?php

namespace Database\Factories;

use App\Enums\AgentDirection;
use App\Enums\CallType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgentFactory extends Factory
{
    public function definition(): array
    {
        $callType = fake()->randomElement(CallType::cases());

        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->firstName().' Agent',
            'phone_number' => $callType === CallType::Sip ? '+91'.fake()->unique()->numerify('8#########') : null,
            'voice' => fake()->randomElement(['alloy', 'nova', 'echo', 'shimmer']),
            'languages' => fake()->randomElements(['en', 'hi', 'ta', 'bn'], fake()->numberBetween(1, 2)),
            'direction' => fake()->randomElement(AgentDirection::cases()),
            'call_type' => $callType,
            'is_active' => fake()->boolean(85),
            'call_transfer_enabled' => false,
        ];
    }
}