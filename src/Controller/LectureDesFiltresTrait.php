<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;

/**
 * Lecture prudente des filtres passés dans l'adresse (?page=2&categorie=3).
 *
 * N'importe qui peut écrire n'importe quoi dans une adresse. Une valeur qui n'est pas un nombre entier
 * positif est simplement IGNORÉE (comme si le filtre était absent) : pas d'erreur, et surtout rien qui
 * soit recopié dans une requête SQL.
 */
trait LectureDesFiltresTrait
{
    /** Le nombre entier positif passé dans l'adresse, ou NULL s'il est absent ou invalide. */
    private function entierPositif(Request $request, string $nom): ?int
    {
        $valeur = $request->query->all()[$nom] ?? null;

        // ctype_digit : uniquement des chiffres (ni signe, ni espace, ni texte) ; 9 chiffres au plus
        return \is_string($valeur) && ctype_digit($valeur) && \strlen($valeur) <= 9 && (int) $valeur > 0
            ? (int) $valeur
            : null;
    }

    private function numeroDePage(Request $request): int
    {
        return $this->entierPositif($request, 'page') ?? 1;
    }

    /** Un texte court passé dans l'adresse ; une valeur qui n'est pas un texte simple est ignorée. */
    private function texte(Request $request, string $nom, int $longueurMax = 100): string
    {
        $valeur = $request->query->all()[$nom] ?? '';

        return \is_string($valeur) ? mb_substr(trim($valeur), 0, $longueurMax) : '';
    }
}
