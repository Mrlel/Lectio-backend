<?php

namespace Database\Factories;

use App\Enums\RolePlateforme;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fabrique de comptes pour les tests automatisés uniquement.
 *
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
            'pseudo' => fake()->unique()->userName().Str::lower(Str::random(4)),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('MotDePasse2026'),
            'remember_token' => Str::random(10),
            'photo_chemin' => null,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function suspendu(): static
    {
        return $this->state(fn () => ['suspendu_le' => now(), 'motif_suspension' => 'Test']);
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role_plateforme' => RolePlateforme::SuperAdmin]);
    }
}
