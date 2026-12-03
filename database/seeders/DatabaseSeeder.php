<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach (UserRole::cases() as $role) {
            User::factory()->create([
                'name' => str($role->value)->headline()->toString(),
                'email' => "{$role->value}@callforce.test",
                'role' => $role,
            ]);
        }
        $this->call(CoreDataSeeder::class);
        $this->call(CampaignSeeder::class);
    }
}
