<?php

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fabrique des fichiers d'essai pour les pièces jointes : vraies images, faux fichiers, fichiers piégés.
 * Tout est créé pendant le test, dans le dossier temporaire du système, puis effacé.
 */
trait FichiersDeTestTrait
{
    /** @var list<string> */
    private array $fichiersTemporaires = [];

    protected function effacerFichiersTemporaires(): void
    {
        foreach ($this->fichiersTemporaires as $fichier) {
            if (is_file($fichier)) {
                unlink($fichier);
                rmdir(\dirname($fichier));
            }
        }
        $this->fichiersTemporaires = [];
    }

    /** Une vraie photo JPEG (dégradé de couleurs), éventuellement suivie ou précédée d'octets ajoutés. */
    protected function jpeg(int $largeur = 400, int $hauteur = 300): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        for ($x = 0; $x < $largeur; $x += 10) {
            imagefilledrectangle($image, $x, 0, $x + 9, $hauteur, imagecolorallocate($image, $x % 256, 120, 200));
        }
        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }

    protected function png(int $largeur = 200, int $hauteur = 200): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 160, 90));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * JPEG avec un bloc EXIF qui contient une fausse position GPS et un texte repère.
     * Le bloc APP1 est inséré juste après les 2 premiers octets (FF D8), comme le fait un téléphone.
     */
    protected function jpegAvecExif(string $repere): string
    {
        $jpeg = $this->jpeg();
        $exif = "Exif\0\0".'MM'."\0\x2A\0\0\0\x08".'GPSLatitude=48.8566;GPSLongitude=2.3522;'.$repere;
        $segment = "\xFF\xE1".pack('n', \strlen($exif) + 2).$exif;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }

    /** Fichier prêt à être envoyé par un formulaire de test. */
    protected function envoi(string $contenu, string $nom, string $typeAnnonce = 'image/jpeg'): UploadedFile
    {
        // Le fichier temporaire garde le nom choisi (et donc son extension), dans un dossier qui lui est propre
        $dossier = sys_get_temp_dir().'/tt-pj-'.bin2hex(random_bytes(6));
        mkdir($dossier);
        $chemin = $dossier.'/'.$nom;
        file_put_contents($chemin, $contenu);
        $this->fichiersTemporaires[] = $chemin;

        // test = true : le fichier n'a pas vraiment été envoyé par HTTP, Symfony l'accepte quand même
        return new UploadedFile($chemin, $nom, $typeAnnonce, null, true);
    }
}
