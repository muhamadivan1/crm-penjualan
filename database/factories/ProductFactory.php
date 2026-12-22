<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => strtoupper(fake()->unique()->bothify('PRD-###??')),
            'name' => 'Paket '.fake()->unique()->words(2, true),
            'unit' => 'unit',
            'price' => fake()->numberBetween(10, 500) * 100_000,
            'is_active' => true,
        ];
    }
}
