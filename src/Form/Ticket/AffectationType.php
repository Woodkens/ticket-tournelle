<?php

namespace App\Form\Ticket;

use App\Entity\Utilisateur;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Affectation d'un ticket par un administrateur : la liste ne propose que des techniciens actifs.
 * L'administrateur n'y figure pas, il n'est jamais responsable d'un ticket (C5).
 */
final class AffectationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('technicien', EntityType::class, [
                'class' => Utilisateur::class,
                'label' => 'ticket.field.technician',
                'choices' => $options['techniciens'],
                'choice_label' => static fn (Utilisateur $technicien): string => $technicien->getPrenom().' '.$technicien->getNom(),
                'choice_translation_domain' => false,
                'placeholder' => 'ticket.field.choose',
                'constraints' => [new NotNull()],
            ])
            ->add('justification', TextareaType::class, [
                'label' => 'ticket.field.justification',
                // 200 caractères : l'historique ajoute devant le nom du technicien (colonne de 255)
                'attr' => ['rows' => 2, 'maxlength' => 200],
                'constraints' => [new NotBlank(), new Length(max: 200)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('techniciens');
        $resolver->setAllowedTypes('techniciens', 'array');
    }
}
