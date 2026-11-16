<?php

namespace App\Form\Ticket;

use App\Entity\HistoriqueStatut;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Une justification obligatoire (CdC §3.1) : annuler, rouvrir, reprendre un ticket.
 * Longueur maximale = celle de la colonne historique_statut.motif du MPD.
 */
final class JustificationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('justification', TextareaType::class, [
            'label' => $options['libelle'],
            'attr' => ['rows' => 2, 'maxlength' => $options['longueur_max']],
            'constraints' => [new NotBlank(), new Length(max: $options['longueur_max'])],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['libelle' => 'ticket.field.justification', 'longueur_max' => HistoriqueStatut::MOTIF_MAX]);
    }

    /** Type de base réutilisé par les formulaires qui ajoutent un champ à la justification. */
    public function getBlockPrefix(): string
    {
        return 'justification_ticket';
    }
}
