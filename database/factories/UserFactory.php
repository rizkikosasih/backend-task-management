<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'avatar_url' => null,
            'email_verified_at' => now(),
            'password' => (static::$password ??= Hash::make('secret123')),
            'is_oauth_user' => false,
            'is_active' => true,
            'has_local_password' => true,
            'deactivated_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(
            fn (array $attributes) => [
                'email_verified_at' => null,
            ],
        );
    }

    public function inactive(): static
    {
        return $this->state(
            fn (array $attributes) => [
                'is_active' => false,
                'deactivated_at' => now(),
            ],
        );
    }

    public function oauthOnly(): static
    {
        return $this->state(
            fn (array $attributes) => [
                'password' => Hash::make(Str::random(64)),
                'is_oauth_user' => true,
                'has_local_password' => false,
            ],
        );
    }
}
