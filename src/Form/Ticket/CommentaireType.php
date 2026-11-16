<?php

namespace App\Form\Ticket;

use App\Entity\Commentaire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Commentaire d'un ticket (US12). La case « interne » n'existe dans le formulaire que pour les
 * techniciens et les administrateurs (US17) ; le serveur revérifie ce droit à l'enregistrement.
 */
final class CommentaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('contenu', TextareaType::class, [
            'label' => 'ticket.comment.field',
            'attr' => ['rows' => 3, 'maxlength' => Commentaire::CONTENU_MAX],
            'constraints' => [new NotBlank(), new Length(max: Commentaire::CONTENU_MAX)],
        ]);

        if ($options['interne_permis']) {
            $builder->add('interne', CheckboxType::class, [
                'label' => 'ticket.comment.internal',
                'help' => 'ticket.comment.internal_help',
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['interne_permis' => false]);
        $resolver->setAllowedTypes('interne_permis', 'bool');
    }
}
