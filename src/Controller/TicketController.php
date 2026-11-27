<?php

namespace App\Controller;

use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\Form\Ticket\AffectationType;
use App\Form\Ticket\ChangementStatutType;
use App\Form\Ticket\CommentaireType;
use App\Form\Ticket\JustificationType;
use App\PieceJointe\GestionPiecesJointes;
use App\PieceJointe\RefusPieceJointe;
use App\Repository\PieceJointeRepository;
use App\Entity\PieceJointe;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use App\Form\Ticket\PrioriteType;
use App\Form\Ticket\TicketType;
use App\Repository\CategorieRepository;
use App\Repository\CommentaireRepository;
use App\Repository\TicketRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\TicketVoter;
use App\Ticket\ActionTicketRefusee;
use App\Ticket\GestionTickets;
use App\Ticket\ReglesTickets;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Les tickets : déclaration, listes, détail et toutes les actions du cycle de vie (CdC §3.1).
 *
 * RÈGLE DE CE CONTRÔLEUR (R1 §3.2, protection IDOR) : chaque méthode qui reçoit un numéro de ticket
 * commence par demander au TicketVoter si CE compte a le droit de faire CETTE action sur CE ticket.
 * Si la réponse est non, Symfony renvoie une erreur 403 et le refus est écrit dans le journal d'audit.
 * Les boutons cachés dans les pages ne sont qu'un confort : la vraie barrière est ici.
 */
#[Route('/{_locale}/tickets', requirements: ['_locale' => 'fr|en'])]
final class TicketController extends AbstractController
{
    use LectureDesFiltresTrait;

    /** Filtres de « Mes tickets » (maquette W3). */
    private const FILTRES = ['tous', 'en_cours', 'a_confirmer', 'clotures'];

    public function __construct(
        private readonly GestionTickets $tickets,
        private readonly ReglesTickets $regles,
        private readonly TicketRepository $depot,
        private readonly CommentaireRepository $commentaires,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly GestionPiecesJointes $piecesJointes,
        private readonly PieceJointeRepository $depotPieces,
    ) {
    }

    // ------------------------------------------------------------------ Listes

    /** « Mes tickets » (US02) : la requête ne lit que les tickets déclarés par le compte connecté. */
    #[Route('', name: 'app_tickets_mes', methods: ['GET'])]
    public function mesTickets(Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::DECLARER);

        $filtre = $this->texte($request, 'filtre');
        $filtre = \in_array($filtre, self::FILTRES, true) ? $filtre : 'tous';
        $statuts = match ($filtre) {
            'en_cours' => StatutTicket::ouverts(),
            'a_confirmer' => [StatutTicket::Resolu],
            'clotures' => [StatutTicket::Cloture, StatutTicket::Rejete, StatutTicket::Annule],
            default => [],
        };
        $page = $this->numeroDePage($request);

        $resultats = $this->depot->declaresPar($this->compte(), $statuts, $page);
        $tickets = iterator_to_array($resultats);

