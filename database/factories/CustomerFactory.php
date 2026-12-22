<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'CUS-'.fake()->unique()->numerify('9###'),
            'name' => 'PT '.fake()->unique()->company(),
            'industry' => fake()->randomElement(config('crm.industries')),
            'city' => fake()->randomElement(['Bandung', 'Jakarta', 'Surabaya', 'Semarang', 'Bekasi']),
            'phone' => fake()->numerify('022-#######'),
            'email' => fake()->unique()->companyEmail(),
            'owner_id' => User::factory(),
            'is_active' => true,
        ];
    }
}
