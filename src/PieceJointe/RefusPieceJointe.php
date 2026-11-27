<?php

namespace App\PieceJointe;

/**
 * Fichier refusé (ENF-30). Le motif est un code court, traduit à l'écran (attachment.error.<code>)
 * et noté tel quel dans le journal d'audit (UPLOAD_REJECTED).
 */
final class RefusPieceJointe extends \DomainException
{
    public const ENVOI = 'upload';            // envoi interrompu, fichier absent
    public const TAILLE = 'size';             // plus de 5 Mo (avant ou après ré-encodage)
    public const EXTENSION = 'extension';     // ni .jpg, ni .jpeg, ni .png
    public const TYPE = 'type';               // le contenu n'est pas une image JPEG ou PNG (type MIME)
    public const SIGNATURE = 'signature';     // les premiers octets ne sont pas ceux d'un JPEG ou d'un PNG
    public const INCOHERENT = 'mismatch';     // l'extension ne correspond pas au contenu (photo.png qui est un JPEG)
    public const DIMENSIONS = 'dimensions';   // image trop grande (nombre de pixels)
    public const ILLISIBLE = 'unreadable';    // l'image ne se décode pas : fichier abîmé ou piégé
    public const LIMITE = 'limit';            // déjà 5 pièces jointes sur ce ticket

    public function __construct(public readonly string $motif, public readonly string $detail = '')
    {
        parent::__construct('attachment.error.'.$motif);
    }
}
