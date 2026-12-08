<?php

namespace App\Enums;

/**
 * Catalogue des permissions communautaires.
 *
 * Chaque permission possède des rôles par défaut (table permission_role) que le
 * propriétaire peut surcharger pour sa communauté (table permissions_communaute).
 * Le propriétaire dispose toujours de toutes les permissions.
 */
enum PermissionCommunaute: string
{
    case ModifierCommunaute = 'communaute.modifier';
    case ConsulterJournal = 'communaute.consulter_journal';
    case VoirMembres = 'membres.voir';
    case InviterMembres = 'membres.inviter';
    case GererDemandes = 'membres.gerer_demandes';
    case ExclureMembres = 'membres.exclure';
    case AttribuerRoles = 'membres.attribuer_role';
    case Publier = 'publications.publier';
    case ModererPublications = 'publications.moderer';
    case EpinglerPublications = 'publications.epingler';
    case ModererCommentaires = 'commentaires.moderer';
    case TraiterSignalements = 'signalements.traiter';

    public function libelle(): string
    {
        return match ($this) {
            self::ModifierCommunaute => 'Modifier les informations et paramètres de la communauté',
            self::ConsulterJournal => 'Consulter le journal d’activité de la communauté',
            self::VoirMembres => 'Voir la liste des membres',
            self::InviterMembres => 'Inviter de nouveaux membres',
            self::GererDemandes => 'Accepter ou refuser les demandes d’adhésion',
            self::ExclureMembres => 'Exclure des membres',
            self::AttribuerRoles => 'Attribuer des rôles aux membres',
            self::Publier => 'Publier dans le fil de la communauté',
            self::ModererPublications => 'Masquer ou rétablir des publications',
            self::EpinglerPublications => 'Épingler des publications',
            self::ModererCommentaires => 'Masquer ou rétablir des commentaires',
            self::TraiterSignalements => 'Traiter les signalements',
        };
    }

    public function groupe(): string
    {
        return explode('.', $this->value)[0];
    }

    /**
     * Rôles disposant de la permission par défaut (hors propriétaire, implicite).
     *
     * @return list<RoleCommunaute>
     */
    public function rolesParDefaut(): array
    {
        $admin = RoleCommunaute::Administrateur;
        $modo = RoleCommunaute::Moderateur;
        $membre = RoleCommunaute::Membre;

        return match ($this) {
            self::ModifierCommunaute, self::ConsulterJournal, self::GererDemandes,
            self::AttribuerRoles, self::ExclureMembres => [$admin],
            self::InviterMembres => [$admin, $modo],
            self::ModererPublications, self::EpinglerPublications,
            self::ModererCommentaires, self::TraiterSignalements => [$admin, $modo],
            self::VoirMembres, self::Publier => [$admin, $modo, $membre],
        };
    }
}