        return $this->render('tickets/mes_tickets.html.twig', [
            'tickets' => $tickets,
            'filtre' => $filtre,
            'filtres' => self::FILTRES,
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($resultats) / TicketRepository::PAR_PAGE)),
            'mises_a_jour' => $this->depot->dernieresMisesAJour(array_map(static fn (Ticket $t): int => (int) $t->getId(), $tickets)),
        ]);
    }

    /** Tableau de bord des techniciens (US04, maquette W5) : tous les tickets, triés par priorité puis ancienneté. */
    #[Route('/file', name: 'app_tickets_file', methods: ['GET'])]
    public function fileDesTickets(Request $request, CategorieRepository $categories): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::FILE);

        // Filtres lus dans l'adresse : toute valeur inconnue est ignorée, jamais recopiée dans une requête
        $recherche = $this->texte($request, 'q');
        $statut = StatutTicket::tryFrom($this->texte($request, 'statut'));
        $priorite = Priorite::tryFrom($this->texte($request, 'priorite'));
        $categorie = $this->entierPositif($request, 'categorie');
        $page = $this->numeroDePage($request);

        $resultats = $this->depot->file(null !== $statut ? [$statut] : StatutTicket::ouverts(), $categorie, $priorite, $recherche, $page);

        return $this->render('tickets/file.html.twig', [
            'tickets' => iterator_to_array($resultats),
            'total' => \count($resultats),
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($resultats) / TicketRepository::PAR_PAGE)),
            'filtres' => ['q' => $recherche, 'statut' => $statut?->value ?? '', 'priorite' => $priorite?->value ?? '', 'categorie' => $categorie ?? ''],
            'statuts' => StatutTicket::cases(),
            'priorites' => Priorite::cases(),
            'categories' => $categories->actives(),
            'compteurs' => $this->depot->compteurs(),
            'critique' => $this->depot->critiqueNonAssigne(),
        ]);
    }

    // ------------------------------------------------------------------ Déclaration

    #[Route('/declarer', name: 'app_ticket_declarer', methods: ['GET', 'POST'])]
    public function declarer(Request $request): Response
    {
        // Le compte administrateur ne déclare pas de ticket (CdC §2.1, C5)
        $this->denyAccessUnlessGranted(TicketVoter::DECLARER);

        $formulaire = $this->createForm(TicketType::class, null, ['locale' => $request->getLocale()]);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $saisie = $formulaire->getData();

            // Photo facultative : contrôlée AVANT de créer le ticket ; un refus est journalisé et affiché
            $photo = $this->photoEnvoyee($request);
            if (null !== $photo) {
                try {
                    $this->piecesJointes->controler($photo, $this->compte());
                } catch (RefusPieceJointe $refus) {
                    return $this->render('tickets/declarer.html.twig', [
                        'formulaire' => $formulaire,
                        'erreur_photo' => $refus->getMessage(),
                    ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
                }
            }

            // La priorité n'est pas dans le formulaire : le service la calcule avec la matrice du CdC §4.2
            $ticket = $this->tickets->declarer(
                $this->compte(),
                $saisie['titre'],
                $saisie['description'],
                $saisie['salle'],
                $saisie['categorie'],
                $saisie['impact'],
                $saisie['urgence'],
                $saisie['equipement'],
            );

            $this->addFlash('success', ['cle' => 'ticket.flash.created', 'params' => ['%numero%' => (string) $ticket->getId()]]);

            if (null !== $photo) {
                try {
                    $this->piecesJointes->ajouter($ticket, $this->compte(), $photo);
                } catch (RefusPieceJointe $refus) {
                    // Rare : l'image passait les contrôles mais ne se ré-encode pas. Le ticket existe quand même.
                    $this->addFlash('warning', $refus->getMessage());
                }
            }

            return $this->redirectToRoute('app_ticket_voir', ['id' => $ticket->getId()]);
        }

        return $this->render('tickets/declarer.html.twig', ['formulaire' => $formulaire, 'erreur_photo' => null]);
    }

    // ------------------------------------------------------------------ Détail

    #[Route('/{id}', name: 'app_ticket_voir', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(Ticket $ticket): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::VOIR, $ticket);

        return $this->page($ticket, $this->formulaires($ticket));
    }

    // ------------------------------------------------------------------ Actions (toutes en POST, avec jeton CSRF)

    /** Ajouter une photo à un ticket (US11). Même droit qu'un commentaire public. */
    #[Route('/{id}/joindre', name: 'app_ticket_joindre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function joindre(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::JOINDRE, $ticket);

        return $this->enUnClic($ticket, $request, 'attachment.flash.added', function () use ($ticket, $request): void {
            try {
                // Le fichier est confié tel quel au service : même trop gros, il est contrôlé et son refus journalisé
                $this->piecesJointes->ajouter($ticket, $this->compte(), $this->photoEnvoyee($request) ?? throw new RefusPieceJointe(RefusPieceJointe::ENVOI));
            } catch (RefusPieceJointe $refus) {
                throw new ActionTicketRefusee($refus->getMessage());
            }
        });
    }

    /**
     * Afficher une photo. Jamais de lien direct vers le fichier : on passe toujours par ici, et le droit de
     * VOIR le ticket est vérifié (IDOR). La photo doit en plus appartenir à CE ticket.
     */
    #[Route('/{id}/pieces/{piece}', name: 'app_ticket_piece', requirements: ['id' => '\d+', 'piece' => '\d+'], methods: ['GET'])]
    public function piece(Ticket $ticket, #[MapEntity(id: 'piece')] PieceJointe $piece): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::VOIR, $ticket);
        if ($piece->getTicket()->getId() !== $ticket->getId()) {
            throw $this->createNotFoundException();
        }

        $reponse = new BinaryFileResponse($this->piecesJointes->cheminDe($piece), Response::HTTP_OK, [
            'Content-Type' => $piece->getTypeMime(),
            // Le navigateur n'a pas le droit de « deviner » un autre type, et le fichier ne peut rien exécuter
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
        $reponse->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            sprintf('ticket-%d-%d.%s', $ticket->getId(), $piece->getId(), 'image/png' === $piece->getTypeMime() ? 'png' : 'jpg'),
        );

        return $reponse;
    }

    #[Route('/{id}/commenter', name: 'app_ticket_commenter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function commenter(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::COMMENTER, $ticket);

        return $this->traiter($ticket, $request, 'commentaire', function (FormInterface $formulaire) use ($ticket): string {
            // Case « interne » : absente du formulaire d'un déclarant, et le droit est revérifié ici
            $interne = $formulaire->has('interne') && true === $formulaire->get('interne')->getData();
            if ($interne) {
                $this->denyAccessUnlessGranted(TicketVoter::COMMENTER_EN_INTERNE, $ticket);
            }
            $this->tickets->commenter($ticket, $this->compte(), (string) $formulaire->get('contenu')->getData(), $interne);

            return 'ticket.flash.commented';
        });
    }

    /** « Prendre » : un clic, sans justification (US15). */
    #[Route('/{id}/prendre', name: 'app_ticket_prendre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function prendre(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::PRENDRE, $ticket);

        return $this->enUnClic($ticket, $request, 'ticket.flash.taken', fn () => $this->tickets->prendre($ticket, $this->compte()));
    }

    #[Route('/{id}/reprendre', name: 'app_ticket_reprendre', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reprendre(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::REPRENDRE, $ticket);

        return $this->traiter($ticket, $request, 'reprendre', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->reprendre($ticket, $this->compte(), (string) $formulaire->get('justification')->getData());

            return 'ticket.flash.taken';
        });
    }

    #[Route('/{id}/affecter', name: 'app_ticket_affecter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function affecter(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::AFFECTER, $ticket);

        return $this->traiter($ticket, $request, 'affecter', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->affecter(
                $ticket,
                $this->compte(),
                $formulaire->get('technicien')->getData(),
                (string) $formulaire->get('justification')->getData(),
            );

            return 'ticket.flash.assigned';
        });
    }

    #[Route('/{id}/statut', name: 'app_ticket_statut', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changerStatut(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::CHANGER_STATUT, $ticket);

        return $this->traiter($ticket, $request, 'statut', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->changerStatut(
                $ticket,
                $this->compte(),
                $formulaire->get('statut')->getData(),
                (string) $formulaire->get('justification')->getData(),
            );

            return 'ticket.flash.status_changed';
        });
    }

    #[Route('/{id}/priorite', name: 'app_ticket_priorite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changerPriorite(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::CHANGER_PRIORITE, $ticket);

        return $this->traiter($ticket, $request, 'priorite', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->changerPriorite(
                $ticket,
                $this->compte(),
                $formulaire->get('priorite')->getData(),
                (string) $formulaire->get('justification')->getData(),
            );

            return 'ticket.flash.priority_changed';
        });
    }

    #[Route('/{id}/annuler', name: 'app_ticket_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::ANNULER, $ticket);

        return $this->traiter($ticket, $request, 'annuler', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->annuler($ticket, $this->compte(), (string) $formulaire->get('justification')->getData());

            return 'ticket.flash.cancelled';
        });
    }

    /** Le déclarant confirme la résolution : un clic, le ticket est clôturé (US13). */
    #[Route('/{id}/confirmer', name: 'app_ticket_confirmer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function confirmer(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::CONFIRMER, $ticket);

        return $this->enUnClic($ticket, $request, 'ticket.flash.confirmed', fn () => $this->tickets->confirmer($ticket, $this->compte()));
    }

    #[Route('/{id}/rouvrir', name: 'app_ticket_rouvrir', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rouvrir(Ticket $ticket, Request $request): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::ROUVRIR, $ticket);

        return $this->traiter($ticket, $request, 'rouvrir', function (FormInterface $formulaire) use ($ticket): string {
            $this->tickets->rouvrir($ticket, $this->compte(), (string) $formulaire->get('justification')->getData());

            return 'ticket.flash.reopened';
        });
    }

    // ------------------------------------------------------------------ Outils communs

    /**
     * Les formulaires de la page de détail : seuls ceux que le compte a le droit d'utiliser sont créés.
     *
     * @return array<string, FormInterface>
     */
    private function formulaires(Ticket $ticket): array
    {
        $fabrique = $this->container->get('form.factory');
        $adresse = fn (string $route): string => $this->generateUrl($route, ['id' => $ticket->getId()]);
        $formulaires = [];

        if ($this->isGranted(TicketVoter::COMMENTER, $ticket)) {
            $formulaires['commentaire'] = $fabrique->createNamed('commentaire', CommentaireType::class, null, [
                'action' => $adresse('app_ticket_commenter'),
                'interne_permis' => $this->isGranted(TicketVoter::COMMENTER_EN_INTERNE, $ticket),
            ]);
        }
        if ($this->isGranted(TicketVoter::CHANGER_STATUT, $ticket)) {
            $formulaires['statut'] = $fabrique->createNamed('statut', ChangementStatutType::class, null, [
                'action' => $adresse('app_ticket_statut'),
                'statuts' => $this->regles->statutsPossibles($this->compte(), $ticket),
            ]);
        }
        if ($this->isGranted(TicketVoter::REPRENDRE, $ticket)) {
            $formulaires['reprendre'] = $fabrique->createNamed('reprendre', JustificationType::class, null, ['action' => $adresse('app_ticket_reprendre')]);
        }
        if ($this->isGranted(TicketVoter::AFFECTER, $ticket)) {
            $formulaires['affecter'] = $fabrique->createNamed('affecter', AffectationType::class, null, [
                'action' => $adresse('app_ticket_affecter'),
                'techniciens' => $this->utilisateurs->techniciensActifs(),
            ]);
        }
        if ($this->isGranted(TicketVoter::CHANGER_PRIORITE, $ticket)) {
            $formulaires['priorite'] = $fabrique->createNamed('priorite', PrioriteType::class, ['priorite' => $ticket->getPriorite()], ['action' => $adresse('app_ticket_priorite')]);
        }
        if ($this->isGranted(TicketVoter::ANNULER, $ticket)) {
            $formulaires['annuler'] = $fabrique->createNamed('annuler', JustificationType::class, null, ['action' => $adresse('app_ticket_annuler')]);
        }
        if ($this->isGranted(TicketVoter::ROUVRIR, $ticket)) {
            $formulaires['rouvrir'] = $fabrique->createNamed('rouvrir', JustificationType::class, null, [
                'action' => $adresse('app_ticket_rouvrir'),
                'libelle' => 'ticket.field.reopen_reason',
            ]);
        }

        return $formulaires;
    }

    /**
     * Déroulé commun d'une action avec formulaire : valider la saisie, agir, puis revenir au détail.
     * Si la saisie est invalide (justification vide, par exemple), la page est réaffichée avec l'erreur.
     *
     * @param callable(FormInterface): string $agir renvoie la clé du message de succès
     */
    private function traiter(Ticket $ticket, Request $request, string $nom, callable $agir): Response
    {
        $formulaires = $this->formulaires($ticket);
        $formulaire = $formulaires[$nom] ?? throw $this->createAccessDeniedException();
        $formulaire->handleRequest($request);

        if (!$formulaire->isSubmitted() || !$formulaire->isValid()) {
            return $this->page($ticket, $formulaires, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $this->addFlash('success', $agir($formulaire));
        } catch (ActionTicketRefusee $refus) {
            // Le ticket a changé pendant que la page était ouverte : rien n'a été écrit
            $this->addFlash('error', $refus->getMessage());
        }

        return $this->redirectToRoute('app_ticket_voir', ['id' => $ticket->getId()]);
    }

    /** Action en un clic : un bouton, un jeton CSRF propre au ticket, pas de saisie. */
    private function enUnClic(Ticket $ticket, Request $request, string $messageDeSucces, callable $agir): Response
    {
        if (!$this->isCsrfTokenValid('ticket-'.$ticket->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $agir();
            $this->addFlash('success', $messageDeSucces);
        } catch (ActionTicketRefusee $refus) {
            $this->addFlash('error', $refus->getMessage());
        }

        return $this->redirectToRoute('app_ticket_voir', ['id' => $ticket->getId()]);
    }

    /** @param array<string, FormInterface> $formulaires */
    private function page(Ticket $ticket, array $formulaires, int $codeHttp = Response::HTTP_OK): Response
    {
        return $this->render('tickets/detail.html.twig', [
            'ticket' => $ticket,
            'historique' => $this->depot->historique($ticket),
            // Les commentaires internes ne sont lus en base que si le lecteur y a droit (US17)
            'commentaires' => $this->commentaires->pourTicket($ticket, $this->regles->peutLireLesCommentairesInternes($this->compte())),
            'pieces' => $this->depotPieces->pourTicket($ticket),
            'max_pieces' => GestionPiecesJointes::MAX_PAR_TICKET,
            'peut_joindre' => $this->isGranted(TicketVoter::JOINDRE, $ticket) && $this->depotPieces->compterPourTicket($ticket) < GestionPiecesJointes::MAX_PAR_TICKET,
            'formulaires' => array_map(static fn (FormInterface $formulaire) => $formulaire->createView(), $formulaires),
        ], new Response(status: $codeHttp));
    }

    /** Le fichier du champ « photo », s'il y en a un (même en erreur : c'est le service qui juge). */
    private function photoEnvoyee(Request $request): ?UploadedFile
    {
        $fichier = $request->files->get('photo');

        return $fichier instanceof UploadedFile ? $fichier : null;
    }

    private function compte(): Utilisateur
    {
        $compte = $this->getUser();
        if (!$compte instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $compte;
    }
}
