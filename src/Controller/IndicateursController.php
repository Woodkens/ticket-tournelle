<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Enum\ActionAudit;
use App\Enum\Priorite;
use App\Export\CsvSecurise;
use App\Indicateur\CalculIndicateurs;
use App\Indicateur\ChargementIndicateurs;
use App\Indicateur\Indicateurs;
use App\Repository\CategorieRepository;
use App\Security\JournalAuditLogger;
use App\Security\Voter\IndicateursVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tableau de bord Direction (US07, US21, maquette W7, H1, D-38) : lecture pour les techniciens, les
 * administrateurs et la Direction, export CSV pour la Direction seulement (CdC §2.1).
 */
#[Route('/{_locale}/indicateurs', requirements: ['_locale' => 'fr|en'])]
final class IndicateursController extends AbstractController
{
    use LectureDesFiltresTrait;

    /** Une période d'un an au plus : au-delà, le calcul deviendrait long et le tableau illisible. */
    private const JOURS_MAX = 366;
    private const JOURS_PAR_DEFAUT = 30;

    public function __construct(
        private readonly ChargementIndicateurs $chargement,
        private readonly CalculIndicateurs $calcul,
        private readonly CategorieRepository $categories,
    ) {
    }

    #[Route('', name: 'app_indicateurs', methods: ['GET'])]
    public function tableau(Request $request): Response
    {
        $this->denyAccessUnlessGranted(IndicateursVoter::VOIR);

        [$du, $au, $periodeCorrigee] = $this->periode($request);
        if ($periodeCorrigee) {
            $this->addFlash('warning', 'indicators.period_invalid');
        }

        $indicateurs = $this->calculer($du, $au);

        return $this->render('indicateurs/tableau.html.twig', [
            'indicateurs' => $indicateurs,
            'du' => $du,
            'au' => $au,
            'categories' => $this->libellesDesCategories($request->getLocale()),
            // La plus longue barre de « Volumes par catégorie » fait toute la largeur
            'max_categorie' => max([1, ...array_values($indicateurs->parCategorie)]),
        ]);
    }

    /** Export CSV de la période affichée (US21). Le fichier ne contient que des nombres, jamais de nom ni de texte de ticket. */
    #[Route('/export.csv', name: 'app_indicateurs_export', methods: ['GET'])]
    public function exporter(Request $request, TranslatorInterface $translator, JournalAuditLogger $journal): Response
    {
        $this->denyAccessUnlessGranted(IndicateursVoter::EXPORTER);

        [$du, $au] = $this->periode($request);
        $i = $this->calculer($du, $au);
        $t = static fn (string $cle): string => $translator->trans($cle);
        $categories = $this->libellesDesCategories($request->getLocale());

        $lignes = [
            [$t('indicators.title'), $du->format('d/m/Y'), $au->format('d/m/Y')],
            [],
            [$t('indicators.card.declared'), $i->declares],
            [$t('indicators.card.resolution_hours'), $i->delaiMoyenHeures],
            [$t('indicators.card.on_time').' (%)', $i->tauxDansLesDelais()],
            [$t('indicators.card.recurrence').' (%)', $i->tauxDeRecurrence()],
            [],
            [$t('indicators.by_category'), $t('indicators.col.tickets')],
        ];
        foreach ($i->parCategorie as $id => $nombre) {
            $lignes[] = [$categories[$id] ?? (string) $id, $nombre];
        }
        $lignes[] = [];
        $lignes[] = [$t('ticket.col.priority'), $t('indicators.col.target'), $t('indicators.col.tickets'), $t('indicators.col.measured'), $t('indicators.col.on_time').' (%)'];
        foreach (Priorite::cases() as $priorite) {
            $ligne = $i->parPriorite[$priorite->value];
            $lignes[] = [$t('ticket.priority.'.$priorite->value), $t('ticket.target.'.$priorite->delaiCible()), $ligne['tickets'], $ligne['mesures'], $ligne['taux']];
        }
        $lignes[] = [];
        $lignes[] = [$t('indicators.by_month'), $t('indicators.col.tickets')];
        foreach ($i->parMois as $mois => $nombre) {
            $lignes[] = [$mois, $nombre];
        }

        $compte = $this->getUser();
        $journal->tracer(ActionAudit::IndicateursExportes, $compte instanceof Utilisateur ? $compte : null, null, null, sprintf('%s > %s', $du->format('Y-m-d'), $au->format('Y-m-d')));

        return CsvSecurise::reponse($lignes, sprintf('indicateurs-%s-%s.csv', $du->format('Y-m-d'), $au->format('Y-m-d')));
    }

    /**
     * Période choisie, lue dans l'adresse (?du=2026-09-01&au=2026-11-30). Une période invalide, inversée, dans le
     * futur ou trop longue est remplacée par les 30 derniers jours.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: bool} premier jour, dernier jour (heure de Paris), corrigée ?
     */
    private function periode(Request $request): array
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $aujourdhui = new \DateTimeImmutable('today', $paris);
        $parDefaut = [$aujourdhui->modify(sprintf('-%d days', self::JOURS_PAR_DEFAUT - 1)), $aujourdhui];

        // On lit plus que les 10 caractères d'une date : une saisie plus longue doit être REJETÉE, pas tronquée
        $saisieDu = $this->texte($request, 'du', 30);
        $saisieAu = $this->texte($request, 'au', 30);
        if ('' === $saisieDu && '' === $saisieAu) {
            return [...$parDefaut, false];
        }

        $du = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisieDu, $paris);
        $au = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisieAu, $paris);
        $valide = $du instanceof \DateTimeImmutable && $au instanceof \DateTimeImmutable
            && $du->format('Y-m-d') === $saisieDu && $au->format('Y-m-d') === $saisieAu
            && $du <= $au && $au <= $aujourdhui && $du->diff($au)->days < self::JOURS_MAX;

        return $valide ? [$du, $au, false] : [...$parDefaut, true];
    }

    private function calculer(\DateTimeImmutable $du, \DateTimeImmutable $au): Indicateurs
    {
        // Du premier jour à 0 h au lendemain du dernier jour à 0 h, heure de Paris, converti en UTC (D-26)
        $utc = new \DateTimeZone('UTC');
        $debut = $du->setTimezone($utc);
        $finExclue = $au->modify('+1 day')->setTimezone($utc);

        return $this->calcul->calculer($this->chargement->charger($debut, $finExclue), $debut, $finExclue, new \DateTimeImmutable());
    }

    /** @return array<int, string> id => libellé dans la langue de la page (C2) */
    private function libellesDesCategories(string $locale): array
    {
        $libelles = [];
        foreach ($this->categories->findAll() as $categorie) {
            $libelles[(int) $categorie->getId()] = $categorie->getLibelle($locale);
        }

        return $libelles;
    }
}
