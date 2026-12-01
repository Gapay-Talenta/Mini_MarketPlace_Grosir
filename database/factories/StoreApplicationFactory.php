<?php

namespace Database\Factories;

use App\Models\StoreApplication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoreApplication>
 */
class StoreApplicationFactory extends Factory
{
    protected $model = StoreApplication::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Grosir '.fake()->unique()->company();
        $accountNumber = fake()->numerify('##########');

        return [
            'store_name' => $name,
            'store_slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'pic_name' => fake()->name(),
            'pic_email' => fake()->unique()->safeEmail(),
            'pic_phone' => '08'.fake()->numerify('##########'),
            'bank_name' => fake()->randomElement(['BCA', 'BRI', 'Mandiri', 'BNI']),
            'account_holder_name' => fake()->name(),
            'account_number_encrypted' => $accountNumber,
            'account_last4' => substr($accountNumber, -4),
            'status' => 'pending',
        ];
    }
}
