<?php

use App\Http\Controllers\Api\V1\Bibliotheque\BibliothequeController;
use App\Http\Controllers\Api\V1\Bibliotheque\CatalogueController;
use App\Http\Controllers\Api\V1\Bibliotheque\FichierLivreController;
use App\Http\Controllers\Api\V1\Carnets\CarnetController;
use App\Http\Controllers\Api\V1\Communautes\AdhesionController;
use App\Http\Controllers\Api\V1\Communautes\CommunauteController;
use App\Http\Controllers\Api\V1\Communautes\DemandeAdhesionController;
use App\Http\Controllers\Api\V1\Communautes\InvitationController;
use App\Http\Controllers\Api\V1\Communautes\InvitationRecueController;
use App\Http\Controllers\Api\V1\Communautes\MembreController;
use App\Http\Controllers\Api\V1\Communautes\ModerationController;
use App\Http\Controllers\Api\V1\Communautes\ParametresController;
use App\Http\Controllers\Api\V1\Communautes\PermissionController;
use App\Http\Controllers\Api\V1\Communautes\RejoindreController;
use App\Http\Controllers\Api\V1\Interactions\CommentaireController;
use App\Http\Controllers\Api\V1\Interactions\FavoriController;
use App\Http\Controllers\Api\V1\Interactions\PublicationController;
use App\Http\Controllers\Api\V1\Interactions\ReactionController;
use App\Http\Controllers\Api\V1\Interactions\SignalementController;
use App\Http\Controllers\Api\V1\Notes\CategorieNoteController;
use App\Http\Controllers\Api\V1\Notes\CitationController;
use App\Http\Controllers\Api\V1\Notes\NoteController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Objectifs\ObjectifController;
use App\Http\Controllers\Api\V1\Profil\PhotoProfilController;
use App\Http\Controllers\Api\V1\Profil\ProfilController;
use App\Http\Controllers\Api\V1\Profil\ResumeController;
use App\Http\Controllers\Api\V1\Profil\SessionController;
use App\Http\Controllers\Api\V1\Seances\SeanceController;
use App\Http\Controllers\Api\V1\Statistiques\StatistiqueController;
use App\Http\Controllers\Api\V1\Vocabulaire\MotVocabulaireController;
use App\Http\Controllers\Api\V1\Vocabulaire\RevisionVocabulaireController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Lectorum — version 1 (préfixe /api/v1, voir bootstrap/app.php)
|--------------------------------------------------------------------------
|
| Les routes d'authentification (inscription, connexion, déconnexion,
| vérification d'e-mail, mot de passe oublié, changement de mot de passe)
| sont déclarées dans routes/auth.php, sous le préfixe /api/v1/auth.
|
| Règles communes :
|  - auth:sanctum + compte.actif sur toutes les routes connectées ;
|  - email.verifie sur les opérations d'écriture ;
|  - communaute.membre sur tout ce qui concerne une communauté : la communauté
|    active est déduite de l'URL ET de l'adhésion vérifiée, jamais du corps.
|
*/

