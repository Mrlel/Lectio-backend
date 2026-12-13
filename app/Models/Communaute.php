<?php

namespace App\Models;

use App\Enums\StatutCommunaute;
use App\Enums\VisibiliteCommunaute;
use App\Support\Tenancy\Scopes\CloisonnementCommunaute;
use Database\Factories\CommunauteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Communauté littéraire : le tenant de Lectorum.
 *
 * @property string $id
 * @property string $nom
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_chemin
 * @property string|null $logo_chemin
 * @property VisibiliteCommunaute $visibilite
 * @property StatutCommunaute $statut
 * @property string $proprietaire_id
 * @property int $nombre_membres
 * @property Carbon|null $fermee_le
 * @property Carbon|null $created_at
 */
class Communaute extends Model
{
    /** @use HasFactory<CommunauteFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'communautes';

    /** @var list<string> */
    protected $fillable = ['nom', 'description', 'visibilite'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'active',
        'description' => null,
        'logo_chemin' => null,
        'nombre_membres' => 0,
        'fermee_le' => null,
    ];

    protected function casts(): array
    {
        return [
            'visibilite' => VisibiliteCommunaute::class,
            'statut' => StatutCommunaute::class,
            'nombre_membres' => 'integer',
            'fermee_le' => 'datetime',
        ];
    }

    /** Les routes utilisent le slug, jamais l'identifiant interne. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proprietaire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proprietaire_id');
    }

    /**
     * @return HasOne<ParametresCommunaute, $this>
     */
    public function parametres(): HasOne
    {
        return $this->hasOne(ParametresCommunaute::class);
    }

    /**
     * Adhésions (modèle cloisonné : ne s'utilise que dans le contexte de cette communauté).
     * Sert notamment à la liaison imbriquée des routes /communities/{communaute}/members/{membre}.
     *
     * @return HasMany<MembreCommunaute, $this>
     */
    public function membres(): HasMany
    {
        return $this->hasMany(MembreCommunaute::class);
    }

    /**
     * Utilisateurs membres (via la table pivot, sans passer par le scope du modèle
     * MembreCommunaute) : à n'utiliser que pour des comptages ou des vérifications.
     *
     * @return BelongsToMany<User, $this>
     */
    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'membres_communaute')
            ->withPivot(['role_id', 'statut', 'rejoint_le'])
            ->wherePivot('statut', 'actif');
    }

    /**
     * Invitations (modèle cloisonné ; liaison imbriquée /invitations/{invitation}).
     *
     * @return HasMany<InvitationCommunaute, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(InvitationCommunaute::class);
    }

    /**
     * Publications de la communauté (liaison imbriquée /posts/{publication}).
     *
     * @return HasMany<Publication, $this>
     */
    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    /**
     * @return HasMany<Commentaire, $this>
     */
    public function commentaires(): HasMany
    {
        return $this->hasMany(Commentaire::class);
    }

    /**
     * @return HasMany<Signalement, $this>
     */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class);
    }

    /**
     * Demandes d'adhésion (modèle cloisonné ; liaison imbriquée /join-requests/{demande}).
     *
     * @return HasMany<DemandeAdhesion, $this>
     */
    public function demandes(): HasMany
    {
        return $this->hasMany(DemandeAdhesion::class);
    }

    /**
     * Paramètres lus hors du contexte de la communauté (découverte, demande
     * d'adhésion) : seul le mode d'adhésion en est exposé.
     *
     * @return HasOne<ParametresCommunaute, $this>
     */
    public function parametresDecouverte(): HasOne
    {
        return $this->hasOne(ParametresCommunaute::class)->withoutGlobalScope(CloisonnementCommunaute::class);
    }

    /**
     * Demandes d'adhésion (hors cloisonnement : utilisée pour « ma demande »
     * dans la découverte, filtrée par l'appelant).
     *
     * @return HasMany<DemandeAdhesion, $this>
     */
    public function demandesAdhesion(): HasMany
    {
        return $this->hasMany(DemandeAdhesion::class)->withoutGlobalScope(CloisonnementCommunaute::class);
    }

    public function estActive(): bool
    {
        return $this->statut === StatutCommunaute::Active;
    }

    /**
     * Communautés visibles dans la découverte : publiques et actives.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeDecouvrables(Builder $requete): void
    {
        $requete->where('visibilite', VisibiliteCommunaute::Publique)
            ->where('statut', StatutCommunaute::Active);
    }

    /** Adresse publique de l'image de la communauté, ou null. */
    public function imageUrl(): ?string
    {
        return $this->image_chemin === null ? null : Storage::disk('public')->url($this->image_chemin);
    }
}
