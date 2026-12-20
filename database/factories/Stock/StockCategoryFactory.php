<?php

namespace Database\Factories\Stock;

use App\Models\Stock\StockCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCategory>
 */
class StockCategoryFactory extends Factory
{
    protected $model = StockCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'description' => $this->faker->sentence(),
            'active' => true,
        ];
    }
}
