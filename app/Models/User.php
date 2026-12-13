<?php

namespace App\Models;

use App\Enums\RolePlateforme;
use App\Enums\StatutMembre;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

/**
 * Compte global d'un utilisateur de Lectorum.
 *
 * Identifiant UUID v7 (HasUuids) : non devinable et ordonné dans le temps.
 * `role_plateforme` et la suspension ne sont jamais assignables en masse.
 *
 * @property string $id
 * @property string $name
 * @property string $pseudo
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string|null $avatar_chemin
 * @property string|null $biographie
 * @property string|null $photo_chemin
 * @property string $langue
 * @property string $fuseau_horaire
 * @property RolePlateforme $role_plateforme
 * @property Carbon|null $suspendu_le
 * @property string|null $motif_suspension
 * @property Carbon|null $derniere_connexion_le
 * @property Carbon|null $created_at
 */
#[Fillable(['name', 'pseudo', 'email', 'password', 'biographie', 'langue', 'fuseau_horaire'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'role_plateforme' => 'utilisateur',
        'langue' => 'fr',
        'fuseau_horaire' => 'Africa/Abidjan',
        'avatar_chemin' => null,
        'biographie' => null,
        'suspendu_le' => null,
        'motif_suspension' => null,
        'derniere_connexion_le' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role_plateforme' => RolePlateforme::class,
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
        ];
    }

    /**
     * Communautés dont l'utilisateur est membre actif.
     *
     * Passe par la table pivot : c'est une liste personnelle, propre à
     * l'utilisateur authentifié, qui n'a pas besoin de communauté active.
     *
     * @return BelongsToMany<Communaute, $this>
     */
    public function communautes(): BelongsToMany
    {
        return $this->belongsToMany(Communaute::class, 'membres_communaute')
            ->withPivot(['id', 'role_id', 'statut', 'rejoint_le'])
            ->wherePivot('statut', StatutMembre::Actif->value);
    }

    /** @return HasMany<ObjectifLecture, $this> */
    public function objectifs(): HasMany
    {
        return $this->hasMany(ObjectifLecture::class);
    }

    /**
     * Bibliothèque personnelle : seul point d'entrée vers les livres_bibliotheque
     * d'un utilisateur (aucune autre requête ne doit les lire sans ce filtre).
     *
     * @return HasMany<LivreBibliotheque, $this>
     */
    public function bibliotheque(): HasMany
    {
        return $this->hasMany(LivreBibliotheque::class);
    }

    /**
     * Catégories personnelles de notes.
     *
     * @return HasMany<CategorieNote, $this>
     */
    public function categoriesNotes(): HasMany
    {
        return $this->hasMany(CategorieNote::class);
    }

    /**
     * @return HasMany<SeanceLecture, $this>
     */
    public function seances(): HasMany
    {
        return $this->hasMany(SeanceLecture::class);
    }

    /**
     * @return HasMany<NoteLecture, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(NoteLecture::class);
    }

    /**
     * @return HasMany<Citation, $this>
     */
    public function citations(): HasMany
    {
        return $this->hasMany(Citation::class);
    }

    /**
     * Vocabulaire personnel.
     *
     * @return HasMany<MotVocabulaire, $this>
     */
    public function mots(): HasMany
    {
        return $this->hasMany(MotVocabulaire::class);
    }

    /**
     * @return HasMany<RevisionVocabulaire, $this>
     */
    public function revisionsVocabulaire(): HasMany
    {
        return $this->hasMany(RevisionVocabulaire::class);
    }

    /**
     * Carnets de lecture de l'utilisateur.
     *
     * @return HasMany<CarnetLecture, $this>
     */
    public function carnets(): HasMany
    {
        return $this->hasMany(CarnetLecture::class);
    }

    /** Membre actif de cette communauté (requête directe, sans contexte de tenant) ? */
    public function estMembreActifDe(string $communauteId): bool
    {
        return $this->communautes()->whereKey($communauteId)->exists();
    }

    /** Adresse publique de la photo de profil, ou null. */
    public function photoUrl(): ?string
    {
        return $this->photo_chemin === null ? null : Storage::disk('public')->url($this->photo_chemin);
    }

    public function estSuperAdmin(): bool
    {
        return $this->role_plateforme === RolePlateforme::SuperAdmin;
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }
}
