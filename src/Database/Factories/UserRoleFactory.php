<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\User\Models\UserRole;
use Override;

class UserRoleFactory extends Factory
{
    protected $model = UserRole::class;

    #[Override]
    public function definition(): array
    {
        return [
            'code' => fake()->slug(2),
            'name' => fake()->sentence(2),
            'description' => fake()->paragraph(),
            'permissions' => [
                'Admin.Dashboard' => 1,
                'Admin.Users' => 1,
            ],
        ];
    }
}
