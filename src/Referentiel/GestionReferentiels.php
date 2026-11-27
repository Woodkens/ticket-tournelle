<?php

namespace App\Referentiel;

use App\Entity\Categorie;
use App\Entity\Equipement;
use App\Entity\Salle;
use App\Entity\Utilisateur;
use App\Enum\ActionAudit;
use App\Security\JournalAuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Catégories, salles et équipements (US18, H10, D-39) : ajouter, modifier, désactiver, réactiver.
 *
 * Il n'existe AUCUNE suppression. Un élément désactivé disparaît des formulaires de déclaration, mais reste
 * affiché sur les tickets qui le citent : l'historique et les indicateurs restent justes.
 * Chaque action est journalisée (ENF-14) avec l'administrateur, l'élément visé et un détail.
 */
final class GestionReferentiels
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly JournalAuditLogger $journal,
    ) {
    }

    // ------------------------------------------------------------------ Catégories

    public function creerCategorie(Utilisateur $admin, string $libelleFr, string $libelleEn): Categorie
    {
        $this->libellesLibres($libelleFr, $libelleEn, null);
        $categorie = new Categorie($libelleFr, $libelleEn);
        $this->entityManager->persist($categorie);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielCree, $admin, 'categorie', $categorie->getId(), $categorie->getLibelleFr());

        return $categorie;
    }

    public function modifierCategorie(Utilisateur $admin, Categorie $categorie, string $libelleFr, string $libelleEn): void
    {
        $this->libellesLibres($libelleFr, $libelleEn, $categorie);
        $avant = $categorie->getLibelleFr();
        $categorie->renommer($libelleFr, $libelleEn);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielModifie, $admin, 'categorie', $categorie->getId(), sprintf('%s > %s', $avant, $categorie->getLibelleFr()));
    }

    public function changerEtatCategorie(Utilisateur $admin, Categorie $categorie, bool $actif): void
    {
        // Il doit rester au moins une catégorie active, sinon plus personne ne pourrait déclarer d'incident
        if (!$actif && $categorie->isActif() && 1 >= $this->compterActives(Categorie::class)) {
            throw new RefusReferentiel('references.rule.last_category');
        }
        $this->changerEtat($admin, $categorie, $actif, 'categorie', $categorie->getId(), $categorie->getLibelleFr());
    }

    // ------------------------------------------------------------------ Salles

    public function creerSalle(Utilisateur $admin, string $batiment, string $nom): Salle
    {
        $this->salleLibre($batiment, $nom, null);
        $salle = new Salle($batiment, $nom);
        $this->entityManager->persist($salle);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielCree, $admin, 'salle', $salle->getId(), $salle->getBatiment().' · '.$salle->getNom());

        return $salle;
    }

    public function modifierSalle(Utilisateur $admin, Salle $salle, string $batiment, string $nom): void
    {
        $this->salleLibre($batiment, $nom, $salle);
        $avant = $salle->getBatiment().' · '.$salle->getNom();
        $salle->renommer($batiment, $nom);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielModifie, $admin, 'salle', $salle->getId(), sprintf('%s > %s · %s', $avant, $salle->getBatiment(), $salle->getNom()));
    }

    public function changerEtatSalle(Utilisateur $admin, Salle $salle, bool $actif): void
    {
        if (!$actif && $salle->isActif() && 1 >= $this->compterActives(Salle::class)) {
            throw new RefusReferentiel('references.rule.last_room');
        }
        // Une salle désactivée emporte ses équipements hors des formulaires (sans changer leur propre état)
        $this->changerEtat($admin, $salle, $actif, 'salle', $salle->getId(), $salle->getBatiment().' · '.$salle->getNom());
    }

    // ------------------------------------------------------------------ Équipements

    public function creerEquipement(Utilisateur $admin, Salle $salle, string $type): Equipement
    {
        $this->equipementLibre($salle, $type, null);
        $equipement = new Equipement($salle, $type);
        $this->entityManager->persist($equipement);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielCree, $admin, 'equipement', $equipement->getId(), sprintf('%s (%s · %s)', $equipement->getType(), $salle->getBatiment(), $salle->getNom()));

        return $equipement;
    }

    public function modifierEquipement(Utilisateur $admin, Equipement $equipement, string $type): void
    {
        $this->equipementLibre($equipement->getSalle(), $type, $equipement);
        $avant = $equipement->getType();
        $equipement->renommer($type);
        $this->entityManager->flush();
        $this->tracer(ActionAudit::ReferentielModifie, $admin, 'equipement', $equipement->getId(), sprintf('%s > %s', $avant, $equipement->getType()));
    }

    public function changerEtatEquipement(Utilisateur $admin, Equipement $equipement, bool $actif): void
    {
        $this->changerEtat($admin, $equipement, $actif, 'equipement', $equipement->getId(), $equipement->getType());
    }

    // ------------------------------------------------------------------ Outils

    private function changerEtat(Utilisateur $admin, Categorie|Salle|Equipement $element, bool $actif, string $type, ?int $id, string $libelle): void
    {
        if ($element->isActif() === $actif) {
            throw new RefusReferentiel($actif ? 'references.rule.already_enabled' : 'references.rule.already_disabled');
        }
        $element->setActif($actif);
        $this->entityManager->flush();
        $this->tracer($actif ? ActionAudit::ReferentielReactive : ActionAudit::ReferentielDesactive, $admin, $type, $id, $libelle);
    }

    private function tracer(ActionAudit $action, Utilisateur $admin, string $type, ?int $id, string $detail): void
    {
        $this->journal->tracer($action, $admin, $type, $id, $detail);
    }

    /** @param class-string $classe */
    private function compterActives(string $classe): int
    {
        return $this->entityManager->getRepository($classe)->count(['actif' => true]);
    }

    private function libellesLibres(string $libelleFr, string $libelleEn, ?Categorie $saufCelleCi): void
    {
        $depot = $this->entityManager->getRepository(Categorie::class);
        foreach ([['libelleFr', trim($libelleFr)], ['libelleEn', trim($libelleEn)]] as [$champ, $valeur]) {
            $existante = $depot->findOneBy([$champ => $valeur]);
            if (null !== $existante && $existante !== $saufCelleCi) {
                throw new RefusReferentiel('references.rule.category_taken');
            }
        }
    }

    private function salleLibre(string $batiment, string $nom, ?Salle $saufCelleCi): void
    {
        $existante = $this->entityManager->getRepository(Salle::class)->findOneBy(['batiment' => trim($batiment), 'nom' => trim($nom)]);
        if (null !== $existante && $existante !== $saufCelleCi) {
            throw new RefusReferentiel('references.rule.room_taken');
        }
    }

    private function equipementLibre(Salle $salle, string $type, ?Equipement $saufCeluiCi): void
    {
        $existant = $this->entityManager->getRepository(Equipement::class)->findOneBy(['salle' => $salle, 'type' => trim($type)]);
        if (null !== $existant && $existant !== $saufCeluiCi) {
            throw new RefusReferentiel('references.rule.equipment_taken');
        }
    }
}
