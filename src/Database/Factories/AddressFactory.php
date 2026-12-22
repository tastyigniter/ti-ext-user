<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\System\Models\Country;
use Igniter\User\Models\Address;
use Override;

class AddressFactory extends Factory
{
    protected $model = Address::class;

    #[Override]
    public function definition(): array
    {
        return [
            'address_1' => fake()->streetAddress,
            'address_2' => fake()->address,
            'city' => fake()->city,
            'state' => fake()->word,
            'postcode' => fake()->postcode,
            'country_id' => Country::factory(),
        ];
    }
}
