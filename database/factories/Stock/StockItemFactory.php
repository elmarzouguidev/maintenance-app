<?php

namespace Database\Factories\Stock;

use App\Models\Stock\StockItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockItem>
 */
class StockItemFactory extends Factory
{
    protected $model = StockItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'ART-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'name' => $this->faker->words(3, true),
            'description' => $this->faker->sentence(),
            'unit' => 'unité',
            'purchase_price' => 100,
            'selling_price' => 150,
            'minimum_stock' => 5,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'active' => true,
        ];
    }
}
