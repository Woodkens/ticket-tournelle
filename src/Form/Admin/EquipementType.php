<?php

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Équipement d'une salle : type, 80 caractères au plus comme dans le MPD. */
final class EquipementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('type', TextType::class, [
            'label' => 'references.field.equipment',
            'attr' => ['maxlength' => 80],
            'constraints' => [new NotBlank(), new Length(max: 80)],
        ]);
    }
}
