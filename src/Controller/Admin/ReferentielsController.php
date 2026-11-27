<?php

namespace App\Controller\Admin;

use App\Entity\Categorie;
use App\Entity\Equipement;
use App\Entity\Salle;
use App\Entity\Utilisateur;
use App\Form\Admin\CategorieType;
use App\Form\Admin\EquipementType;
use App\Form\Admin\SalleType;
use App\Referentiel\GestionReferentiels;
use App\Referentiel\RefusReferentiel;
use App\Security\Voter\AccesAdminVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Écran « Catégories et salles » (US18, H10, D-39) : réservé à l'administrateur, double authentification validée.
 * Ajouter, modifier, désactiver, réactiver. Aucune suppression : ni route, ni bouton, ni méthode.
 */
#[Route('/{_locale}/admin/referentiels', requirements: ['_locale' => 'fr|en'])]
#[IsGranted(AccesAdminVoter::ACCES_ADMIN)]
final class ReferentielsController extends AbstractController
{
    public function __construct(
        private readonly GestionReferentiels $gestion,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_admin_referentiels', methods: ['GET', 'POST'])]
    public function liste(Request $request): Response
    {
        $nouvelleCategorie = $this->container->get('form.factory')->createNamed('categorie', CategorieType::class);
        $nouvelleSalle = $this->container->get('form.factory')->createNamed('salle', SalleType::class);

        if ($request->isMethod('POST')) {
            $reponse = $this->enregistrer($nouvelleCategorie, $request, fn (array $s) => $this->gestion->creerCategorie($this->admin(), $s['libelleFr'], $s['libelleEn']), 'references.flash.created')
                ?? $this->enregistrer($nouvelleSalle, $request, fn (array $s) => $this->gestion->creerSalle($this->admin(), $s['batiment'], $s['nom']), 'references.flash.created');
            if (null !== $reponse) {
                return $reponse;
            }
        }

        return $this->render('admin/referentiels/liste.html.twig', [
            'categories' => $this->entityManager->getRepository(Categorie::class)->findBy([], ['id' => 'ASC']),
            'salles' => $this->entityManager->getRepository(Salle::class)->findBy([], ['batiment' => 'ASC', 'nom' => 'ASC']),
            'nombre_equipements' => $this->nombreEquipementsParSalle(),
            'form_categorie' => $nouvelleCategorie,
            'form_salle' => $nouvelleSalle,
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/categories/{id}', name: 'app_admin_referentiel_categorie', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function categorie(Categorie $categorie, Request $request): Response
    {
        $formulaire = $this->createForm(CategorieType::class, ['libelleFr' => $categorie->getLibelleFr(), 'libelleEn' => $categorie->getLibelleEn()]);

        return $this->enregistrer($formulaire, $request, fn (array $s) => $this->gestion->modifierCategorie($this->admin(), $categorie, $s['libelleFr'], $s['libelleEn']), 'references.flash.updated')
            ?? $this->render('admin/referentiels/categorie.html.twig', ['categorie' => $categorie, 'formulaire' => $formulaire], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/salles/{id}', name: 'app_admin_referentiel_salle', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function salle(Salle $salle, Request $request): Response
    {
        $fabrique = $this->container->get('form.factory');
        $modification = $fabrique->createNamed('salle', SalleType::class, ['batiment' => $salle->getBatiment(), 'nom' => $salle->getNom()]);
        $nouvelEquipement = $fabrique->createNamed('equipement', EquipementType::class);

        $reponse = $this->enregistrer($modification, $request, fn (array $s) => $this->gestion->modifierSalle($this->admin(), $salle, $s['batiment'], $s['nom']), 'references.flash.updated', $salle)
            ?? $this->enregistrer($nouvelEquipement, $request, fn (array $s) => $this->gestion->creerEquipement($this->admin(), $salle, $s['type']), 'references.flash.created', $salle);

        return $reponse ?? $this->render('admin/referentiels/salle.html.twig', [
            'salle' => $salle,
            'equipements' => $this->entityManager->getRepository(Equipement::class)->findBy(['salle' => $salle], ['type' => 'ASC']),
            'form_salle' => $modification,
            'form_equipement' => $nouvelEquipement,
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/equipements/{id}', name: 'app_admin_referentiel_equipement', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function equipement(Equipement $equipement, Request $request): Response
    {
        $formulaire = $this->createForm(EquipementType::class, ['type' => $equipement->getType()]);

        return $this->enregistrer($formulaire, $request, fn (array $s) => $this->gestion->modifierEquipement($this->admin(), $equipement, $s['type']), 'references.flash.updated', $equipement->getSalle())
            ?? $this->render('admin/referentiels/equipement.html.twig', ['equipement' => $equipement, 'formulaire' => $formulaire], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Désactiver ou réactiver : POST, jeton CSRF propre à l'élément. Il n'existe pas d'action « supprimer ».
     */
    #[Route('/{type}/{id}/{etat}', name: 'app_admin_referentiel_etat', requirements: ['type' => 'categorie|salle|equipement', 'id' => '\d+', 'etat' => 'desactiver|reactiver'], methods: ['POST'])]
    public function etat(string $type, int $id, string $etat, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('referentiel-'.$type.'-'.$id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $classe = ['categorie' => Categorie::class, 'salle' => Salle::class, 'equipement' => Equipement::class][$type];
        $element = $this->entityManager->find($classe, $id) ?? throw $this->createNotFoundException();
        $actif = 'reactiver' === $etat;

        try {
            match (true) {
                $element instanceof Categorie => $this->gestion->changerEtatCategorie($this->admin(), $element, $actif),
                $element instanceof Salle => $this->gestion->changerEtatSalle($this->admin(), $element, $actif),
                $element instanceof Equipement => $this->gestion->changerEtatEquipement($this->admin(), $element, $actif),
            };
            $this->addFlash('success', $actif ? 'references.flash.enabled' : 'references.flash.disabled');
        } catch (RefusReferentiel $refus) {
            $this->addFlash('error', $refus->getMessage());
        }

        return $element instanceof Equipement
            ? $this->redirectToRoute('app_admin_referentiel_salle', ['id' => $element->getSalle()->getId()])
            : $this->redirectToRoute('app_admin_referentiels');
    }

    /**
     * Valide un formulaire et applique l'action. Rend NULL si le formulaire n'a pas été envoyé ou est invalide :
     * la page est alors affichée de nouveau, avec ses erreurs.
     *
     * @param callable(array<string, string>): mixed $action
     */
    private function enregistrer(FormInterface $formulaire, Request $request, callable $action, string $succes, ?Salle $retourSalle = null): ?Response
    {
        $formulaire->handleRequest($request);
        if (!$formulaire->isSubmitted() || !$formulaire->isValid()) {
            return null;
        }

        try {
            $action($formulaire->getData());
        } catch (RefusReferentiel $refus) {
            $formulaire->addError(new \Symfony\Component\Form\FormError($this->translator->trans($refus->getMessage())));

            return null;
        }
        $this->addFlash('success', $succes);

        return null !== $retourSalle
            ? $this->redirectToRoute('app_admin_referentiel_salle', ['id' => $retourSalle->getId()])
            : $this->redirectToRoute('app_admin_referentiels');
    }

    /** @return array<int, int> id de la salle => nombre d'équipements */
    private function nombreEquipementsParSalle(): array
    {
        $lignes = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(e.salle) AS salle', 'COUNT(e.id) AS nombre')
            ->from(Equipement::class, 'e')
            ->groupBy('e.salle')
            ->getQuery()
            ->getArrayResult();

        return array_combine(array_map('intval', array_column($lignes, 'salle')), array_map('intval', array_column($lignes, 'nombre'))) ?: [];
    }

    private function admin(): Utilisateur
    {
        $admin = $this->getUser();
        \assert($admin instanceof Utilisateur);

        return $admin;
    }
}
