<?php

namespace App\Command;

use App\Entity\Equipement;
use App\Entity\Salle;
use App\Enum\ActionAudit;
use App\Repository\SalleRepository;
use App\Security\JournalAuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Charge les salles (et, si on veut, leurs équipements) à partir d'un fichier CSV (H10, D-31).
 * Solution minimale de la S7 : l'écran d'administration « Catégories et salles » (US18) arrive en S8.
 *
 * Colonnes : batiment ; salle ; equipement (facultatif). Une ligne par salle, ou par équipement d'une salle.
 * La commande peut être relancée : ce qui existe déjà est laissé tel quel, rien n'est jamais supprimé.
 * Si une ligne est invalide, RIEN n'est écrit.
 */
#[AsCommand(
    name: 'app:import-salles',
    description: 'Importe les salles et leurs équipements depuis un fichier CSV (batiment;salle;equipement).',
)]
final class ImportSallesCommand extends Command
{
    private const LIGNES_MAX = 2000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SalleRepository $salles,
        private readonly JournalAuditLogger $journal,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('fichier', InputArgument::REQUIRED, 'Chemin du fichier CSV (exemple : docs/exemples/import-salles-exemple.csv)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $chemin = (string) $input->getArgument('fichier');

        if (!is_file($chemin) || !is_readable($chemin)) {
            $io->error('Fichier introuvable ou illisible.');

            return Command::FAILURE;
        }

        [$lignes, $erreurs] = $this->lire($chemin);
        if ([] !== $erreurs) {
            $io->error(['Fichier refusé, rien n\'a été écrit :', ...$erreurs]);

            return Command::FAILURE;
        }

        // Tout ou rien : les salles et les équipements sont créés dans une seule transaction
        [$sallesCreees, $equipementsCrees] = $this->entityManager->wrapInTransaction(function () use ($lignes): array {
            $sallesCreees = 0;
            $equipementsCrees = 0;
            $connues = [];

            foreach ($lignes as [$batiment, $nom, $type]) {
                $cle = mb_strtolower($batiment.'|'.$nom);
                $salle = $connues[$cle] ?? $this->salles->trouver($batiment, $nom);
                if (null === $salle) {
                    $salle = new Salle($batiment, $nom);
                    $this->entityManager->persist($salle);
                    $this->entityManager->flush();
                    ++$sallesCreees;
                }
                $connues[$cle] = $salle;

                if ('' !== $type && null === $this->salles->trouverEquipement($salle, $type)) {
                    $this->entityManager->persist(new Equipement($salle, $type));
                    $this->entityManager->flush();
                    ++$equipementsCrees;
                }
            }

            return [$sallesCreees, $equipementsCrees];
        });

        $this->journal->tracer(
            ActionAudit::SallesImportees,
            null,
            null,
            null,
            // Détail en français, accordé avec chaque nombre : « 1 salle, aucun équipement (console) » (D-53)
            $this->translator->trans('audit.trace.rooms_imported', ['%salles%' => $sallesCreees, '%equipements%' => $equipementsCrees], 'messages', 'fr'),
        );

        $io->success(sprintf('%d salle(s) et %d équipement(s) ajoutés. Les lignes déjà présentes n\'ont pas été modifiées.', $sallesCreees, $equipementsCrees));

        return Command::SUCCESS;
    }

    /**
     * @return array{0: list<array{0: string, 1: string, 2: string}>, 1: list<string>} lignes lues et erreurs trouvées
     */
    private function lire(string $chemin): array
    {
        $contenu = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($chemin));
        // Fichier enregistré par Excel : souvent en Windows-1252 plutôt qu'en UTF-8
        if (!mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $flux = fopen('php://memory', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);

        $premiereLigne = (string) fgets($flux);
        $separateur = substr_count($premiereLigne, ';') >= substr_count($premiereLigne, ',') ? ';' : ',';
        rewind($flux);

        // Titres de colonnes en minuscules et sans accents : « Bâtiment » et « Équipement » sont acceptés
        $entete = array_map(
            static fn (?string $titre): string => strtr(mb_strtolower(trim((string) $titre)), ['â' => 'a', 'é' => 'e']),
            fgetcsv($flux, null, $separateur, '"', '') ?: [],
        );
        $positions = array_flip($entete);
        if (!isset($positions['batiment'], $positions['salle'])) {
            fclose($flux);

            return [[], ['La première ligne doit contenir les colonnes « batiment » et « salle » (« equipement » est facultative).']];
        }

        $lignes = [];
        $erreurs = [];
        $numero = 1;
        while (false !== ($champs = fgetcsv($flux, null, $separateur, '"', ''))) {
            ++$numero;
            if ([null] === $champs || '' === trim(implode('', $champs))) {
                continue;
            }
            if (\count($lignes) >= self::LIGNES_MAX) {
                $erreurs[] = sprintf('Plus de %d lignes.', self::LIGNES_MAX);
                break;
            }

            $batiment = trim((string) ($champs[$positions['batiment']] ?? ''));
            $nom = trim((string) ($champs[$positions['salle']] ?? ''));
            $type = isset($positions['equipement']) ? trim((string) ($champs[$positions['equipement']] ?? '')) : '';

            // Longueurs maximales = celles des colonnes du MPD
            if ('' === $batiment || mb_strlen($batiment) > 50) {
                $erreurs[] = sprintf('Ligne %d : bâtiment manquant ou trop long (50 caractères au maximum).', $numero);
            }
            if ('' === $nom || mb_strlen($nom) > 50) {
                $erreurs[] = sprintf('Ligne %d : salle manquante ou trop longue (50 caractères au maximum).', $numero);
            }
            if (mb_strlen($type) > 80) {
                $erreurs[] = sprintf('Ligne %d : équipement trop long (80 caractères au maximum).', $numero);
            }

            $lignes[] = [$batiment, $nom, $type];
        }
        fclose($flux);

        if ([] === $lignes && [] === $erreurs) {
            $erreurs[] = 'Le fichier ne contient aucune ligne de données.';
        }

        return [$lignes, $erreurs];
    }
}
