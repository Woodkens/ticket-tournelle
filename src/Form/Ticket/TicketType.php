<?php

namespace App\Form\Ticket;

use App\Entity\Categorie;
use App\Entity\Equipement;
use App\Entity\Salle;
use App\Entity\Ticket;
use App\Enum\Impact;
use App\Enum\Urgence;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Déclarer un incident (US01, maquette W2). Tout est revérifié par le serveur : longueurs (celles du MPD),
 * salle, catégorie et équipement choisis parmi les valeurs en base, équipement situé dans la salle choisie.
 *
 * Il n'y a PAS de champ « priorité » : elle est calculée par le serveur à partir des deux questions (CdC §4.2).
 */
final class TicketType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $locale = $options['locale'];

        $builder
            ->add('titre', TextType::class, [
                'label' => 'ticket.field.title',
                'attr' => ['maxlength' => Ticket::TITRE_MAX],
                'constraints' => [new NotBlank(), new Length(max: Ticket::TITRE_MAX)],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'ticket.field.description',
                'attr' => ['rows' => 5, 'maxlength' => Ticket::DESCRIPTION_MAX],
                'constraints' => [new NotBlank(), new Length(max: Ticket::DESCRIPTION_MAX)],
            ])
            ->add('salle', EntityType::class, [
                'class' => Salle::class,
                'label' => 'ticket.field.room',
                'placeholder' => 'ticket.field.choose',
                'choice_label' => 'nom',
                'group_by' => 'batiment',
                // Seules les salles actives sont proposées (US18) ; une salle désactivée reste sur les anciens tickets
                'query_builder' => static fn (EntityRepository $salles): QueryBuilder => $salles->createQueryBuilder('s')->andWhere('s.actif = true')->orderBy('s.batiment')->addOrderBy('s.nom'),
                'constraints' => [new NotNull()],
            ])
            ->add('categorie', EntityType::class, [
                'class' => Categorie::class,
                'label' => 'ticket.field.category',
                'placeholder' => 'ticket.field.choose',
                'choice_label' => static fn (Categorie $categorie): string => $categorie->getLibelle($locale),
                'choice_translation_domain' => false, // libellés déjà bilingues en base (C2)
                'query_builder' => static fn (EntityRepository $categories): QueryBuilder => $categories->createQueryBuilder('c')->andWhere('c.actif = true')->orderBy('c.id'),
                'constraints' => [new NotNull()],
            ])
            ->add('equipement', EntityType::class, [
                'class' => Equipement::class,
                'label' => 'ticket.field.equipment',
                'required' => false,
                'placeholder' => 'ticket.field.no_equipment',
                'choice_label' => 'type',
                'choice_translation_domain' => false,
                'group_by' => static fn (Equipement $equipement): string => $equipement->getSalle()->getBatiment().' — '.$equipement->getSalle()->getNom(),
                // data-salle : le script de la page ne montre que les équipements de la salle choisie
                'choice_attr' => static fn (Equipement $equipement): array => ['data-salle' => (string) $equipement->getSalle()->getId()],
                'query_builder' => static fn (EntityRepository $equipements): QueryBuilder => $equipements->createQueryBuilder('e')->join('e.salle', 's')->addSelect('s')->andWhere('e.actif = true AND s.actif = true')->orderBy('s.batiment')->addOrderBy('s.nom')->addOrderBy('e.type'),
            ])
            ->add('impact', EnumType::class, [
                'class' => Impact::class,
                'label' => 'ticket.field.impact',
                'expanded' => true,
                'choice_label' => static fn (Impact $impact): string => 'ticket.impact.'.$impact->value,
                'constraints' => [new NotNull()],
            ])
            ->add('urgence', EnumType::class, [
                'class' => Urgence::class,
                'label' => 'ticket.field.urgency',
                'expanded' => true,
                'choice_label' => static fn (Urgence $urgence): string => 'ticket.urgency.'.$urgence->value,
                'constraints' => [new NotNull()],
            ]);
        // La photo facultative (US11) n'est PAS un champ de ce formulaire : c'est un simple champ HTML lu par le
        // contrôleur, pour que TOUT fichier, même trop gros, passe par VerificationImage et que son refus soit
        // journalisé. Le champ fichier de Symfony refuse lui-même les fichiers trop gros, sans rien journaliser (D-37).
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'locale' => 'fr',
            'constraints' => [new Callback(self::equipementDansLaSalle(...))],
        ]);
        $resolver->setAllowedValues('locale', ['fr', 'en']);
    }

    /**
     * L'équipement choisi doit se trouver dans la salle choisie. Le script de la page fait le tri,
     * mais une requête écrite à la main pourrait envoyer n'importe quel couple : le serveur tranche.
     *
     * @param array<string, mixed>|null $saisie
     */
    public static function equipementDansLaSalle(?array $saisie, ExecutionContextInterface $contexte): void
    {
        $salle = $saisie['salle'] ?? null;
        $equipement = $saisie['equipement'] ?? null;

        if ($equipement instanceof Equipement && $salle instanceof Salle && $equipement->getSalle()->getId() !== $salle->getId()) {
            $contexte->buildViolation('ticket.equipment_room')->atPath('[equipement]')->addViolation();
        }
    }
}
