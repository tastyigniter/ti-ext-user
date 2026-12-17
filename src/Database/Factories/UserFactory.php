<?php

declare(strict_types=1);

namespace Igniter\User\Database\Factories;

use DateTimeInterface;
use Igniter\Flame\Database\Factories\Factory;
use Igniter\User\Models\User;
use Override;

class UserFactory extends Factory
{
    protected $model = User::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->name,
            'email' => fake()->email,
            'username' => str_slug(fake()->userName()),
            'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
            'activated_at' => fake()->dateTime()->format(DateTimeInterface::ATOM),
            'is_activated' => fake()->boolean(),
            'super_user' => false,
            'status' => fake()->boolean(),
        ];
    }

    public function superUser(): self
    {
        return $this->state(fn(array $attributes): array => [
            'is_activated' => true,
            'status' => true,
            'super_user' => true,
        ]);
    }
}
