<?php

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Salle : bâtiment et nom, 50 caractères au plus chacun comme dans le MPD. */
final class SalleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('batiment', TextType::class, [
                'label' => 'references.field.building',
                'attr' => ['maxlength' => 50],
                'constraints' => [new NotBlank(), new Length(max: 50)],
            ])
            ->add('nom', TextType::class, [
                'label' => 'references.field.room',
                'attr' => ['maxlength' => 50],
                'constraints' => [new NotBlank(), new Length(max: 50)],
            ]);
    }
}
