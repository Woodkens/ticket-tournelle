<?php

namespace App\PieceJointe;

use App\Entity\PieceJointe;

/**
 * Ré-encodage d'une image vérifiée (D-37) : l'image est DÉCODÉE en pixels par GD, puis réécrite.
 *
 * Seuls les pixels sont gardés. Tout le reste disparaît :
 *  - les métadonnées EXIF : marque du téléphone, date, et surtout la POSITION GPS de la photo ;
 *  - un éventuel code caché dans le fichier (fichier « polyglotte », à la fois image valide et script) :
 *    il ne fait pas partie des pixels, il n'est donc pas réécrit.
 *
 * Au passage, l'image est tournée selon son orientation EXIF (sinon une photo de téléphone arriverait couchée)
 * et réduite à 2 560 pixels au plus sur son grand côté : assez pour voir une panne, et des fichiers légers.
 */
final class ReencodageImage
{
    public const COTE_MAX = 2560;
    private const QUALITE_JPEG = 85;
    private const COMPRESSION_PNG = 6;

    /**
     * @return string le contenu de la nouvelle image
     *
     * @throws RefusPieceJointe si l'image ne se décode pas
     */
    public function reencoder(string $chemin, string $type): string
    {
        $image = match ($type) {
            PieceJointe::TYPE_JPEG => @imagecreatefromjpeg($chemin),
            PieceJointe::TYPE_PNG => @imagecreatefrompng($chemin),
            default => false,
        };
        if (!$image instanceof \GdImage) {
            throw new RefusPieceJointe(RefusPieceJointe::ILLISIBLE);
        }

        if (PieceJointe::TYPE_JPEG === $type) {
            $image = $this->redresser($image, $chemin);
        }
        $image = $this->reduire($image, $type);

        ob_start();
        $ok = PieceJointe::TYPE_JPEG === $type
            ? imagejpeg($image, null, self::QUALITE_JPEG)
            : imagepng($image, null, self::COMPRESSION_PNG);
        $contenu = (string) ob_get_clean();

        if (!$ok || '' === $contenu) {
            throw new RefusPieceJointe(RefusPieceJointe::ILLISIBLE);
        }

        return $contenu;
    }

    /** Orientation EXIF (valeurs 3, 6, 8 : photo prise tête en bas ou téléphone tourné). */
    private function redresser(\GdImage $image, string $chemin): \GdImage
    {
        $exif = \function_exists('exif_read_data') ? @exif_read_data($chemin) : false;
        $angle = match ((int) (\is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if (0 === $angle) {
            return $image;
        }

        $tournee = imagerotate($image, $angle, 0);

        return $tournee instanceof \GdImage ? $tournee : $image;
    }

    private function reduire(\GdImage $image, string $type): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $grandCote = max($largeur, $hauteur);

        if ($grandCote <= self::COTE_MAX) {
            if (PieceJointe::TYPE_PNG === $type) {
                imagesavealpha($image, true); // garder la transparence d'une capture d'écran
            }

            return $image;
        }

        $ratio = self::COTE_MAX / $grandCote;
        $reduite = imagecreatetruecolor(max(1, (int) round($largeur * $ratio)), max(1, (int) round($hauteur * $ratio)));
        if (PieceJointe::TYPE_PNG === $type) {
            imagealphablending($reduite, false);
            imagesavealpha($reduite, true);
        }
        imagecopyresampled($reduite, $image, 0, 0, 0, 0, imagesx($reduite), imagesy($reduite), $largeur, $hauteur);

        return $reduite;
    }
}
