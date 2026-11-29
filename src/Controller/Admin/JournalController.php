<?php

namespace App\Controller\Admin;

use App\Controller\LectureDesFiltresTrait;
use App\Entity\JournalAudit;
use App\Entity\Utilisateur;
use App\Enum\ActionAudit;
use App\Export\CsvSecurise;
use App\Repository\JournalAuditRepository;
use App\Security\JournalAuditLogger;
use App\Security\Voter\AccesAdminVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Écran « Journal d'audit » (US19, ENF-17, D-39) : LECTURE SEULE, réservé à l'administrateur avec la double
 * authentification validée. Filtres par action, acteur et période, pagination, export CSV.
 * Consulter et exporter le journal sont eux-mêmes journalisés : on sait qui a lu quoi.
 */
#[Route('/{_locale}/admin/journal', requirements: ['_locale' => 'fr|en'])]
final class JournalController extends AbstractController
{
    use LectureDesFiltresTrait;

    public function __construct(
        private readonly JournalAuditRepository $journalAudit,
        private readonly JournalAuditLogger $journal,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_admin_journal', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccesAdminVoter::ACCES_ADMIN);

        $filtres = $this->filtres($request);
        $page = $this->numeroDePage($request);
        $resultats = $this->journalAudit->rechercher($filtres['action'], $filtres['acteur'], $filtres['du_utc'], $filtres['au_utc'], $page);
        // On lit d'abord, on journalise ensuite : la page ne montre pas sa propre consultation
        $lignes = iterator_to_array($resultats);
        $total = \count($resultats);

        $this->journal->tracer(ActionAudit::JournalConsulte, $this->admin(), null, null, $this->resume($filtres, $page));

        return $this->render('admin/journal/liste.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / JournalAuditRepository::PAR_PAGE)),
            'filtres' => $filtres,
            'actions' => $this->journalAudit->actionsPresentes(),
            'parametres' => array_filter(['action' => $filtres['action'], 'acteur' => $filtres['acteur'], 'du' => $filtres['du'], 'au' => $filtres['au']]),
        ]);
    }

    #[Route('/export.csv', name: 'app_admin_journal_export', methods: ['GET'])]
    public function exporter(Request $request): Response
    {
        $this->denyAccessUnlessGranted(AccesAdminVoter::ACCES_ADMIN);

        $filtres = $this->filtres($request);
        $paris = new \DateTimeZone('Europe/Paris');
        $lignes = [['date', 'action', 'acteur', 'email', 'ip', 'cible_type', 'cible_id', 'detail']];
        foreach ($this->journalAudit->pourExport($filtres['action'], $filtres['acteur'], $filtres['du_utc'], $filtres['au_utc']) as $ligne) {
            \assert($ligne instanceof JournalAudit);
            $acteur = $ligne->getActeur();
            $lignes[] = [
                $ligne->getDateAction()?->setTimezone($paris)->format('Y-m-d H:i:s'),
                $ligne->getAction(),
                null !== $acteur ? $acteur->getPrenom().' '.$acteur->getNom() : null,
                $acteur?->getEmail(),
                $ligne->getIp(),
                $ligne->getCibleType(),
                $ligne->getCibleId(),
                // Le détail peut contenir un texte saisi (justification, libellé) : CsvSecurise neutralise les formules
                $ligne->getDetail(),
            ];
        }

        // Détail en français, accordé avec le nombre de lignes exportées (D-53)
        $detail = $this->translator->trans('audit.trace.export_lines', ['%filtres%' => $this->resume($filtres, 1), '%lignes%' => \count($lignes) - 1], 'messages', 'fr');
        $this->journal->tracer(ActionAudit::JournalExporte, $this->admin(), null, null, $detail);

        return CsvSecurise::reponse($lignes, 'journal-audit-'.(new \DateTimeImmutable('now', $paris))->format('Y-m-d').'.csv');
    }

    /**
     * Filtres lus dans l'adresse. Une action inconnue, une date invalide ou une période inversée sont ignorées.
     *
     * @return array{action: ?string, acteur: string, du: ?string, au: ?string, du_utc: ?\DateTimeImmutable, au_utc: ?\DateTimeImmutable}
     */
    private function filtres(Request $request): array
    {
        $action = $this->texte($request, 'action', 50);
        $action = null !== ActionAudit::tryFrom($action) ? $action : null;

        $paris = new \DateTimeZone('Europe/Paris');
        $utc = new \DateTimeZone('UTC');
        $lire = function (string $nom) use ($request, $paris): ?\DateTimeImmutable {
            $saisie = $this->texte($request, $nom, 30);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie, $paris);

            return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $saisie ? $date : null;
        };
        $du = $lire('du');
        $au = $lire('au');
        if (null !== $du && null !== $au && $du > $au) {
            $du = $au = null;
        }

        return [
            'action' => $action,
            'acteur' => $this->texte($request, 'acteur', 100),
            'du' => $du?->format('Y-m-d'),
            'au' => $au?->format('Y-m-d'),
            // Les dates du journal sont en UTC (D-26) : les bornes, choisies à l'heure de Paris, sont converties
            'du_utc' => $du?->setTimezone($utc),
            'au_utc' => $au?->modify('+1 day')->setTimezone($utc),
        ];
    }

    /** @param array{action: ?string, acteur: string, du: ?string, au: ?string} $filtres */
    private function resume(array $filtres, int $page): string
    {
        return sprintf('action=%s ; acteur=%s ; du=%s ; au=%s ; page=%d', $filtres['action'] ?? '*', '' !== $filtres['acteur'] ? $filtres['acteur'] : '*', $filtres['du'] ?? '*', $filtres['au'] ?? '*', $page);
    }

    private function admin(): Utilisateur
    {
        $admin = $this->getUser();
        \assert($admin instanceof Utilisateur);

        return $admin;
    }
}
