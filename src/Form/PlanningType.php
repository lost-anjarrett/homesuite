<?php

namespace App\Form;

use App\Entity\Day;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Valid;

/**
 * The week planning: a list of days, each with its meals.
 */
class PlanningType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('days', CollectionType::class, [
            'entry_type' => DayType::class,
            'label' => false,
            'allow_delete' => true,
            // The root data is an array, so the days are not validated unless asked for
            'constraints' => [new Valid()],
            // Days not yet in database and still empty are not saved.
            // A meal with only notes or a recipe url is not empty.
            'delete_empty' => static fn (?Day $day): bool => $day === null || ($day->getId() === null && $day->isEmpty()),
        ]);
    }
}
