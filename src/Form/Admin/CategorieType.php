<?php

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Catégorie : libellés français et anglais (C2), 80 caractères au plus comme dans le MPD. */
final class CategorieType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelleFr', TextType::class, [
                'label' => 'references.field.label_fr',
                'attr' => ['maxlength' => 80, 'lang' => 'fr'],
                'constraints' => [new NotBlank(), new Length(max: 80)],
            ])
            ->add('libelleEn', TextType::class, [
                'label' => 'references.field.label_en',
                'attr' => ['maxlength' => 80, 'lang' => 'en'],
                'constraints' => [new NotBlank(), new Length(max: 80)],
            ]);
    }
}
