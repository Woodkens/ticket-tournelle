<?php

namespace App\Tests\I18n;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pluriels des libellés qui contiennent un nombre (format ICU de Symfony Translation, D-53).
 *
 * Défaut trouvé pendant la vidéo de démonstration : « Délai moyen de résolution (1 tickets résolus) ».
 * Chaque libellé est vérifié en français et en anglais avec 0, 1 et 2.
 * Règle française (CLDR) : 0 et 1 sont au singulier ; là où 0 peut vraiment s'afficher, un texte à part
 * (« aucun… », « no… »). Les quatre libellés d'import ne s'affichent jamais avec 0 (un fichier vide est refusé,
 * le message d'erreurs n'apparaît que s'il y a des erreurs) : pour eux, 0 donne la forme ICU par défaut.
 */
final class PlurielsTest extends KernelTestCase
{
    /** @return iterable<string, array{string, array<string, int|string>, string, string}> clé, paramètres, langue, texte attendu */
    public static function libelles(): iterable
    {
        $cas = [
            'nav.notifications' => [
                static fn (int $n): array => ['%nombre%' => $n],
                'fr' => ['Aucune notification non lue', '1 notification non lue', '2 notifications non lues'],
                'en' => ['No unread notifications', '1 unread notification', '2 unread notifications'],
            ],
            'admin.accounts.page' => [
                static fn (int $n): array => ['%page%' => 1, '%pages%' => 1, '%total%' => $n],
                'fr' => ['Page 1 sur 1 (aucun compte)', 'Page 1 sur 1 (1 compte)', 'Page 1 sur 1 (2 comptes)'],
                'en' => ['Page 1 of 1 (no accounts)', 'Page 1 of 1 (1 account)', 'Page 1 of 1 (2 accounts)'],
            ],
            'admin.flash.imported' => [
                static fn (int $n): array => ['%nombre%' => $n],
                'fr' => [
                    "0 compte créé. L'e-mail d'activation a été envoyé.",
                    "1 compte créé. L'e-mail d'activation a été envoyé.",
                    "2 comptes créés. Les e-mails d'activation ont été envoyés.",
                ],
                'en' => [
                    '0 accounts created. The activation e-mails have been sent.',
                    '1 account created. The activation e-mail has been sent.',
                    '2 accounts created. The activation e-mails have been sent.',
                ],
            ],
            'import.preview.ok' => [
                static fn (int $n): array => ['%nombre%' => $n],
                'fr' => [
                    "0 ligne vérifiée, aucune erreur. Aucun compte n'a encore été créé.",
                    "1 ligne vérifiée, aucune erreur. Aucun compte n'a encore été créé.",
                    "2 lignes vérifiées, aucune erreur. Aucun compte n'a encore été créé.",
                ],
                'en' => [
                    '0 lines checked, no error. No account has been created yet.',
                    '1 line checked, no error. No account has been created yet.',
                    '2 lines checked, no error. No account has been created yet.',
                ],
            ],
            'import.preview.errors' => [
                static fn (int $n): array => ['%erreurs%' => $n, '%nombre%' => 7],
                'fr' => [
                    "0 ligne en erreur sur 7. Aucun compte n'est créé : corrigez le fichier, puis envoyez-le de nouveau.",
                    "1 ligne en erreur sur 7. Aucun compte n'est créé : corrigez le fichier, puis envoyez-le de nouveau.",
                    "2 lignes en erreur sur 7. Aucun compte n'est créé : corrigez le fichier, puis envoyez-le de nouveau.",
                ],
                'en' => [
                    '0 lines with errors out of 7. No account is created: fix the file, then upload it again.',
                    '1 line with errors out of 7. No account is created: fix the file, then upload it again.',
                    '2 lines with errors out of 7. No account is created: fix the file, then upload it again.',
                ],
            ],
            'import.preview.confirm' => [
                static fn (int $n): array => ['%nombre%' => $n],
                'fr' => ['Créer le compte', 'Créer le compte', 'Créer les 2 comptes'],
                'en' => ['Create the 0 accounts', 'Create the account', 'Create the 2 accounts'],
            ],
            'indicators.card.resolution' => [
                static fn (int $n): array => ['%n%' => $n],
                'fr' => [
                    'Délai moyen de résolution (aucun ticket résolu)',
                    'Délai moyen de résolution (1 ticket résolu)',
                    'Délai moyen de résolution (2 tickets résolus)',
                ],
                'en' => [
                    'Average resolution time (no resolved tickets)',
                    'Average resolution time (1 resolved ticket)',
                    'Average resolution time (2 resolved tickets)',
                ],
            ],
            'audit.page' => [
                static fn (int $n): array => ['%page%' => 1, '%pages%' => 1, '%total%' => $n],
                'fr' => ['Page 1 sur 1 (aucune ligne)', 'Page 1 sur 1 (1 ligne)', 'Page 1 sur 1 (2 lignes)'],
                'en' => ['Page 1 of 1 (no lines)', 'Page 1 of 1 (1 line)', 'Page 1 of 1 (2 lines)'],
            ],
            'audit.trace.accounts_created' => [
                static fn (int $n): array => ['%nombre%' => $n],
                'fr' => ['0 compte créé', '1 compte créé', '2 comptes créés'],
                'en' => ['0 accounts created', '1 account created', '2 accounts created'],
            ],
            'audit.trace.rooms_imported' => [
                static fn (int $n): array => ['%salles%' => $n, '%equipements%' => $n],
                'fr' => ['aucune salle, aucun équipement (console)', '1 salle, 1 équipement (console)', '2 salles, 2 équipements (console)'],
                'en' => ['no rooms, no equipment (console)', '1 room, 1 piece of equipment (console)', '2 rooms, 2 pieces of equipment (console)'],
            ],
            'audit.trace.export_lines' => [
                static fn (int $n): array => ['%filtres%' => 'action : AUDIT_VIEWED', '%lignes%' => $n],
                'fr' => ['action : AUDIT_VIEWED ; aucune ligne', 'action : AUDIT_VIEWED ; 1 ligne', 'action : AUDIT_VIEWED ; 2 lignes'],
                'en' => ['action : AUDIT_VIEWED; no lines', 'action : AUDIT_VIEWED; 1 line', 'action : AUDIT_VIEWED; 2 lines'],
            ],
        ];

        foreach ($cas as $cle => $definition) {
            $parametres = $definition[0];
            foreach (['fr', 'en'] as $langue) {
                foreach ([0, 1, 2] as $n) {
                    yield "$cle ($langue, $n)" => [$cle, $parametres($n), $langue, $definition[$langue][$n]];
                }
            }
        }
    }

    /**
     * @param array<string, int|string> $parametres
     */
    #[DataProvider('libelles')]
    public function testLeNomSAccordeAvecLeNombre(string $cle, array $parametres, string $langue, string $attendu): void
    {
        $traducteur = static::getContainer()->get(TranslatorInterface::class);

        self::assertSame($attendu, $traducteur->trans($cle, $parametres, 'messages', $langue));
    }
}
