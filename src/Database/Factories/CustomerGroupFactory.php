<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\User\Models\CustomerGroup;
use Override;

class CustomerGroupFactory extends Factory
{
    protected $model = CustomerGroup::class;

    #[Override]
    public function definition(): array
    {
        return [
            'group_name' => fake()->sentence(2),
            'description' => fake()->paragraph(),
            'approval' => fake()->boolean(),
        ];
    }
}
