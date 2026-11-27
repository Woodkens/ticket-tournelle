<?php

namespace App\Form\Ticket;

use App\Enum\Priorite;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/** Ajustement de la priorité suggérée par un technicien ou un administrateur (CdC §4.2), toujours justifié. */
final class PrioriteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('priorite', EnumType::class, [
                'class' => Priorite::class,
                'label' => 'ticket.field.priority',
                'choice_label' => static fn (Priorite $priorite): string => 'ticket.priority.'.$priorite->value,
                'constraints' => [new NotNull()],
            ])
            ->add('justification', TextareaType::class, [
                'label' => 'ticket.field.justification',
                'attr' => ['rows' => 2, 'maxlength' => 200],
                'constraints' => [new NotBlank(), new Length(max: 200)],
            ]);
    }
}
