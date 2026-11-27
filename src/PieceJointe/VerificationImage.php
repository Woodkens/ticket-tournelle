<?php

namespace App\PieceJointe;

use App\Entity\PieceJointe;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Contrôles d'un fichier envoyé, côté serveur, AVANT tout enregistrement (ENF-30, R1 §3.4, D-37).
 *
 * Chaque contrôle arrête un piège différent :
 *  1. la taille (5 Mo) ;
 *  2. l'EXTENSION du nom (.jpg, .jpeg, .png) : arrête « script.php », « logiciel.exe », « dessin.svg » ;
 *  3. le TYPE MIME lu dans le contenu par l'extension fileinfo, et non celui annoncé par le navigateur
 *     (il se falsifie) : arrête un « .php » renommé « .jpg » ;
 *  4. la SIGNATURE (magic number) : les tout premiers octets d'un JPEG (FF D8 FF) ou d'un PNG
 *     (89 50 4E 47 0D 0A 1A 0A) ;
 *  5. la cohérence entre l'extension et le contenu ;
 *  6. les dimensions, pour qu'une petite image compressée ne demande pas des centaines de Mo une fois ouverte.
 *
 * Un fichier qui passe tout cela est ensuite ré-encodé (ReencodageImage) : seul le résultat est enregistré.
 */
final class VerificationImage
{
    public const TAILLE_MAX = 5 * 1024 * 1024; // 5 242 880 octets, comme la contrainte ck_piece_taille du MPD
    /** 25 millions de pixels : largement au-dessus d'une photo de téléphone (12 Mpx), en dessous d'un piège. */
    public const PIXELS_MAX = 25_000_000;

    private const EXTENSIONS = ['jpg' => PieceJointe::TYPE_JPEG, 'jpeg' => PieceJointe::TYPE_JPEG, 'png' => PieceJointe::TYPE_PNG];
    private const SIGNATURES = [PieceJointe::TYPE_JPEG => "\xFF\xD8\xFF", PieceJointe::TYPE_PNG => "\x89PNG\r\n\x1A\n"];

    /**
     * @return string le type MIME vérifié (image/jpeg ou image/png)
     *
     * @throws RefusPieceJointe
     */
    public function verifier(UploadedFile $fichier): string
    {
        // L'extension est notée dans le journal en cas de refus (jamais le nom complet, qui peut être n'importe quoi)
        $extension = strtolower(pathinfo($fichier->getClientOriginalName(), \PATHINFO_EXTENSION));
        $extensionLisible = (string) preg_replace('/[^a-z0-9]/', '', substr($extension, 0, 10));

        if (!$fichier->isValid()) {
            // Fichier plus gros que la limite de PHP : c'est un refus pour taille
            $motif = \in_array($fichier->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) ? RefusPieceJointe::TAILLE : RefusPieceJointe::ENVOI;
            throw new RefusPieceJointe($motif, '.'.$extensionLisible);
        }

        $chemin = $fichier->getPathname();
        $taille = (int) filesize($chemin);
        $detail = sprintf('.%s, %d octets', $extensionLisible, $taille);

        // 1. Taille
        if ($taille <= 0 || $taille > self::TAILLE_MAX) {
            throw new RefusPieceJointe(RefusPieceJointe::TAILLE, $detail);
        }

        // 2. Extension du nom
        $typeAttendu = self::EXTENSIONS[$extension] ?? null;
        if (null === $typeAttendu) {
            throw new RefusPieceJointe(RefusPieceJointe::EXTENSION, $detail);
        }

        // 3. Type MIME lu dans le CONTENU (fileinfo), pas celui envoyé par le navigateur
        $typeLu = (new \finfo(\FILEINFO_MIME_TYPE))->file($chemin);
        if (!\in_array($typeLu, [PieceJointe::TYPE_JPEG, PieceJointe::TYPE_PNG], true)) {
            throw new RefusPieceJointe(RefusPieceJointe::TYPE, $detail.', '.preg_replace('#[^a-z0-9/.+-]#', '', (string) $typeLu));
        }

        // 4. Signature (magic number)
        $debut = (string) file_get_contents($chemin, false, null, 0, 8);
        if (!str_starts_with($debut, self::SIGNATURES[$typeLu])) {
            throw new RefusPieceJointe(RefusPieceJointe::SIGNATURE, $detail);
        }

        // 5. L'extension annonce bien le contenu
        if ($typeLu !== $typeAttendu) {
            throw new RefusPieceJointe(RefusPieceJointe::INCOHERENT, $detail);
        }

        // 6. Dimensions, lues dans l'en-tête de l'image sans la décoder
        $infos = @getimagesize($chemin);
        if (false === $infos || $infos['mime'] !== $typeLu) {
            throw new RefusPieceJointe(RefusPieceJointe::ILLISIBLE, $detail);
        }
        [$largeur, $hauteur] = $infos;
        if ($largeur < 1 || $hauteur < 1 || $largeur * $hauteur > self::PIXELS_MAX) {
            throw new RefusPieceJointe(RefusPieceJointe::DIMENSIONS, sprintf('%s, %dx%d px', $detail, $largeur, $hauteur));
        }

        return $typeLu;
    }
}
