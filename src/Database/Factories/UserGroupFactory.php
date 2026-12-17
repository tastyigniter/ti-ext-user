<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\User\Models\UserGroup;
use Override;

class UserGroupFactory extends Factory
{
    protected $model = UserGroup::class;

    #[Override]
    public function definition(): array
    {
        return [
            'user_group_name' => fake()->text(32),
            'description' => fake()->paragraph(),
            'auto_assign' => true,
            'auto_assign_mode' => fake()->randomElement([1, 2]),
            'auto_assign_limit' => fake()->numberBetween(2, 50),
            'auto_assign_availability' => fake()->boolean(),
        ];
    }
}
