<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\User\Models\Customer;
use Override;

class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    #[Override]
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->email(),
            'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
            'telephone' => fake()->phoneNumber(),
            'newsletter' => fake()->boolean(),
            'address_id' => fake()->numberBetween(1, 9999),
            'customer_group_id' => fake()->numberBetween(1, 9999),
            'status' => true,
            'is_activated' => fake()->boolean(),
            'email_verified_at' => now(),
            'ip_address' => fake()->ipv6(),
        ];
    }
}
