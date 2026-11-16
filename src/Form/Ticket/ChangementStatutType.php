<?php

namespace App\Form\Ticket;

use App\Entity\HistoriqueStatut;
use App\Enum\StatutTicket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Carte « Changer le statut » : la liste ne contient QUE les transitions permises à ce compte pour ce
 * ticket (CdC §3.1). Une autre valeur envoyée à la main est refusée par le formulaire, puis par le service.
 */
final class ChangementStatutType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('statut', EnumType::class, [
                'class' => StatutTicket::class,
                'label' => 'ticket.field.new_status',
                'choices' => $options['statuts'],
                'choice_label' => static fn (StatutTicket $statut): string => 'ticket.status.'.$statut->value,
                'placeholder' => 'ticket.field.choose',
                'constraints' => [new NotNull()],
            ])
            ->add('justification', TextareaType::class, [
                'label' => 'ticket.field.justification',
                'help' => 'ticket.field.justification_help',
                'attr' => ['rows' => 2, 'maxlength' => HistoriqueStatut::MOTIF_MAX],
                'constraints' => [new NotBlank(), new Length(max: HistoriqueStatut::MOTIF_MAX)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('statuts');
        $resolver->setAllowedTypes('statuts', 'array');
    }
}
