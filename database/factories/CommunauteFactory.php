<?php

namespace Database\Factories;

use App\Enums\StatutCommunaute;
use App\Enums\VisibiliteCommunaute;
use App\Models\Communaute;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fabrique de communautés pour les tests. Préférer l'action CreerCommunaute
 * (helper creerCommunaute() des tests) qui crée aussi l'adhésion du propriétaire.
 *
 * @extends Factory<Communaute>
 */
class CommunauteFactory extends Factory
{
    protected $model = Communaute::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nom = fake()->unique()->words(3, true);

        return [
            'nom' => Str::ucfirst($nom),
            'slug' => Str::slug($nom).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(),
            'image_chemin' => null,
            'visibilite' => VisibiliteCommunaute::Publique,
            'statut' => StatutCommunaute::Active,
            'proprietaire_id' => User::factory(),
            'nombre_membres' => 0,
        ];
    }

    public function privee(): static
    {
        return $this->state(fn () => ['visibilite' => VisibiliteCommunaute::Privee]);
    }
}