Route::middleware(['auth:sanctum', 'compte.actif'])->group(function () {
    Route::get('auth/user', [ProfilController::class, 'show'])->name('auth.user');

    // --- Profil et sessions -------------------------------------------------
    Route::prefix('profile')->name('profil.')->group(function () {
        Route::get('/', [ProfilController::class, 'show'])->name('show');
        Route::patch('/', [ProfilController::class, 'update'])->name('update');
        Route::post('photo', [PhotoProfilController::class, 'store'])->middleware('throttle:sensible')->name('photo.store');
        Route::delete('photo', [PhotoProfilController::class, 'destroy'])->name('photo.destroy');
        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions', [SessionController::class, 'destroyAutres'])->name('sessions.destroy-autres');
        Route::delete('sessions/{empreinte}', [SessionController::class, 'destroy'])
            ->where('empreinte', '[a-f0-9]{32}')->name('sessions.destroy');
    });

    // --- Catalogue global et référentiels -------------------------------------
    Route::get('categories', [CatalogueController::class, 'categories'])->name('categories.index');
    Route::get('genres', [CatalogueController::class, 'genres'])->name('genres.index');
    Route::get('authors', [CatalogueController::class, 'auteurs'])->name('auteurs.index');
    Route::get('books', [CatalogueController::class, 'index'])->name('livres.index');
    Route::get('books/isbn-lookup', [CatalogueController::class, 'rechercherIsbn'])
        ->middleware('throttle:recherche-isbn')->name('livres.isbn');

    Route::middleware('email.verifie')->prefix('books/{livre}')->whereUuid('livre')->name('livres.')->group(function () {
        Route::patch('/', [CatalogueController::class, 'update'])->name('update');
        Route::post('cover', [CatalogueController::class, 'enregistrerCouverture'])->name('couverture.store');
        Route::delete('cover', [CatalogueController::class, 'supprimerCouverture'])->name('couverture.destroy');
    });

    // --- Bibliothèque personnelle --------------------------------------------
    Route::prefix('my-library')->name('bibliotheque.')->group(function () {
        Route::get('/', [BibliothequeController::class, 'index'])->name('index');
        Route::get('filters', [BibliothequeController::class, 'filtres'])->name('filtres');
        Route::get('choices', [BibliothequeController::class, 'choix'])->name('choix');
        Route::get('{entree}', [BibliothequeController::class, 'show'])->whereUuid('entree')->name('show');
        Route::get('{entree}/sessions', [SeanceController::class, 'parLivre'])->whereUuid('entree')->name('seances');
        Route::get('{entree}/file', [FichierLivreController::class, 'show'])->whereUuid('entree')->name('fichier.show');

        Route::middleware('email.verifie')->group(function () {
            Route::post('/', [BibliothequeController::class, 'store'])->name('store');
            Route::patch('{entree}', [BibliothequeController::class, 'update'])->whereUuid('entree')->name('update');
            Route::delete('{entree}', [BibliothequeController::class, 'destroy'])->whereUuid('entree')->name('destroy');
            Route::post('{entree}/file', [FichierLivreController::class, 'store'])
                ->whereUuid('entree')->middleware('throttle:20,1')->name('fichier.store');
            Route::delete('{entree}/file', [FichierLivreController::class, 'destroy'])->whereUuid('entree')->name('fichier.destroy');
            Route::put('{entree}/file/position', [FichierLivreController::class, 'position'])->whereUuid('entree')->name('fichier.position');
        });
    });

    // --- Carnets de lecture ---------------------------------------------------
    Route::prefix('notebooks')->name('carnets.')->group(function () {
        Route::get('/', [CarnetController::class, 'index'])->name('index');
        Route::get('{carnet}', [CarnetController::class, 'show'])->whereUuid('carnet')->name('show');
        Route::get('{carnet}/sessions', [SeanceController::class, 'index'])->whereUuid('carnet')->name('seances.index');

        Route::middleware('email.verifie')->group(function () {
            Route::post('/', [CarnetController::class, 'store'])->name('store');
            Route::prefix('{carnet}')->whereUuid('carnet')->group(function () {
                Route::patch('/', [CarnetController::class, 'update'])->name('update');
                Route::delete('/', [CarnetController::class, 'destroy'])->name('destroy');
                Route::post('archive', [CarnetController::class, 'archiver'])->name('archiver');
                Route::post('unarchive', [CarnetController::class, 'desarchiver'])->name('desarchiver');
                Route::post('sessions', [SeanceController::class, 'store'])->name('seances.store');
            });
        });
    });

    // --- Chiffres de l'écran « Aujourd'hui » --------------------------------
    Route::get('my-summary', ResumeController::class)->name('resume');

    // --- Notifications internes ---------------------------------------------
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('unread-count', [NotificationController::class, 'compteur'])->name('compteur');
        Route::post('read-all', [NotificationController::class, 'toutLire'])->name('tout-lire');
        Route::post('{notification}/read', [NotificationController::class, 'lire'])->whereUuid('notification')->name('lire');
        Route::delete('{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification')->name('destroy');
    });

    // --- Objectifs de lecture et statistiques --------------------------------
    Route::prefix('goals')->name('objectifs.')->group(function () {
        Route::get('/', [ObjectifController::class, 'index'])->name('index');
        Route::get('{objectif}', [ObjectifController::class, 'show'])->whereUuid('objectif')->name('show');
        Route::middleware('email.verifie')->group(function () {
            Route::post('/', [ObjectifController::class, 'store'])->name('store');
            Route::patch('{objectif}', [ObjectifController::class, 'update'])->whereUuid('objectif')->name('update');
            Route::delete('{objectif}', [ObjectifController::class, 'destroy'])->whereUuid('objectif')->name('destroy');
        });
    });
    Route::get('statistics/{periode}', StatistiqueController::class)
        ->whereIn('periode', ['weekly', 'monthly', 'yearly'])->name('statistiques');

    // --- Séances de lecture ---------------------------------------------------
    Route::prefix('reading-sessions/{seance}')->whereUuid('seance')->name('seances.')->group(function () {
        Route::get('/', [SeanceController::class, 'show'])->name('show');
        Route::middleware('email.verifie')->group(function () {
            Route::patch('/', [SeanceController::class, 'update'])->name('update');
            Route::delete('/', [SeanceController::class, 'destroy'])->name('destroy');
        });
    });

    // --- Notes, citations et catégories de notes ----------------------------
    Route::get('note-categories', [CategorieNoteController::class, 'index'])->name('categories-notes.index');
    Route::middleware('email.verifie')->prefix('note-categories')->name('categories-notes.')->group(function () {
        Route::post('/', [CategorieNoteController::class, 'store'])->name('store');
        Route::patch('{categorie}', [CategorieNoteController::class, 'update'])->whereUuid('categorie')->name('update');
        Route::delete('{categorie}', [CategorieNoteController::class, 'destroy'])->whereUuid('categorie')->name('destroy');
    });

    foreach (['reading-notes' => [NoteController::class, 'notes'], 'quotes' => [CitationController::class, 'citations']] as $chemin => [$controleur, $nom]) {
        Route::prefix($chemin)->name("{$nom}.")->group(function () use ($controleur) {
            Route::get('/', [$controleur, 'index'])->name('index');
            Route::get('{id}', [$controleur, 'show'])->whereUuid('id')->name('show');
            Route::middleware('email.verifie')->group(function () use ($controleur) {
                Route::post('/', [$controleur, 'store'])->name('store');
                Route::patch('{id}', [$controleur, 'update'])->whereUuid('id')->name('update');
                Route::delete('{id}', [$controleur, 'destroy'])->whereUuid('id')->name('destroy');
            });
        });
    }

    // --- Vocabulaire personnel et révision -----------------------------------
    Route::prefix('vocabulary')->name('vocabulaire.')->group(function () {
        Route::get('/', [MotVocabulaireController::class, 'index'])->name('index');
        Route::get('review/next', [RevisionVocabulaireController::class, 'prochains'])->name('revision.prochains');
        Route::get('history', [RevisionVocabulaireController::class, 'historique'])->name('historique');
        Route::get('{mot}', [MotVocabulaireController::class, 'show'])->whereUuid('mot')->name('show');
        Route::middleware('email.verifie')->group(function () {
            Route::post('/', [MotVocabulaireController::class, 'store'])->name('store');
            Route::post('review', [RevisionVocabulaireController::class, 'store'])->name('revision.store');
            Route::patch('{mot}', [MotVocabulaireController::class, 'update'])->whereUuid('mot')->name('update');
            Route::delete('{mot}', [MotVocabulaireController::class, 'destroy'])->whereUuid('mot')->name('destroy');
        });
    });

    // --- Communautés : découverte et liste personnelle ----------------------
    Route::get('communities', [CommunauteController::class, 'index'])->name('communautes.index');
    Route::get('my-communities', [CommunauteController::class, 'mesCommunautes'])->name('communautes.miennes');
    Route::post('communities', [CommunauteController::class, 'store'])
        ->middleware(['email.verifie', 'throttle:sensible'])->name('communautes.store');
    Route::get('communities/{slug}', [CommunauteController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->name('communautes.show');

    // --- Adhésion : lien ou code d'invitation, demandes ------------------------
    Route::middleware('throttle:code-invitation')->group(function () {
        Route::post('join/preview', [RejoindreController::class, 'apercu'])->name('rejoindre.apercu');
        Route::post('join', [RejoindreController::class, 'rejoindre'])->middleware('email.verifie')->name('rejoindre');
    });
    Route::get('my-invitations', [InvitationRecueController::class, 'index'])->name('invitations.recues');
    Route::middleware('email.verifie')->prefix('my-invitations/{invitation}')->whereUuid('invitation')->name('invitations.recues.')->group(function () {
        Route::post('accept', [InvitationRecueController::class, 'accepter'])->name('accepter');
        Route::post('decline', [InvitationRecueController::class, 'decliner'])->name('decliner');
    });
    Route::get('my-join-requests', [DemandeAdhesionController::class, 'miennes'])->name('demandes.miennes');
    Route::delete('my-join-requests/{demande}', [DemandeAdhesionController::class, 'annuler'])
        ->whereUuid('demande')->name('demandes.annuler');
    Route::post('communities/{slug}/join-requests', [DemandeAdhesionController::class, 'store'])
        ->where('slug', '[a-z0-9-]+')->middleware(['email.verifie', 'throttle:sensible'])->name('demandes.store');

    // --- Publications, commentaires, réactions, favoris, signalements ----------
    // Mêmes routes dans l'espace public (/posts) et dans une communauté
    // (/communities/{c}/posts) : le contexte fixe l'espace, jamais le client.
    $routesInteractions = function (): void {
        Route::get('posts', [PublicationController::class, 'index'])->name('publications.index');
        Route::get('posts/{publication}', [PublicationController::class, 'show'])->whereUuid('publication')->name('publications.show');
        Route::get('posts/{publication}/comments', [CommentaireController::class, 'index'])->whereUuid('publication')->name('commentaires.index');

        Route::middleware('email.verifie')->group(function () {
            Route::post('posts', [PublicationController::class, 'store'])->middleware('throttle:contribution')->name('publications.store');

            Route::prefix('posts/{publication}')->whereUuid('publication')->name('publications.')->group(function () {
                Route::patch('/', [PublicationController::class, 'update'])->name('update');
                Route::delete('/', [PublicationController::class, 'destroy'])->name('destroy');
                Route::post('approve', [PublicationController::class, 'approuver'])->name('approuver');
                Route::post('hide', [PublicationController::class, 'masquer'])->name('masquer');
                Route::post('restore', [PublicationController::class, 'retablir'])->name('retablir');
                Route::put('pin', [PublicationController::class, 'epingler'])->name('epingler');
                Route::delete('pin', [PublicationController::class, 'desepingler'])->name('desepingler');
                Route::put('reaction', [ReactionController::class, 'reagirPublication'])->name('reagir');
                Route::delete('reaction', [ReactionController::class, 'retirerPublication'])->name('retirer-reaction');
                Route::put('bookmark', [FavoriController::class, 'ajouter'])->name('favori');
                Route::delete('bookmark', [FavoriController::class, 'retirer'])->name('retirer-favori');
                Route::post('report', [SignalementController::class, 'signalerPublication'])->middleware('throttle:sensible')->name('signaler');
                Route::post('comments', [CommentaireController::class, 'store'])->middleware('throttle:contribution')->name('commenter');
            });

            Route::prefix('comments/{commentaire}')->whereUuid('commentaire')->name('commentaires.')->group(function () {
                Route::patch('/', [CommentaireController::class, 'update'])->name('update');
                Route::delete('/', [CommentaireController::class, 'destroy'])->name('destroy');
                Route::post('hide', [CommentaireController::class, 'masquer'])->name('masquer');
                Route::post('restore', [CommentaireController::class, 'retablir'])->name('retablir');
                Route::put('reaction', [ReactionController::class, 'reagirCommentaire'])->name('reagir');
                Route::delete('reaction', [ReactionController::class, 'retirerCommentaire'])->name('retirer-reaction');
                Route::post('report', [SignalementController::class, 'signalerCommentaire'])->middleware('throttle:sensible')->name('signaler');
            });
        });
    };

    Route::name('public.')->group($routesInteractions);
    Route::get('my-bookmarks', [FavoriController::class, 'index'])->name('favoris.index');

    // --- Communauté active (tenant) ------------------------------------------
    Route::prefix('communities/{communaute}')
        ->where(['communaute' => '[a-z0-9-]+'])
        ->middleware('communaute.membre')
        ->scopeBindings()
        ->name('communautes.')
        ->group(function () use ($routesInteractions) {
            Route::get('members', [MembreController::class, 'index'])->name('membres.index');
            Route::get('notebooks', [CarnetController::class, 'partages'])->name('carnets.index');
            Route::get('notes', [NoteController::class, 'partages'])->name('notes.index');
            Route::get('quotes', [CitationController::class, 'partages'])->name('citations.index');

            Route::middleware('communaute.oublier')->group(function () use ($routesInteractions) {
                $routesInteractions();
                Route::middleware('email.verifie')->group(function () {
                    Route::get('reports', [SignalementController::class, 'index'])->name('signalements.index');
                    Route::post('reports/{signalement}/resolve', [SignalementController::class, 'traiter'])
                        ->whereUuid('signalement')->name('signalements.traiter');
                });
            });

            Route::middleware('email.verifie')->group(function () {
                Route::patch('/', [CommunauteController::class, 'update'])->name('update');
                Route::post('image', [CommunauteController::class, 'enregistrerImage'])->middleware('throttle:sensible')->name('image.store');
                Route::delete('image', [CommunauteController::class, 'supprimerImage'])->name('image.destroy');
                Route::delete('/', [CommunauteController::class, 'destroy'])->name('destroy');
                Route::post('close', [CommunauteController::class, 'fermer'])->name('fermer');
                Route::post('reopen', [CommunauteController::class, 'rouvrir'])->name('rouvrir');

                Route::get('settings', [ParametresController::class, 'show'])->name('parametres.show');
                Route::put('settings', [ParametresController::class, 'update'])->name('parametres.update');

                Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
                Route::put('permissions', [PermissionController::class, 'update'])->name('permissions.update');

                Route::patch('members/{membre}', [MembreController::class, 'update'])->name('membres.update');
                Route::delete('members/{membre}', [MembreController::class, 'destroy'])->name('membres.destroy');

                Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
                Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:sensible')->name('invitations.store');
                Route::post('invitations/direct', [InvitationController::class, 'inviterLecteur'])->middleware('throttle:sensible')->name('invitations.directe');
                Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

                Route::get('join-requests', [DemandeAdhesionController::class, 'index'])->name('demandes.index');
                Route::post('join-requests/{demande}/accept', [DemandeAdhesionController::class, 'accepter'])->name('demandes.accepter');
                Route::post('join-requests/{demande}/reject', [DemandeAdhesionController::class, 'refuser'])->name('demandes.refuser');

                Route::get('excluded-members', [ModerationController::class, 'exclus'])->name('exclus.index');
                Route::delete('excluded-members/{membre}', [ModerationController::class, 'leverExclusion'])->name('exclus.lever');
                Route::get('activity', [ModerationController::class, 'journal'])->name('journal');

                Route::post('leave', [AdhesionController::class, 'quitter'])->name('quitter');
                Route::post('transfer-ownership', [AdhesionController::class, 'transfererPropriete'])->name('transferer');
            });
        });
});
