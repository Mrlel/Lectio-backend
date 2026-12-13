<?php

namespace App\Services\Vocabulaire;

use App\Enums\TypeExercice;
use App\Models\MotVocabulaire;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Prépare les exercices de révision et corrige les réponses.
 *
 * Les questions ne contiennent pas la réponse, sauf pour la carte mémoire
 * (auto-évaluation : le verso est nécessaire). Un exercice impossible
 * (choix multiple avec moins de quatre mots, phrase sans exemple
 * contenant le mot) se replie sur un exercice voisin.
 */
final class ExercicesVocabulaire
{
    private const NOMBRE_CHOIX = 4;

    /**
     * Prochains mots à revoir, avec leur exercice.
     *
     * @return list<array<string, mixed>>
     */
    public function prochains(User $utilisateur, ?TypeExercice $type, int $limite): array
    {
        $mots = $utilisateur->mots()->aRevoir()
            ->orderBy('prochaine_revision_le')->orderBy('mot_normalise')
            ->limit($limite)->get();

        $leurres = $utilisateur->mots()
            ->whereNotIn('id', $mots->modelKeys())
            ->inRandomOrder()->limit(60)->get(['id', 'mot', 'definition']);
        $reserve = $mots->concat($leurres);

        return $mots->map(fn (MotVocabulaire $mot) => $this->exercice($mot, $type, $reserve))->values()->all();
    }

    /**
     * @param  Collection<int, MotVocabulaire>  $reserve
     * @return array<string, mixed>
     */
    public function exercice(MotVocabulaire $mot, ?TypeExercice $type, Collection $reserve): array
    {
        $autres = $reserve->reject(fn (MotVocabulaire $autre) => $autre->id === $mot->id
            || MotVocabulaire::normaliser($autre->mot) === $mot->mot_normalise);
        $possibles = $this->typesPossibles($mot, $autres);
        $type = $type !== null && in_array($type, $possibles, true)
            ? $type
            : ($type === null ? $possibles[array_rand($possibles)] : $this->repli($type));

        $exercice = [
            'mot_vocabulaire_id' => $mot->id,
            'type_exercice' => $type->value,
            'nature_grammaticale' => $mot->nature_grammaticale->value,
        ];

        return $exercice + match ($type) {
            TypeExercice::CarteMemoire => [
                'question' => ['mot' => $mot->mot],
                'verso' => ['definition' => $mot->definition, 'exemple' => $mot->exemple, 'synonymes' => $mot->synonymes ?? []],
            ],
            TypeExercice::QcmDefinition => [
                'question' => ['mot' => $mot->mot],
                'choix' => $this->choix($mot, $autres, fn (MotVocabulaire $m) => $m->definition),
            ],
            TypeExercice::QcmMot => [
                'question' => ['definition' => $mot->definition],
                'choix' => $this->choix($mot, $autres, fn (MotVocabulaire $m) => $m->mot),
            ],
            TypeExercice::SaisieMot => [
                'question' => ['definition' => $mot->definition, 'indice' => $this->indice($mot)],
            ],
            TypeExercice::PhraseACompleter => [
                'question' => [
                    'phrase' => (string) $this->phraseATrous($mot),
                    'definition' => $mot->definition,
                    'indice' => $this->indice($mot),
                ],
            ],
        };
    }

    /**
     * Corrige une réponse et renvoie la qualité (0 à 5) à appliquer.
     */
    public function qualite(MotVocabulaire $mot, TypeExercice $type, ?string $reponse, ?int $autoEvaluation): int
    {
        if ($type->estAutoEvalue()) {
            return (int) $autoEvaluation;
        }

        $reponse = trim((string) $reponse);

        if ($type->estChoixMultiple()) {
            return $reponse === $mot->id ? 4 : 1;
        }

        if (Str::lower($reponse) === Str::lower(trim($mot->mot))) {
            return 5;
        }

        // Juste à l'accent ou à la majuscule près.
        return MotVocabulaire::normaliser($reponse) === $mot->mot_normalise ? 4 : 1;
    }

    /**
     * @param  Collection<int, MotVocabulaire>  $autres
     * @return list<TypeExercice>
     */
    private function typesPossibles(MotVocabulaire $mot, Collection $autres): array
    {
        $types = [TypeExercice::CarteMemoire, TypeExercice::SaisieMot];

        if ($autres->unique(fn (MotVocabulaire $m) => MotVocabulaire::normaliser($m->mot))->count() >= self::NOMBRE_CHOIX - 1) {
            $types[] = TypeExercice::QcmDefinition;
            $types[] = TypeExercice::QcmMot;
        }

        if ($this->phraseATrous($mot) !== null) {
            $types[] = TypeExercice::PhraseACompleter;
        }

        return $types;
    }

    /** Exercice voisin quand celui demandé est impossible pour ce mot. */
    private function repli(TypeExercice $demande): TypeExercice
    {
        return match ($demande) {
            TypeExercice::PhraseACompleter => TypeExercice::SaisieMot,
            default => TypeExercice::CarteMemoire,
        };
    }

    /**
     * Quatre propositions mélangées, dont la bonne ; l'identifiant de chaque
     * proposition est celui du mot dont elle provient.
     *
     * @param  Collection<int, MotVocabulaire>  $autres
     * @param  callable(MotVocabulaire): string  $texte
     * @return list<array{id: string, texte: string}>
     */
    private function choix(MotVocabulaire $mot, Collection $autres, callable $texte): array
    {
        $leurres = $autres->shuffle()
            ->unique(fn (MotVocabulaire $m) => MotVocabulaire::normaliser($texte($m)))
            ->reject(fn (MotVocabulaire $m) => MotVocabulaire::normaliser($texte($m)) === MotVocabulaire::normaliser($texte($mot)))
            ->take(self::NOMBRE_CHOIX - 1);

        return $leurres->push($mot)->shuffle()
            ->map(fn (MotVocabulaire $m) => ['id' => $m->id, 'texte' => $texte($m)])
            ->values()->all();
    }

    /** L'exemple, le mot (et ses formes fléchies) remplacé par un trou. */
    private function phraseATrous(MotVocabulaire $mot): ?string
    {
        if ($mot->exemple === null || $mot->exemple === '') {
            return null;
        }

        $motif = '/(?<![\p{L}\p{M}])'.preg_quote(trim($mot->mot), '/').'[\p{L}\p{M}]{0,3}(?![\p{L}\p{M}])/iu';
        $phrase = preg_replace($motif, '_____', $mot->exemple, -1, $remplacements);

        return $remplacements > 0 ? $phrase : null;
    }

    /**
     * @return array{premiere_lettre: string, longueur: int}
     */
    private function indice(MotVocabulaire $mot): array
    {
        return ['premiere_lettre' => mb_substr(trim($mot->mot), 0, 1), 'longueur' => mb_strlen(trim($mot->mot))];
    }
}
