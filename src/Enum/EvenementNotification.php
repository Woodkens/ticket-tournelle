<?php

namespace App\Enum;

/**
 * Ce qui s'est passé (colonne `evenement` de la table notification, ajoutée en S7, D-30).
 * Sans cette colonne, la cloche ne pourrait afficher que « Ticket n° … ».
 */
enum EvenementNotification: string
{
    /** Le statut du ticket a changé (US05). */
    case Statut = 'statut';
    /** Un ticket « Critique » vient d'être déclaré (US08). */
    case Critique = 'critique';
    /** Un commentaire public a été ajouté (US12). */
    case Commentaire = 'commentaire';
    /** Le ticket a été affecté à ce technicien. */
    case Affectation = 'affectation';
}
