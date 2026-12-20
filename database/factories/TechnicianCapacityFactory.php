<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TechnicianCapacity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TechnicianCapacity>
 */
class TechnicianCapacityFactory extends Factory
{
    protected $model = TechnicianCapacity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'weekly_minutes' => 2400,
        ];
    }
}
