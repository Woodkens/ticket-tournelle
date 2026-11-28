<?php

namespace App\Twig;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Adresse publique d'un fichier de assets/, pour les balises <link> des feuilles de style (D-50).
 *
 * `ressource('styles/app.css')` rend « /assets/styles/app-<empreinte>.css » : AssetMapper ajoute au nom l'empreinte
 * du contenu, donc le navigateur recharge le fichier dès qu'il change. En production, l'adresse vient du manifeste
 * écrit par asset-map:compile. On passe directement par AssetMapper, déjà installé, plutôt que d'ajouter le paquet
 * symfony/asset pour sa seule fonction asset().
 */
final class RessourcesExtension extends AbstractExtension
{
    public function __construct(private readonly AssetMapperInterface $assetMapper)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('ressource', $this->adressePublique(...))];
    }

    /** Un fichier absent est une erreur d'installation : on le signale tout de suite plutôt que d'afficher une page sans style. */
    public function adressePublique(string $cheminLogique): string
    {
        return $this->assetMapper->getPublicPath($cheminLogique)
            ?? throw new \LogicException(sprintf('Fichier introuvable dans assets/ : %s (importmap:install oublié ?)', $cheminLogique));
    }
}
